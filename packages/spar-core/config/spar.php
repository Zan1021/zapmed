<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Onboarding Mode (mutually exclusive)
    |--------------------------------------------------------------------------
    |
    | Selects how patients get their contactable identity into the system.
    | A deployment runs in EXACTLY ONE mode (see spec FR-6, design §8.1):
    |
    |   'import'             The SPAR export carries contact details
    |                        (first name, surname, cellphone and/or email).
    |                        SparImportService populates identity directly;
    |                        no pharmacist data-entry required.
    |
    |   'pharmacist_capture' The export is a sales/transaction extract with NO
    |                        contact details. The CSV seeds medication history
    |                        (keyed on Profile Code); a pharmacist captures
    |                        name/surname/contact + consent via the capture UI.
    |
    | The deciding factor is simply whether the file carries contact columns.
    |
    */

    'onboarding_mode' => env('SPAR_ONBOARDING_MODE', 'pharmacist_capture'),

    /*
    |--------------------------------------------------------------------------
    | Import — file naming + FTP drop ingestion
    |--------------------------------------------------------------------------
    |
    | Two ways in (both dev'd, per Captain Zan):
    |   1. Manual upload via the admin "SPAR Data Imports" screen.
    |   2. Automated FTP drop: SPAR (or their vendor) drops the two files into
    |      a directory that an FTP server exposes; `spar:ingest-drop` (scheduled)
    |      pairs + imports them. This config only describes WHERE to look and HOW
    |      to recognise the two files — it provisions NO FTP server/credentials
    |      (that's infra, set up at deploy). Point 'drop_disk'/'drop_path' at the
    |      directory the FTP account writes to.
    |
    | File recognition is by filename substring (case-insensitive) so the exact
    | vendor names ("SalesExtract072026.csv", "Drug Usage 01 Sept 2026.xlsx")
    | and our demo names ("Demo SalesExtract...", "Demo Drug Usage...") both match.
    |
    */

    'import' => [
        // Filesystem disk + relative path the FTP account drops files into.
        'drop_disk' => env('SPAR_IMPORT_DROP_DISK', 'local'),
        'drop_path' => env('SPAR_IMPORT_DROP_PATH', 'spar-drop'),

        // Where processed files are moved to (archive) or whether to delete.
        // PHI-bearing files SHOULD be deleted after processing; archiving is
        // opt-in for non-prod debugging only.
        'archive_processed' => env('SPAR_IMPORT_ARCHIVE', false),
        'archive_path' => env('SPAR_IMPORT_ARCHIVE_PATH', 'spar-drop/processed'),

        // Filename substrings used to classify a dropped file.
        'sales_match' => env('SPAR_IMPORT_SALES_MATCH', 'salesextract'),
        'drug_usage_match' => env('SPAR_IMPORT_DRUG_MATCH', 'drug usage'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Deployment Host Mode
    |--------------------------------------------------------------------------
    |
    | 'integrated' = running inside ZapMed (telehealth bridge active).
    | 'standalone' = running as the independent SPAR app (NullTelehealthBridge).
    | Drives which TelehealthBridge binding is used and whether the renewal
    | "consult a ZapMed doctor" CTA is offered.
    |
    */

    'host_mode' => env('SPAR_HOST_MODE', 'integrated'),

    /*
    |--------------------------------------------------------------------------
    | Host User Model (integrated only)
    |--------------------------------------------------------------------------
    |
    | Integrated hosts (ZapMed) supply their User model class so SPAR can resolve
    | a linked user for identity fallback WITHOUT the package naming any host
    | class (AC-3). Standalone leaves this null — there is no users table and
    | identity comes entirely from SPAR-owned records.
    |
    */

    'user_model' => env('SPAR_USER_MODEL', 'App\\Models\\User'),

    /*
    |--------------------------------------------------------------------------
    | Blind Index Key (national patient identity)
    |--------------------------------------------------------------------------
    |
    | Profile Code and cellphone are encrypted at rest, so they cannot be matched
    | with a plain SQL WHERE. We store a deterministic keyed HMAC (blind index) of
    | each so a patient can be de-duplicated ACROSS pharmacies without decrypting
    | and without leaking PHI. This key is SEPARATE from APP_KEY and is rotatable
    | (rotation = re-run spar:backfill-blind-index). Set it per environment and
    | back it up — losing it means re-hashing from the still-encrypted plaintext.
    |
    | Falls back to APP_KEY only so local/test never crashes with an empty key;
    | production MUST set SPAR_BLIND_INDEX_KEY explicitly.
    |
    */

    'blind_index_key' => env('SPAR_BLIND_INDEX_KEY', env('APP_KEY', 'spar-dev-blind-index-key')),

    /*
    |--------------------------------------------------------------------------
    | Staff name resolver (host-supplied)
    |--------------------------------------------------------------------------
    |
    | The staff patient-detail view shows "onboarded by <pharmacist>". The
    | package stores only captured_by_id (a plain id — no host user class, AC-3).
    | The HOST supplies a resolver (callable or a class with a name($id) method)
    | that turns that id into a display name. Standalone binds PharmacyUser;
    | integrated ZapMed binds User. Null => the view falls back to "Staff #<id>".
    |
    */

    'staff_name_resolver' => null,

    /*
    |--------------------------------------------------------------------------
    | Group Promo Banners (mobi slider)
    |--------------------------------------------------------------------------
    |
    | Per-group advertising banners shown on the patient tracker after consent.
    | Uploads are resized to width x height and encoded as WebP (GD) for mobile.
    |
    */

    'banners' => [
        'disk' => env('SPAR_BANNER_DISK', 'public'),
        'width' => (int) env('SPAR_BANNER_WIDTH', 1080),
        'height' => (int) env('SPAR_BANNER_HEIGHT', 420),
        'quality' => (int) env('SPAR_BANNER_QUALITY', 78),
        'max_per_group' => (int) env('SPAR_BANNER_MAX', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Messaging Channels (WhatsApp-primary, SMS-fallback)
    |--------------------------------------------------------------------------
    |
    | Ordered priority list resolved by MessagingChannel (spec FR-12). The
    | first available/successful channel wins; later entries are fallbacks.
    |
    | NOTE: WhatsApp is the INTENDED primary but is DEFERRED — no provider is
    | provisioned yet (2026-09). Until then the pilot runs on in-app + email
    | + interim SMS. Adding 'whatsapp' later is a config + binding change only.
    |
    | The system must NEVER be configured SMS-less/WhatsApp-only in a way that
    | leaves a contactable patient unreachable — keep at least one working
    | text channel as a fallback.
    |
    */

    'channels' => array_values(array_filter(array_map('trim', explode(
        ',',
        env('SPAR_CHANNELS', 'inapp,email,sms')
    )))),

    /*
    |--------------------------------------------------------------------------
    | Channel Factories (host-injected concrete channels)
    |--------------------------------------------------------------------------
    |
    | Map of channel key => resolvable (class-string or callable) that produces
    | a MessagingChannel. The package ships portable in-app + email channels;
    | each HOST registers its own SMS (and later WhatsApp) implementation here
    | (ZapMed's SparServiceProvider adds 'sms' => App\Services\Spar\Channels\
    | SmsChannel::class). Left empty by default so the package has no host dep.
    |
    */

    'channel_factories' => [],

    'whatsapp' => [
        'enabled' => env('SPAR_WHATSAPP_ENABLED', false),

        // Driver: 'log' (default — no creds, records what it would send, so the
        // system is fully testable before Meta onboarding) or 'cloud_api'
        // (real Meta Cloud API direct). Flip to cloud_api once the WABA token +
        // phone number id are provisioned.
        'driver' => env('SPAR_WHATSAPP_DRIVER', 'log'),

        // Meta Cloud API credentials (cloud_api driver only).
        'phone_number_id' => env('SPAR_WHATSAPP_PHONE_NUMBER_ID'),
        'token' => env('SPAR_WHATSAPP_TOKEN'),
        'api_version' => env('SPAR_WHATSAPP_API_VERSION', 'v21.0'),
        'language' => env('SPAR_WHATSAPP_LANG', 'en'),

        // Some approved templates carry an IMAGE header (Meta then REQUIRES an
        // image header component on every send). Global fallback header image
        // URL (publicly reachable https). Per-template overrides go under
        // header_images.<template_name>. Leave null for text/no-header templates.
        'header_image' => env('SPAR_WA_HEADER_IMAGE'),
        'header_images' => [
            'onboarding_consent' => env('SPAR_WA_ONBOARDING_HEADER_IMAGE', env('SPAR_WA_HEADER_IMAGE')),
        ],

        // Meta-approved template NAMES, keyed by the payload template key the
        // app uses. Proactive (outside-24h-window) sends MUST use one of these.
        // Author the bodies for Meta submission (see docs/whatsapp-templates.md).
        'templates' => [
            'onboarding_consent' => env('SPAR_WA_TPL_ONBOARDING'),
            'onboarding_details' => env('SPAR_WA_TPL_ONBOARDING_DETAILS'),
            'onboarding_reminder' => env('SPAR_WA_TPL_ONBOARDING_REMINDER'),
            'monthly_collection' => env('SPAR_WA_TPL_MONTHLY'),
            'renewal_due' => env('SPAR_WA_TPL_RENEWAL'),
            'missed_renewal' => env('SPAR_WA_TPL_MISSED'),
            'order_ready_collect' => env('SPAR_WA_TPL_ORDER_READY'),
            'order_on_the_way' => env('SPAR_WA_TPL_ORDER_ON_THE_WAY'),
            'new_message_from_pharmacy' => env('SPAR_WA_TPL_NEW_MESSAGE'),
            'staff_reminder' => env('SPAR_WA_TPL_STAFF_REMINDER'),
            'win_back' => env('SPAR_WA_TPL_WIN_BACK'),
            'broadcast_announcement' => env('SPAR_WA_TPL_BROADCAST'),
            'otp_code' => env('SPAR_WA_TPL_OTP'),
        ],

        // Delivery reports and replies from Meta (webhook). The verify token is a
        // random string we choose and give Craig; the app secret comes from the
        // Meta app settings. Without the app secret every webhook call is refused.
        'webhook_verify_token' => env('SPAR_WHATSAPP_WEBHOOK_VERIFY_TOKEN'),
        'app_secret' => env('SPAR_WHATSAPP_APP_SECRET'),

        // Pilot lock for WhatsApp, same idea as the SMS approved list: comma
        // separated cell numbers that may receive a real WhatsApp message from
        // the follow-up sender. Empty = nobody. Only used while the driver is
        // 'cloud_api'; the 'log' driver never leaves the server.
        'allowlist' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('SPAR_WHATSAPP_ALLOWLIST', ''))
        ))),
    ],

    /*
    |--------------------------------------------------------------------------
    | Patient Tracker Link
    |--------------------------------------------------------------------------
    |
    | Patients have NO login (spec FR-9). Access is via a signed, expiring link
    | delivered over a messaging channel; an optional short OTP re-verifies a
    | returning visitor so a forwarded link cannot leak PHI.
    |
    */

    'link' => [
        'ttl_minutes' => (int) env('SPAR_LINK_TTL_MINUTES', 60 * 24 * 7), // 7 days
        'require_otp_reverify' => env('SPAR_LINK_REQUIRE_OTP', true),
        'otp_ttl_minutes' => (int) env('SPAR_OTP_TTL_MINUTES', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Onboarding follow-up (spec: .kiro/specs/spar-onboarding-followup)
    |--------------------------------------------------------------------------
    |
    | required: a member missing any of these is on the "needs_details" path and
    |           sees the details form after consent.
    | optional: asked on the same form when blank (never blocks).
    | copy:     wording shown on the consent screen and used in invites. Kept in
    |           config so SPAR can edit it without a code change. No health
    |           details may appear in any invite text.
    |
    */

    'onboarding' => [
        'required' => ['first_name', 'last_name', 'cellphone'],
        'optional' => ['email'],

        // Invites: at most `max_messages` per member, `cooldown_days` apart.
        'max_messages' => (int) env('SPAR_OUTREACH_MAX_MESSAGES', 3),
        'cooldown_days' => (int) env('SPAR_OUTREACH_COOLDOWN_DAYS', 3),
        // Bulk sends: most members one batch may contain.
        'bulk_cap' => (int) env('SPAR_OUTREACH_BULK_CAP', 25),

        // Counter QR (shown by staff for one identified member).
        'counter_qr_ttl_minutes' => (int) env('SPAR_COUNTER_QR_TTL_MINUTES', 15),

        'copy' => [
            'explain_title' => 'Your medication tracker',
            'explain' => 'See your repeat medication, get a reminder before it is due, order ahead and chat to your pharmacy. No password needed.',
            'consent_complete' => 'Before we show your medication details, we need your permission to process your health information and send you medication reminders.',
            'consent_needs_details' => 'We are setting up your medication tracker. First we need your permission to process your health information and send you medication reminders. Then we will ask you to confirm a few details.',
            'details_title' => 'Confirm your details',
            'details_intro' => 'Please check these details so your pharmacy can reach you.',
            'invite_sms' => 'Hi {first_name}, this is {pharmacy}. Tap the link to view and manage your chronic medication online.',
            'invite_details_sms' => 'Hi {first_name}, this is {pharmacy}. Tap the link to set up your medication tracker and confirm your details.',
            'reminder_sms' => 'Hi {first_name}, a reminder from {pharmacy}: your medication tracker is ready. Tap the link to finish setting up.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Reminders
    |--------------------------------------------------------------------------
    */

    'reminders' => [
        'monthly_lead_days' => (int) env('SPAR_REMINDER_LEAD_DAYS', 7),   // before dispense due
        'renewal_lead_days' => (int) env('SPAR_RENEWAL_LEAD_DAYS', 14),   // before final dispense
        'missed_followup_days' => (int) env('SPAR_MISSED_FOLLOWUP_DAYS', 7),
        'monthly_cycle_days' => (int) env('SPAR_REMINDER_CYCLE_DAYS', 30), // "remind me next cycle" length
    ],

    /*
    |--------------------------------------------------------------------------
    | Close-the-Loop Reconciler (import auto-resolve — FR-B5)
    |--------------------------------------------------------------------------
    |
    | On each import, dispense FACTS from the SPAR file are reconciled against
    | the in-app close-the-loop state (open / actioned / awaiting_patient /
    | snoozed / resolved). 'conflict_rule' decides who wins when the file and
    | the app disagree (decision D2):
    |
    |   'overlay'      (DEFAULT — Naz rec, D2 option A) The imported file is the
    |                  historical TRUTH; in-app actions are an overlay. A newly
    |                  imported real dispense RESOLVES the open loop it satisfies.
    |                  In-app resolutions the file has not (yet) confirmed are
    |                  LEFT in place ("pending our side") — the file is additive
    |                  truth, so a mere absence is not treated as a contradiction.
    |
    |   'system_wins'  (D2 option B) Only file facts drive state: confirmed
    |                  dispenses resolve their loop, AND any in-app resolution
    |                  NOT backed by a matching dispense fact is reopened, so the
    |                  app view is forced to match the SPAR system exactly.
    |
    | Both branches are built + tested; flip the rule with SPAR sign-off rather
    | than a code change.
    |
    */

    'reconciler' => [
        'enabled' => env('SPAR_RECONCILER_ENABLED', true),
        'conflict_rule' => env('SPAR_RECONCILER_CONFLICT_RULE', 'overlay'), // overlay | system_wins
    ],

    /*
    |--------------------------------------------------------------------------
    | Session / Scope Security (pharmacy staff)
    |--------------------------------------------------------------------------
    */

    'session_timeout_minutes' => (int) env('SPAR_SESSION_TIMEOUT_MINUTES', 15),

    /*
    |--------------------------------------------------------------------------
    | Consent
    |--------------------------------------------------------------------------
    |
    | The version string recorded against each consent grant (spec FR-7.3).
    | Bump when the consent wording changes so the evidence trail is exact.
    | The wording itself is defined by the compliance officer.
    |
    */

    'consent_version' => env('SPAR_CONSENT_VERSION', '1.0'),

    // Public privacy policy page (standalone route 'spar.privacy').
    'privacy' => [
        'contact_email' => env('SPAR_PRIVACY_EMAIL', 'privacy@zapmed.co.za'),
        'operator' => env('SPAR_PRIVACY_OPERATOR', 'Contro SACO (Pty) Ltd t/a Zapmed'),
        'updated' => env('SPAR_PRIVACY_UPDATED', '9 December 2026'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Health Coach (v1 — patient <-> pharmacy messenger + suggest-to-basket)
    |--------------------------------------------------------------------------
    |
    | The coach is the existing pharmacy-staff role (no dedicated coach account
    | in v1). Patients and staff exchange messages in-thread; staff can suggest
    | a product which the patient can add to their pending order (basket).
    | Outward "you have a new message" nudges ride the consent-gated
    | MessagingDispatcher and carry NO PHI.
    |
    */

    'coach' => [
        'enabled' => env('SPAR_COACH_ENABLED', true),
        'max_message_len' => (int) env('SPAR_COACH_MAX_MESSAGE_LEN', 2000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Branding (SPAR-branded pilot; white-label left possible, not built now)
    |--------------------------------------------------------------------------
    */

    'branding' => [
        'name' => env('SPAR_BRAND_NAME', 'SPAR Pharmacy'),
        'primary_color' => env('SPAR_BRAND_COLOR', '#006B3F'),
        'logo_path' => env('SPAR_BRAND_LOGO', null),
    ],

    /*
    |--------------------------------------------------------------------------
    | Layouts (host-supplied Blade layouts)
    |--------------------------------------------------------------------------
    |
    | The SPAR Livewire screens live in this package but render inside a
    | host-provided layout. Each host points these at its own layout view:
    |   - 'staff'   : the authenticated staff/admin shell
    |   - 'patient' : the no-login patient tracker shell
    | The package cannot ship these layouts (they belong to the host chrome),
    | so the defaults are the ZapMed integrated views; the standalone app
    | overrides them via env / its own config/spar.php.
    |
    */

    'layouts' => [
        'staff' => env('SPAR_LAYOUT_STAFF', 'layouts.app'),
        'patient' => env('SPAR_LAYOUT_PATIENT', 'layouts.spar-meds'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Route Middleware Groups (host-configured)
    |--------------------------------------------------------------------------
    |
    | The package ships routes/spar.php but each host decides how to gate them.
    | Defaults below match the ZapMed integrated host (role enum + web/auth).
    | The standalone app overrides these (its own guard, no role: enum).
    |   - public : patient tracker surface (public, signed-link/no-login)
    |   - staff  : authenticated pharmacy-staff area
    |   - admin  : authenticated admin area
    |
    | 'renewal_handoff_route' is the named route the signed renewal handoff
    | redirects to in the host (integrated = ZapMed 'dashboard').
    |
    */

    'route_middleware' => [
        'public' => ['web'],
        'staff' => ['web', 'auth', 'verified', 'role:pharmacy_staff', 'spar.scope', 'spar.timeout'],
        'admin' => ['web', 'auth', 'verified', 'role:admin'],
    ],

    'renewal_handoff_route' => env('SPAR_RENEWAL_HANDOFF_ROUTE', 'dashboard'),

    /*
    |--------------------------------------------------------------------------
    | Online Consultation (external link)
    |--------------------------------------------------------------------------
    |
    | A permanent link shown to patients in the tracker for booking an online
    | consultation to obtain a NEW prescription (e.g. ZapMed telehealth at
    | zapmed.co.za). This is a plain OUTBOUND LINK — deliberately NOT the
    | TelehealthBridge — so the standalone app can point patients at an online
    | consult provider WITHOUT reintroducing telehealth coupling (AC-4 stays
    | intact: no in-app booking/handoff, no zapmed_prescription_id written).
    | Set to null/empty to hide the button.
    |
    */

    'online_consult' => [
        'enabled' => env('SPAR_ONLINE_CONSULT_ENABLED', true),
        'url' => env('SPAR_ONLINE_CONSULT_URL', 'https://zapmed.co.za'),
        'label' => env('SPAR_ONLINE_CONSULT_LABEL', 'Book a ZapMed online consult'),
    ],

];
