# SPAR onboarding follow-up: design

Implements `requirements.md`. Code lives in `packages/spar-core` so SPAR standalone and the main ZapMed app both get it. Host-specific bits (SMS sender, QR library, route middleware) stay in the host, as with the existing channels.

## 1. What exists today (and what we reuse)

| Piece | Where | Reuse |
|---|---|---|
| Staff capture screen | `Livewire/PharmacistCapture.php` + view | Becomes the follow-up list (extended, not replaced). |
| Patient tracker | `Livewire/MyMedsTracker.php`, step `otp` / `consent` / `dashboard` | Add step `details` between consent and dashboard. |
| Dispatcher | `Services/MessagingDispatcher.php` (consent-gated) | Unchanged. Invites are sent outside it, because consent does not exist yet (same reason `PatientDetail::sendOptIn` bypasses it). |
| SMS | `Spar/BulkSmsClient`, `SmsAllowList`, `StandaloneSmsChannel` | Locks apply to invites too. |
| WhatsApp | `Services/Channels/WhatsAppChannel.php` | Add template keys and variables at every send site. |
| Signed link | `spar.track` route + `SparPatientSession` | Reused. |

## 2. Data model

New columns on `spar_patients` (one migration):

| Column | Type | Meaning |
|---|---|---|
| `outreach_status` | string, indexed | One of the statuses in R5. Default computed on import/capture. |
| `outreach_attempts` | unsigned tinyint | Messages sent so far (cap 3). |
| `outreach_last_at` | timestamp null | Last send. |
| `outreach_opened_at` | timestamp null | First time the link was opened. |
| `details_completed_at` | timestamp null | Details form saved. |
| `do_not_contact` | boolean | Staff or STOP. Excluded from all sends. |
| `outreach_note` | text null | Short staff note. |

New table `spar_outreach_events` (audit trail, one row per event):

`id, spar_patient_id, event (invite_sent|reminder_sent|opened|consented|details_saved|failed|marked_dnc|note|qr_shown), channel (sms|whatsapp|qr|staff), template_key null, actor_id null, result (accepted|refused|failed) null, detail text null, created_at`.

No PHI in `detail`. Index on `(spar_patient_id, created_at)`.

Why columns plus events: the list needs fast filtering by status (columns), and the audit trail needs history (events). Status is always derived from events by one service, never set by hand in views.

## 3. Onboarding path

`SparOnboardingPath::for(SparPatient): 'complete'|'needs_details'` and `missing(SparPatient): array<string>` (service in `Services/SparOnboardingPath.php`).

- Required fields from `config('spar.onboarding.required', ['first_name','last_name','cellphone'])`.
- Optional fields from `config('spar.onboarding.optional', ['email'])`.
- `needs_details` when any required field is blank. Optional fields never change the path; they only add fields to the form when the path is `needs_details`, or when the member chooses "add more details".

## 4. Patient flow

```
signed link  ->  OTP  ->  consent  ->  [details]  ->  dashboard
                                         only when path = needs_details
```

Changes in `MyMedsTracker`:
- New `public string $step` value `details`. `resolveStepFromConsent()` returns `details` if consented and `details_completed_at` is null and path is `needs_details`.
- Consent screen text depends on path (`spar.onboarding.copy.complete|needs_details`), kept in config so SPAR can edit wording without code.
- `saveDetails()` validates only the missing fields (+ optional email), writes through the model (encrypted fields), sets `details_completed_at`, calls `refreshOnboardingStatus()`, logs `details_saved`, then moves to the dashboard.
- First open of the signed link sets `outreach_opened_at` and logs `opened` (status `opened`).
- A patient with **no number** cannot reach the OTP step. The counter QR route handles that (section 7).

## 5. Follow-up list

Extend `PharmacistCapture` (keep class name to avoid breaking routes and tests; view title becomes "Onboarding follow-up").

