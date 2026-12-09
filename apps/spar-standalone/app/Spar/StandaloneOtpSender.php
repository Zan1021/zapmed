<?php

namespace App\Spar;

use Illuminate\Support\Facades\Log;
use Zapmed\SparCore\Contracts\OtpSender;
use Zapmed\SparCore\Services\Channels\WhatsAppChannel;
use Zapmed\SparCore\Services\SparWhatsAppAllowList;

/**
 * Standalone OTP transport (spec FR-9): the one-time login/verification code.
 *
 * WhatsApp first, text message as backup (decision 9 Dec: WhatsApp is the
 * main channel). WhatsApp is used when it is switched on, the approved
 * `otp_code` template is configured, and the pilot WhatsApp list allows the
 * number. Otherwise, or if WhatsApp refuses, the code goes by SMS under the
 * usual SMS locks:
 *   - SPAR_SMS_ENABLED=false -> the code is only audit-logged (development and
 *     tests); returns true so local flows keep working.
 *   - enabled, number NOT on SPAR_SMS_ALLOWLIST -> refused (returns false).
 *   - enabled, number on the list -> sent through BulkSMS.
 *
 * The code itself is never written to the log when a real send is configured.
 */
class StandaloneOtpSender implements OtpSender
{
    public function __construct(
        private BulkSmsClient $client,
        private WhatsAppChannel $whatsapp,
        private SparWhatsAppAllowList $whatsappList,
    ) {
    }

    public function sendOtp(string $phone, string $code): bool
    {
        $audit = Log::channel(config('logging.channels.spar_audit') ? 'spar_audit' : 'stack');

        if ($this->viaWhatsApp($phone, $code)) {
            $audit->info('SPAR OTP sent via WhatsApp', ['to' => SmsAllowList::mask($phone)]);

            return true;
        }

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

    private function viaWhatsApp(string $phone, string $code): bool
    {
        if (! config('spar.whatsapp.enabled') || ! filled(config('spar.whatsapp.templates.otp_code'))) {
            return false;
        }

        if (! $this->whatsappList->allows($phone)) {
            return false;
        }

        try {
            // Authentication template: the code is the body variable AND the copy-code button value.
            return $this->whatsapp->sendTemplateToPhone($phone, 'otp_code', [$code], $code);
        } catch (\Throwable $e) {
            Log::warning('SPAR OTP via WhatsApp threw, falling back to SMS', ['error' => $e->getMessage()]);

            return false;
        }
    }
}
