<?php

namespace App\Spar;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Thin BulkSMS REST client (https://www.bulksms.com/developer/json/v1/).
 * Basic auth with the API token id and secret. This class only sends; the
 * decision of WHO may be texted lives in StandaloneSmsChannel + SmsAllowList.
 */
class BulkSmsClient
{
    public function isConfigured(): bool
    {
        return filled(config('spar_sms.token_id')) && filled(config('spar_sms.token_secret'));
    }

    /**
     * @param  string  $to  Cellphone number in any common SA format.
     * @return bool True when BulkSMS accepted the message.
     */
    public function send(string $to, string $body): bool
    {
        $number = SmsAllowList::normalise($to);
        if ($number === null || trim($body) === '') {
            return false;
        }

        $payload = ['to' => $number, 'body' => $body];
        if (filled(config('spar_sms.from'))) {
            $payload['from'] = (string) config('spar_sms.from');
        }

        try {
            $response = Http::withBasicAuth(
                (string) config('spar_sms.token_id'),
                (string) config('spar_sms.token_secret')
            )
                ->acceptJson()
                ->timeout(15)
                ->post((string) config('spar_sms.api_url'), $payload);
        } catch (\Throwable $e) {
            Log::warning('SPAR BulkSMS request failed', ['to' => SmsAllowList::mask($number), 'error' => $e->getMessage()]);

            return false;
        }

        if ($response->failed()) {
            // Provider error text only; never the credentials or message body.
            Log::warning('SPAR BulkSMS rejected the message', [
                'to' => SmsAllowList::mask($number),
                'status' => $response->status(),
                'response' => substr((string) $response->body(), 0, 300),
            ]);

            return false;
        }

        return true;
    }
}