- Tabs map to `outreach_status` groups: `no_number` | `not_contacted` | `invited` | `opened` | `done` (`consented`+`completed`) | `declined` (`declined`+`do_not_contact`+`failed`).
- Search: one text box. Logic: digits-only input of 9+ chars matches `cellphone_hash`; input matching a profile code pattern matches `profile_code_hash`; otherwise `first_name`/`last_name` LIKE plus medicine names through the `journeys.medications` JSON. Search is store-scoped for staff and global for admin.
- Scope: staff `spar_pharmacy_id = current store`. Admin sees all with a store dropdown. Same component, two routes: `spar.capture` (staff, existing) and `spar.admin.followup` (admin middleware group).
- Selection state for bulk: `public array $selected`, plus a "select all in this tab" flag that stores the filter instead of ids (so 400 rows are not sent to the browser).
- Progress line: `done / (all main members with a viable script)`.
- CSV export adds `status`, `invites_sent`, `last_contact` columns (still no names or numbers).

## 6. Sending

New service `Services/SparOutreachService.php`:

```
sendInvite(SparPatient $p, string $channel, ?int $actorId): OutreachResult
  guards (in order): do_not_contact, no number, attempts >= 3, cooldown < 3 days,
                     master switch, approved-numbers list, channel available
  build:   template key = path==complete ? onboarding_consent : onboarding_details
           (attempt > 1 => onboarding_reminder)
           link = signed spar.track link
  send:    SMS  -> StandaloneSmsChannel (plain text + link)
           WA   -> WhatsAppChannel with template + vars + link
  record:  event row, attempts++, outreach_last_at, status = invited
```

- Invite and reminder texts live in `config/spar.php` under `onboarding.copy` and are shared by SMS and the WhatsApp template (the WhatsApp template body is the same sentence). No health data in any text.
- **Bulk:** `SendOutreachBatch` queued job. The list posts the chosen ids (or the saved filter), the job loads patients in chunks of 25, calls `sendInvite` for each with a 1-second spacing, and writes a summary row (`sent`, `skipped` with reasons, `failed`). The list shows "Sending... 12 of 25". One batch per store at a time (cache lock).
- **Preview:** before queuing, the component renders count, channel, text and first five names, then a Confirm button.
- **Fallback:** WhatsApp send returns false -> if "fall back to SMS" was ticked, `sendInvite` retries once on SMS. Otherwise status `failed`.
- **Locks:** `SmsAllowList` and `SPAR_SMS_ENABLED` are checked inside the SMS path as today. A parallel `WhatsAppAllowList` (same shape, env `SPAR_WHATSAPP_ALLOWLIST`, default empty) is added before WhatsApp goes live (also closes the "opt-in button ignores locks" gap in the tasklist).
- The existing `PatientDetail::sendOptIn` button is rerouted through `sendInvite` so there is one send path and one set of locks.

## 7. Counter QR (members with no number)

1. Staff click **Show QR** on a row. The server creates a signed, single-use URL `spar.claim` valid 15 minutes, with a random nonce stored in cache, and logs `qr_shown`.
2. The browser shows the QR full screen. QR is generated server-side as an inline SVG so the link never goes to a third-party service. Library: `bacon/bacon-qr-code` (pure PHP, SVG backend, no GD needed). Added to `packages/spar-core/composer.json`.
3. Member scans, lands on `spar.claim` (public, throttled): enters cell number, receives an OTP on that number through the existing `OtpSender`, enters it.
4. On success: cell number saved to the patient (encrypted + blind index), nonce burned, session established as for `spar.track`, flow continues at consent, then details, then dashboard.
5. If the typed number already belongs to another patient (family sharing), the number is still saved for the main member, and the staff list flags "number shared with N others".
6. Wrong or expired link shows a plain message asking the member to see the counter.

Risk handled: the QR is tied to one record chosen by a member of staff who has identified the person; the OTP proves the person controls the number. No path lets an anonymous scanner pick a record.

## 8. WhatsApp: wiring every send site

