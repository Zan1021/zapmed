# SPAR onboarding follow-up: requirements

Written 9 Dec 2026 by Naz for Captain Zan. Project: SPAR Wapadrand pilot (`packages/spar-core` + `apps/spar-standalone`, also hosted in the main ZapMed app).

## 1. Problem

The import files are incomplete. Of the main members in the local copy of the data (442):

| Group | Count | What is missing |
|---|---|---|
| Have a cell number | 151 | Name and surname are always present. 150 have no email, 4 have no date of birth. |
| No cell number | 291 | 285 of them also have no name (they are on the sales sheet but not on SPAR's member list). |

Numbers are from the local database on 9 Dec and need re-checking on staging. The shape is what matters: **nobody can be messaged without a number, and almost everybody without a name is also without a number.** The follow-up flow therefore has two jobs:

- **Job A (can message):** members with a number but incomplete details. Send an invite that explains the system, takes consent and collects what is missing.
- **Job B (cannot message):** members with no number. Staff capture the number at the counter, or the member scans a counter QR code and enters it themselves.

Both jobs feed one list that SPAR staff and ZapMed admins work from.

## 2. Users

- Patient (main member only; dependants never get a link, decided 22 Sept and 9 Dec).
- SPAR pharmacy staff and pharmacy admin (see only their own store).
- SPAR group admin, super admin and ZapMed admin (see all stores).

## 3. Requirements

### R1. Two onboarding paths from the same link
1. Each main member has an **onboarding path**: `complete` (all required fields present) or `needs_details` (at least one required field missing). Required fields are configurable, default: first name, last name, cell number.
2. The invite message and the patient page adapt to the path. There is one link and one page, not two systems.
3. `complete` path: explanation, consent, dashboard (today's behaviour).
4. `needs_details` path: explanation, consent, **details form**, dashboard. The form shows only the missing fields, plus optional ones (email) as a second block. Fields we already know are pre-filled so the member confirms instead of retyping.
5. The explanation is short and plain: what the tracker does for the member (see repeats, collection reminders, order ahead, chat to the pharmacy) and what we do with their details.
6. Consent comes before any details are collected. Consent records time, wording version, channel and IP, as today.
7. If the member declines consent or closes the page, nothing is stored beyond the consent decision. They stay on the follow-up list.

### R2. Follow-up list (staff and admin)
1. One page, built by extending the current "Contact details" screen (`PharmacistCapture`), shown to SPAR staff (own store) and to SPAR/ZapMed admins (all stores, with a store filter). Same component, two route names.
2. Tabs by status: **No cell number**, **Not contacted**, **Invite sent**, **Opened, not finished**, **Done**, **Declined or stopped**. Each tab shows a count.
3. **Open search** across all tabs: name, surname, profile code, cell number, medicine name. Cell number and profile code are encrypted, so these match by exact value through the existing blind index (`cellphone_hash`, `profile_code_hash`); names and medicines use contains-matching.
4. Each row shows: name (or "Not on member list"), medicine, last collected, status, invite count, last contact date, and "+N dependants".
5. Actions per row: Capture (existing), Send invite, Resend, Show counter QR, Mark "do not contact", Add note.
6. A progress line at the top, for example "62 of 99 done".
7. The CSV download stays free of names and numbers (existing rule), with status columns added.

### R3. Sending: one by one or all at once
1. **One by one:** a button on the row.
2. **Bulk:** tick rows, or "everyone in this tab". A preview step shows the count, the channel, the message text and the first five names. The user must confirm.
3. Bulk runs in the background in batches. Default cap: 25 per run (configurable). A run cannot be started while another is running for the same store.
4. Channel choice: SMS, or WhatsApp once it is live. The choice only offers channels that are switched on and approved. If WhatsApp is chosen and a member's send fails, the system may fall back to SMS only if the user ticked "fall back to SMS".
5. Safety locks stay in force: master switch, approved-numbers list (pilot), no "send to everyone" override. Bulk sending to the whole list is only possible once the lock is lifted by an admin on purpose.
6. Reminders: at most 3 messages per member in total (1 invite plus 2 reminders), at least 3 days apart. The list shows who is due for a reminder.
7. A member marked "do not contact" or who replied STOP is excluded from every send, including bulk.
8. Every send writes an audit entry: who sent, to whom, channel, template, result.

### R4. Members with no number
1. They appear in the **No cell number** tab. The row shows medicine and last collected, ordered by most recent collection first, so regulars are chased first.
2. Staff capture the number at the counter with the existing Capture form. After saving, the member moves to **Not contacted** and the invite can go out.
3. **Counter QR code:** a "Show QR" button on the row opens a full-screen QR for that one member. The member scans it on their own phone, enters their cell number, receives a one-time code on it, then consent, details form, dashboard. The QR link is signed, single-use and expires after 15 minutes. Staff must identify the member at the counter before showing it.
4. A general poster QR (anyone can scan) is **out of scope** for now. It would let a stranger claim another member's record. If wanted later it needs a staff approval step.

### R5. Status tracking
1. Each member has an outreach status: `no_number`, `not_contacted`, `invited`, `opened`, `consented`, `completed`, `declined`, `do_not_contact`, `failed`.
2. The status changes automatically: invite sent, link opened, consent given, details saved. Every change is logged with a time.
3. `failed` shows the reason (blocked by lock, provider refused, no number). Staff can retry.

### R6. WhatsApp readiness
1. Every message the system can send has a named template (list in `whatsapp-templates-complete.md`).
2. Every send site passes its template key and variables, so that when WhatsApp is switched on nothing silently falls back to SMS.
3. No medicine names or other health details in any WhatsApp or SMS text. Names of medicines stay behind the link.
4. Two new templates: `onboarding_details` (invite for incomplete members) and `onboarding_reminder` (follow-up).

### R7. Privacy and safety
1. Consent before collecting details (R1.6). Invite messages go out under SPAR's existing relationship with the member, capped at 3 per member, with an opt-out line.
2. Staff only see their own store. Admin sees all.
3. The details form can change name, surname, email and (if enabled) date of birth. It can never change the cell number, profile code or medicines.
4. The invite link is signed and expires (default 7 days). The OTP step stays as it is.
5. Captured data is validated and saved through the existing encrypted fields.

## 4. Out of scope (for now)
- Inbound WhatsApp or SMS replies (STOP handling by webhook). Staff use "do not contact" until built.
- Poster QR for self-registration.
- Dependants getting their own link.
- Afrikaans templates (add as `af` locale later).

## 5. Open questions for Captain Zan
1. Which optional fields besides email do you want on the form (date of birth, medical aid)? Default: email only.
2. Should staff, or only admins, be allowed to run a bulk send? Default: staff for their own store, within the cap.
3. Is 3 messages per member right?
4. Should "Show QR" also work for a member who already has a number (to let them confirm it)? Default: yes.
