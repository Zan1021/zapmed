<?php

namespace App\Spar;

use Illuminate\Support\Facades\Log;
use Zapmed\SparCore\Contracts\MessagingChannel;
use Zapmed\SparCore\Models\SparPatient;

/**
 * Standalone SMS channel (spec FR-12.2, design §5.1). The text channel for
 * the standalone deploy, sent through BulkSMS.
 *
 * Every SMS, whether from the invite, reminders or a broadcast, passes through
 * this class, so the pilot rules live here and nowhere else:
 *   - SPAR_SMS_ENABLED=false  -> nothing is sent; the SMS is only audit-logged.
 *   - enabled, number NOT on SPAR_SMS_ALLOWLIST -> refused (returns false).
 *   - enabled, number on the list -> sent through BulkSMS.
 */
class StandaloneSmsChannel implements MessagingChannel
{
    public function __construct(private BulkSmsClient $client)
    {
    }

    public function key(): string
    {
        return 'sms';
    }

    public function canReach(SparPatient $patient): bool
    {
        $phone = $patient->primaryPhone();
        if (empty($phone)) {
            return false;
        }

        // While live sending is on, only approved numbers count as reachable.
        return config('spar_sms.enabled') ? SmsAllowList::allows($phone) : true;
    }

    public function send(SparPatient $patient, array $payload): bool
    {
        $phone = $patient->primaryPhone();
        if (empty($phone)) {
            return false;
        }

        $body = $payload['body'] ?? '';
        if (!empty($payload['link'])) {
            $body = rtrim($body) . "\n" . $payload['link'];
        }

        $audit = Log::channel(config('logging.channels.spar_audit') ? 'spar_audit' : 'stack');
        $masked = SmsAllowList::mask($phone);

        if (!config('spar_sms.enabled')) {
            $audit->info('SPAR SMS not sent (SMS switched off, logged only)', [
                'spar_patient_id' => $patient->id, 'to' => $masked,
            ]);

            return true;
        }

        if (!SmsAllowList::allows($phone)) {
            $audit->warning('SPAR SMS BLOCKED: number is not on the pilot allowlist', [
                'spar_patient_id' => $patient->id, 'to' => $masked,
            ]);

            return false;
        }

        if (!$this->client->isConfigured()) {
            $audit->warning('SPAR SMS not sent: BulkSMS token is not set', [
                'spar_patient_id' => $patient->id, 'to' => $masked,
            ]);

            return false;
        }

        $sent = $this->client->send($phone, $body);
        $audit->info($sent ? 'SPAR SMS sent via BulkSMS' : 'SPAR SMS failed at BulkSMS', [
            'spar_patient_id' => $patient->id, 'to' => $masked,
        ]);

        return $sent;
    }
}
