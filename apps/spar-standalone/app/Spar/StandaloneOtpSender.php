<?php

namespace App\Spar;

use Zapmed\SparCore\Contracts\OtpSender;
use Illuminate\Support\Facades\Log;

/**
 * Standalone OTP transport (spec FR-9). Sends the one-time login/verification
 * code as a plain text (no link, so BulkSMS accepts it).
 *
 * Follows the same pilot locks as every other SMS:
 *   - SPAR_SMS_ENABLED=false -> the code is only audit-logged (development and
 *     tests); returns true so local flows keep working.
 *   - enabled, number NOT on SPAR_SMS_ALLOWLIST -> refused (returns false).
 *   - enabled, number on the list -> sent through BulkSMS.
 *
 * The code itself is never written to the log when a real send is configured.
 */
class StandaloneOtpSender implements OtpSender
{
    public function __construct(private BulkSmsClient $client)
    {
    }

    public function sendOtp(string $phone, string $code): bool
    {
        $audit = Log::channel(config('logging.channels.spar_audit') ? 'spar_audit' : 'stack');

        if (! config('spar_sms.enabled')) {
            $audit->info('SPAR OTP not sent (SMS switched off, logged only)', [
                'to' => SmsAllowList::mask($phone), 'code' => $code,
            ]);

            return true;
        }

        if (! SmsAllowList::allows($phone)) {
            $audit->warning('SPAR OTP BLOCKED: number is not on the pilot allowlist', [
                'to' => SmsAllowList::mask($phone),
            ]);

            return false;
        }

        if (! $this->client->isConfigured()) {
            $audit->warning('SPAR OTP not sent: BulkSMS token is not set', ['to' => SmsAllowList::mask($phone)]);

            return false;
        }

        $minutes = (int) config('spar.link.otp_ttl_minutes', 10);
        $sent = $this->client->send(
            $phone,
            "Your SPAR verification code is {$code}. It expires in {$minutes} minutes. Do not share it."
        );

        $audit->info($sent ? 'SPAR OTP sent via BulkSMS' : 'SPAR OTP failed at BulkSMS', [
            'to' => SmsAllowList::mask($phone),
        ]);

        return $sent;
    }
}
