<?php

/*
|--------------------------------------------------------------------------
| SPAR standalone: SMS (BulkSMS) settings
|--------------------------------------------------------------------------
|
| Pilot safety, in order of strength:
|   1. `enabled` is OFF by default. While off, nothing leaves the server;
|      messages are only written to the audit log.
|   2. `allowlist` is EMPTY by default. Even when enabled, an SMS is sent
|      only to a number on this list. Everyone else is refused and logged.
|
| There is deliberately no "allow everyone" switch. Going wider than the
| pilot is a code and config decision made on purpose, not an env typo.
|
*/

return [
    'enabled' => (bool) env('SPAR_SMS_ENABLED', false),

    // BulkSMS API token (id + secret), from the BulkSMS "API tokens" page.
    'token_id' => env('SPAR_SMS_TOKEN_ID'),
    'token_secret' => env('SPAR_SMS_TOKEN_SECRET'),

    // Optional registered sender name (BulkSMS must approve it first).
    'from' => env('SPAR_SMS_FROM'),

    'api_url' => env('SPAR_SMS_API_URL', 'https://api.bulksms.com/v1/messages'),

    // Comma-separated cellphone numbers that may receive real SMS, e.g.
    // "0832810909,0821234567". Empty = nobody.
    'allowlist' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SPAR_SMS_ALLOWLIST', ''))
    ))),
];
