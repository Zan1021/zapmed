# SPAR WhatsApp: complete template pack and setup instructions

Written 9 Dec 2026 by Naz, updated 15:40 (WhatsApp is now the main channel: `otp_code` is required, webhook added). **Supersedes** `whatsapp-templates.md` (which listed only 4 templates).
This is the full list of every message the SPAR system can send, so the new WhatsApp number can be set up once, correctly.

For Craig: section 1 is what to do on the new number, section 2 is the templates to create. Send us the items in section 3 when done.

---

## 1. Setting up the new SPAR WhatsApp number (Craig)

Decided 15 Sept: a new dedicated number for SPAR only (not the Meta test number, not the ZapMed number +27 68 929 2616).

1. **Get a number** that is not already on WhatsApp (a fresh SIM or a landline that can receive a call or SMS for verification).
2. In Meta Business Manager, open the business that owns the Zapmed-Notifications app. Create a **new WhatsApp Business Account (WABA)** named "SPAR Pharmacy" and add the number to it.
3. **Display name:** "SPAR Pharmacy" (Meta reviews display names; it may ask for proof that SPAR has authorised us. SPAR's written OK is useful here).
4. **Business verification** of the business in Meta Business Manager (needed to message people who have not messaged us first, and to lift the daily limits).
5. Add the **system user** `SPAR_WhatsApp` to the new WABA with full control, and generate a **permanent token** with permissions `whatsapp_business_messaging` and `whatsapp_business_management`. (Same method as the current token.)
6. Create the **templates** in section 2, exactly as written. Names, language and button settings must match, or the system's messages will be rejected with error 132000 or 132012.
7. Set the **messaging limit tier** and quality rating. New numbers start at 250 recipients per day. That is enough for the 99-member pilot; ask Meta to raise it before the full roll-out.
8. Optional but useful: set the business profile (logo, description, address, website) so members see a proper SPAR Pharmacy profile.

### Template rules that cause rejections
- A body cannot start or end with a variable. Every template below ends with fixed text.
- Variables must be numbered in order ({{1}}, {{2}}, {{3}}) with a sample value.
- Do not put medicine names, diagnoses or any health details in a template. Members' health information stays behind the link.
- Category matters: **Utility** is for service messages about the member's own account or orders. **Marketing** is for offers and announcements. **Authentication** is only for login codes. Meta can re-categorise a template that is on the wrong list, which changes the price.
- Language: English (`en`) first. Afrikaans (`af`) versions can be added later under the same names.

### Button settings (all templates with a button)
- Type: **Visit website**, **dynamic URL**.
- URL: `https://spar.zapmed.africa/{{1}}` (the system fills `{{1}}` with the member's private link path and signature).
- Button text is given per template below.
- Use the same setup as the approved `onboarding_consent` template. When the production domain replaces `spar.zapmed.africa`, the templates need the new base URL.

---

## 2. The templates (13)

Variable key: `{{1}}` first name (or "there" when we do not know it), `{{2}}` pharmacy name (for example "SPAR Wapadrand"). Everything else is listed per template.

### 2.1 `onboarding_consent`: invite when details are complete
- **Status:** approved on the TEST number only (re-create on the new number).
- **Category:** Utility. **Header:** image (static, `https://spar.zapmed.africa/img/wa-onboarding-header.jpg`). **Button:** "View my medication".
- **Body:**
```
Hi {{1}}, this is SPAR Pharmacy. You can now view and manage your chronic medication online.
Tap below to see your prescription details and confirm you're happy for us to keep you updated.
```
- **Samples:** {{1}} = Michelle.
- **Footer:** Reply STOP to opt out at any time.

### 2.2 `onboarding_details`: invite when some details are missing (NEW)
- **Category:** Utility. **Button:** "Confirm my details".
- **Body:**
```
Hi {{1}}, this is SPAR Pharmacy {{2}}. We have set up an online tracker for your chronic medication. You can see your repeats, get collection reminders and order ahead.
Tap below to confirm your details and give your consent. It takes about a minute.
```
- **Samples:** {{1}} = Michelle, {{2}} = Wapadrand.
- **Footer:** Reply STOP to opt out at any time.

### 2.3 `onboarding_reminder`: follow-up to members who have not finished (NEW)
- **Category:** Utility. **Button:** "Finish setting up".
- **Body:**
```
Hi {{1}}, a friendly reminder from SPAR Pharmacy {{2}}. Your medication tracker is ready and waiting for you.
Tap below to finish setting up. It only takes a minute.
```
- **Samples:** {{1}} = Michelle, {{2}} = Wapadrand.
- **Footer:** Reply STOP to opt out at any time.

### 2.4 `monthly_collection`: repeat due
- **Category:** Utility. **Button:** "Manage my repeat".
- **Body:**
```
Hi {{1}}, your repeat medication at SPAR Pharmacy {{2}} is due on {{3}}.
Tap below to confirm collection or delivery.
```
- **Samples:** {{1}} = Michelle, {{2}} = Wapadrand, {{3}} = 15 January 2027.

### 2.5 `renewal_due`: script on its last repeat
- **Category:** Utility. **Button:** "Renew my prescription".
- **Body:**
```
Hi {{1}}, your chronic script at SPAR Pharmacy {{2}} has reached its final repeat and needs to be renewed.
Tap below to see your options for getting a new prescription.
```
- **Samples:** {{1}} = Michelle, {{2}} = Wapadrand.

### 2.6 `missed_renewal`: renewal not actioned
- **Category:** Utility. **Button:** "Renew now".
- **Body:**
```
Hi {{1}}, we noticed your chronic medication at SPAR Pharmacy {{2}} has not been renewed yet.
Staying on your treatment matters. Tap below to renew or chat to your pharmacy.
```
- **Samples:** {{1}} = Michelle, {{2}} = Wapadrand.

### 2.7 `order_ready_collect`: order ready for collection (NEW)
- **Category:** Utility. **Button:** "View my order".
- **Body:**
```
Good news {{1}}, your order {{2}} is ready to collect at SPAR Pharmacy {{3}}.
Tap below to see the details.
```
- **Samples:** {{1}} = Michelle, {{2}} = SP-20270115-001, {{3}} = Wapadrand.

### 2.8 `order_on_the_way`: delivery order packed (NEW)
- **Category:** Utility. **Button:** "View my order".
- **Body:**
```
Hi {{1}}, your order {{2}} has been packed and is on its way from SPAR Pharmacy {{3}}.
Tap below to follow it.
```
- **Samples:** {{1}} = Michelle, {{2}} = SP-20270115-002, {{3}} = Wapadrand.

### 2.9 `new_message_from_pharmacy`: new chat message from the pharmacy (NEW)
- **Category:** Utility. **Button:** "Read my message".
- **Body:**
```
Hi {{1}}, you have a new message from SPAR Pharmacy {{2}}.
Tap below to read and reply.
```
- **Samples:** {{1}} = Michelle, {{2}} = Wapadrand.

### 2.10 `staff_reminder`: custom reminder typed by pharmacy staff (NEW)
- **Category:** Utility. **Button:** "Open my tracker".
- **Body:**
```
Hi {{1}}, a message from SPAR Pharmacy {{2}}: {{3}}
Tap below to respond.
```
- **Samples:** {{1}} = Michelle, {{2}} = Wapadrand, {{3}} = Please remember to bring your new script when you collect.
- Staff text must not contain health details. The staff screen will say so.

### 2.11 `win_back`: "we miss you" (NEW)
- **Category:** Marketing. **Button:** "See my tracker".
- **Body:**
```
Hi {{1}}, we miss you at SPAR Pharmacy {{2}}. {{3}}
Tap below to get started again, or pop into the store.
```
- **Samples:** {{1}} = Michelle, {{2}} = Wapadrand, {{3}} = Here is a little something to welcome you back.
- **Footer:** Reply STOP to opt out at any time.

### 2.12 `broadcast_announcement`: store announcement to all consented members (NEW)
- **Category:** Marketing (Utility if Meta accepts it for service notices such as opening hours). **Button:** "Open my tracker".
- **Body:**
```
Hi {{1}}, an update from SPAR Pharmacy {{2}}: {{3}}
Tap below to open your tracker.
```
- **Samples:** {{1}} = Michelle, {{2}} = Wapadrand, {{3}} = We are closed on Friday 25 December and open again on Monday.
- **Footer:** Reply STOP to opt out at any time.
- Meta may question a body that is mostly a variable. If rejected, add one more fixed sentence before {{3}}.

### 2.13 `otp_code`: login code (NEW, **REQUIRED**)
- **Category:** Authentication. Meta fixes the wording; choose the standard "copy code" button.
- **Body (Meta standard):** `{{1}} is your verification code.` with "Copy code" button and expiry of 10 minutes.
- **Required** since 9 Dec: WhatsApp is the main channel. Members get this code when they scan the counter flyer, the counter QR, or open their link. Without it they cannot sign in while SMS is not working.
- Button: choose **Copy code** (one-tap autofill is optional). The system sends the code as the body variable and as the button value.

---

## 2b. Delivery reports and replies (webhook) - please switch this on

This lets the system show "delivered", "read" or "not delivered" next to each invite, and stops messages to anyone who replies STOP.

1. In the Meta developer app (Zapmed-Notifications) open **WhatsApp > Configuration > Webhook**.
2. **Callback URL:** `https://spar.zapmed.africa/webhooks/spar-whatsapp`
3. **Verify token:** the random text Naz gives you privately (Captain Zan passes it on). Paste it exactly.
4. Press **Verify and save**. It only succeeds once our side has the same token.
5. Under **Webhook fields**, subscribe to **messages** (this one field carries both delivery reports and replies).
6. Make sure the new SPAR WhatsApp number's account (WABA) is subscribed to the app (it is when the number is added through the same app).

## 3. What to send back to us (Craig)

1. The **phone number ID** and **WABA ID** of the new number.
2. The **permanent token** for the system user (send it privately, not by email or screenshot).
3. A confirmation that each template in section 2 shows **Approved** (or the rejection reason).
4. The **template names** exactly as created, if any differ from section 2.
5. The current **messaging limit** and **quality rating**.
6. The **App secret** of the Meta app (App settings > Basic > App secret). Send it privately. Without it the system refuses every delivery report, on purpose.
7. Confirmation that the webhook in section 2b says **Verified**.

We then:
- put them in the SPAR settings (`SPAR_WHATSAPP_PHONE_NUMBER_ID`, `SPAR_WHATSAPP_TOKEN`, `SPAR_WA_TPL_*`),
- set `SPAR_WHATSAPP_APP_SECRET`, `SPAR_WHATSAPP_WEBHOOK_VERIFY_TOKEN` and `SPAR_WHATSAPP_ALLOWLIST=0832810909` (pilot: only Captain Zan's phone at first),
- run `php artisan spar:whatsapp-test 0832810909 --template=<name>` for each template,
- and only then switch the driver from `log` to `cloud_api`.

## 4. How the system uses these (for the build)

- Members never message us first, so every message is **proactive** and must use an approved template. Free text is only allowed within 24 hours of a member's reply.
- If a template has no approved name configured, the system sends by SMS instead.
- The code currently passes a template for the onboarding opt-in only. The follow-up project (`.kiro/specs/spar-onboarding-followup/`, Phase 6) wires every other send to its template.
- Config keys (all `SPAR_WA_TPL_*`): `ONBOARDING`, `ONBOARDING_DETAILS`, `ONBOARDING_REMINDER`, `MONTHLY`, `RENEWAL`, `MISSED`, `ORDER_READY`, `ORDER_ON_THE_WAY`, `NEW_MESSAGE`, `STAFF_REMINDER`, `WIN_BACK`, `BROADCAST`, `OTP`.

## 5. Not covered here
- Messages from the main ZapMed telehealth app (separate WhatsApp setup).
- Answering members' questions sent by WhatsApp (replies are not shown to staff yet; STOP is handled).
