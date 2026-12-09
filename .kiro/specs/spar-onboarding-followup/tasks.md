# SPAR onboarding follow-up: tasks

Spec: `requirements.md`, `design.md` (same folder). Written 9 Dec 2026. Nothing below is built yet.
Rule for every task: tests with FAKE patients only, run the SPAR suites before moving on, no commit until Captain Zan says "check out".

Legend: R = requirement in `requirements.md`.

## Phase 1: foundation (no sending, no UI change)
- [ ] 1.1 Migration: new `spar_patients` columns (`outreach_status`, `outreach_attempts`, `outreach_last_at`, `outreach_opened_at`, `details_completed_at`, `do_not_contact`, `outreach_note`) and table `spar_outreach_events`. (R5)
- [ ] 1.2 `SparOutreachEvent` model + `SparPatient` casts/fillables. (R5)
- [ ] 1.3 `Services/SparOnboardingPath.php` (`for`, `missing`) + config `spar.onboarding.required|optional|copy`. Unit tests. (R1.1)
- [ ] 1.4 `Services/SparOutreachStatus.php`: one place that derives and sets status from events. Unit tests for every transition. (R5.2)
- [ ] 1.5 Command `spar:backfill-outreach` (sets status for existing patients: `no_number` / `not_contacted`; already-consented = `consented`). (R5)

## Phase 2: patient page (path-aware consent + details form)
- [ ] 2.1 `MyMedsTracker`: add step `details`, path-aware consent copy, `saveDetails()` with validation on missing fields only. (R1.2-1.7, R7.3)
- [ ] 2.2 Record `opened` on first signed-link open. (R5.2)
- [ ] 2.3 Views: explanation block, details form (prefilled), phone-first layout. Check on a 360px-wide phone.
- [ ] 2.4 Feature tests: complete path, needs_details path, decline, partial save, cannot change cell number or profile code.

## Phase 3: sending
- [ ] 3.1 `Services/SparOutreachService::sendInvite()` with all guards (DNC, no number, attempts cap, cooldown, master switch, approved list, channel available). One test per guard. (R3.5-3.8)
- [ ] 3.2 Invite / reminder copy in config, SMS rendering, WhatsApp payload with template key + vars. (R3.4, R6)
- [ ] 3.3 `WhatsAppAllowList` + `SPAR_WHATSAPP_ALLOWLIST` (default empty). Add to config, `.env.example`, safety tests.
- [ ] 3.4 Re-route `PatientDetail::sendOptIn` through `sendInvite` (one send path, same locks).
- [ ] 3.5 `SendOutreachBatch` job + batch lock per store + summary record. (R3.2, R3.3)
- [ ] 3.6 Safety tests: bulk cannot reach a non-approved number; dependants never invited; DNC excluded.

## Phase 4: follow-up list (staff + admin)
- [ ] 4.1 Extend `PharmacistCapture`: tabs by status, counts, row columns, progress line. (R2.1, R2.2, R2.4, R2.6)
- [ ] 4.2 Open search (name, profile code, cell number, medicine). (R2.3)
- [ ] 4.3 Row actions: Send invite / Resend, Mark do not contact, Add note. (R2.5)
- [ ] 4.4 Bulk: select rows or "all in this tab", preview + confirm, progress display. (R3.1-3.3)
- [ ] 4.5 Admin route `spar.admin.followup` with store filter; menu entries in the SPAR standalone layout and the ZapMed admin layout. (R2.1)
- [ ] 4.6 CSV export with status columns, still no names or numbers. (R2.7)
- [ ] 4.7 Feature tests: store scoping (staff cannot see other stores), tab counts, search, bulk cap.

## Phase 5: counter QR for members with no number
- [ ] 5.1 Add `bacon/bacon-qr-code` to `packages/spar-core/composer.json`; `Services/SparQrCode.php` returning inline SVG. (design 7.2)
- [ ] 5.2 Signed single-use `spar.claim` route + nonce in cache + throttle. (R4.3)
- [ ] 5.3 Claim page: enter cell number, OTP via `OtpSender`, save number, continue to consent/details. (R4.3)
- [ ] 5.4 "Show QR" button + full-screen QR view on the list; log `qr_shown`. (R4.3)
- [ ] 5.5 "Number shared with N others" flag. (design 7.5)
- [ ] 5.6 Tests: happy path, expired, reused, wrong OTP, anonymous scan cannot pick a record.

## Phase 6: WhatsApp readiness (can run in parallel with 3-5)
- [ ] 6.1 Extend `config('spar.whatsapp.templates')` to all 13 keys (`SPAR_WA_TPL_*`). (R6.1)
- [ ] 6.2 Add `template` + `vars` (+ link where useful) to every send site (table in design section 8). (R6.2)
- [ ] 6.3 Contract test: every key used in code exists in config and in the docs file. (design 10)
- [ ] 6.4 Pass a signed `link` for order-ready and new-message sends so the WhatsApp button has something to open.
- [ ] 6.5 Make sure no WhatsApp or SMS text contains medicine names (audit all copy). (R6.3)
- [ ] 6.6 **Send Craig the template pack and instructions** (`whatsapp-templates-complete.md`, also on Desktop `Spar2\`). Captain Zan sends.
- [ ] 6.7 When Craig confirms the number + approvals: fill `.env` (phone number id, token, 13 template names), `spar:whatsapp-test 0832810909` for each template, then switch driver to `cloud_api`. SMS stays as fallback.
- [ ] 6.8 Optional: WhatsApp login code (`otp_code`, Authentication template) instead of SMS OTP.

## Phase 7: test and release
- [ ] 7.1 Run full SPAR suites (standalone + main app SPAR tests).
- [ ] 7.2 Full Chrome pass on the local copy, messaging off: both paths, list, search, bulk preview, QR, phone layout.
- [ ] 7.3 Staging DB backup, deploy, migrate, run backfill.
- [ ] 7.4 One real test: Zander Grobler (DEMO-ZG) to 0832810909 only.
- [ ] 7.5 Captain Zan's own Chrome test.
- [ ] 7.6 Lift the lock for pilot members in groups (5, 20, rest). Captain Zan decides each step.

## Blockers and dependencies
- **BulkSMS refuses messages with links** (new account). SMS invites cannot go out until Craig/BulkSMS fix it. WhatsApp or another provider are the alternatives. Counter QR is not affected.
- **WhatsApp number and approved templates** (Craig). Only `onboarding_consent` exists, on the Meta test number.
- Answers to the open questions in `requirements.md` section 5 (optional fields, who may bulk send, message cap).
- Craig's answers to the 1 Dec import questions (phone numbers for all patients, main members): they shrink the "no number" tab.

## Suggested order
1 -> 2 -> 6.1-6.5 -> 3 -> 4 -> 5 -> 7. Phases 1 and 2 are safe to build before any provider works, and phase 5 ships value (numbers captured) even if both providers stay blocked.