Today only `PatientDetail::sendOptIn` passes `template` and `vars`. The reminder, order, coach, win-back, broadcast and staff-nudge sends pass only `body`, so once WhatsApp is on they would all silently use SMS. Fix: each send site adds `template` + `vars` (+ `link` where one is useful).

| Send site | File | Template key | Vars |
|---|---|---|---|
| Invite (complete) | `SparOutreachService` | `onboarding_consent` | first name |
| Invite (incomplete) | `SparOutreachService` | `onboarding_details` | first name, pharmacy |
| Follow-up | `SparOutreachService` | `onboarding_reminder` | first name, pharmacy |
| Monthly reminder | `SparReminderService::sendMonthlyReminder` | `monthly_collection` | first name, due date |
| Renewal reminder | `SparReminderService::sendRenewalReminder` | `renewal_due` | first name |
| Missed renewal | `SparReminderService` (follow-up) | `missed_renewal` | first name |
| Order ready (collect) | `SparOrderService::notifyPatientReady` | `order_ready_collect` | first name, order ref, pharmacy |
| Order on the way | same | `order_on_the_way` | first name, order ref, pharmacy |
| New chat message | `SparCoachService::nudgePatient` | `new_message_from_pharmacy` | first name |
| Staff nudge | `SparActionService` | `staff_reminder` | first name, pharmacy, text |
| Win-back | `SparWinBackService::sendWinBack` | `win_back` | first name, pharmacy, text |
| Broadcast | `SparBroadcast` | `broadcast_announcement` | first name, pharmacy, text |
| Login code | `OtpSender` (host) | `otp_code` | code |

`config/spar.php` `whatsapp.templates` grows from 4 keys to all 13, each reading `SPAR_WA_TPL_*`. A key with no approved name makes `WhatsAppChannel` return false and the dispatcher falls back to SMS, as designed. A test asserts that every send site passes a template key that exists in config.

Full template copy, Meta settings and the checklist for Craig are in `apps/spar-standalone/docs/whatsapp-templates-complete.md`.

## 9. Routes and menu

- Staff: existing `spar.capture` route (keep name), menu text "Onboarding follow-up" with the orange count of `no_number + not_contacted`.
- Admin: `spar.admin.followup` (admin middleware group: SPAR group admin, super admin, and ZapMed admin through the ZapMed host config). Menu entry in both hosts' admin layouts.
- Public: `spar.claim` (QR landing), throttled 20/min per IP.

## 10. Testing

- Unit: path calculation, status transitions, send guards (each guard has its own test), cooldown, attempts cap, DNC exclusion.
- Feature (Livewire): tracker flow for both paths including the details step and decline; list tabs, counts and scope (staff cannot see another store); search by name, phone, profile code, medicine; bulk preview and cap; QR claim happy path, expired link, reused link, wrong OTP.
- Safety tests (extend `SparSmsPilotSafetyTest`): invites obey master switch and approved list; bulk cannot reach a non-approved number; dependants never get a link.
- Contract test: every template key used in code exists in `config('spar.whatsapp.templates')` and in the docs file.
- Full Chrome pass on the local copy with messaging off, then one real test to 0832810909 only.

## 11. Rollout

1. Build and test locally with messaging off.
2. Staging DB backup, deploy, run migration, backfill `outreach_status` for existing patients (command `spar:backfill-outreach`).
3. Test on Zander Grobler (DEMO-ZG) only. Then lift the lock for the 99 pilot members in small groups (suggest 5, then 20, then the rest).
4. WhatsApp: only after Craig's number and templates are approved. Switch by config; SMS stays as fallback.

## 12. Dependency on the BulkSMS blocker

SMS invites contain a link and BulkSMS currently refuses messages with links on the new account. Everything in this design builds and tests without it, but **no real invite can go out until the blocker is fixed** (or WhatsApp is live, or another SMS provider is used). Counter QR works regardless, because it needs no outgoing link.
