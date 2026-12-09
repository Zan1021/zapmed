<?php

namespace App\Console\Commands;

use App\Spar\BulkSmsClient;
use App\Spar\SmsAllowList;
use Illuminate\Console\Command;

/**
 * Sends ONE test SMS to ONE number, through the same locks as the real
 * channel: SPAR_SMS_ENABLED must be true and the number must be on
 * SPAR_SMS_ALLOWLIST. Writes nothing to the database.
 *
 *   php artisan spar:sms-test 0832810909
 */
class SparSmsTest extends Command
{
    protected $signature = 'spar:sms-test {phone : Recipient cellphone (0xx or +27xx)}';

    protected $description = 'Send one test SMS via BulkSMS to an allow-listed number';

    public function handle(BulkSmsClient $client): int
    {
        $phone = (string) $this->argument('phone');

        if (!config('spar_sms.enabled')) {
            $this->error('SMS is switched off (SPAR_SMS_ENABLED=false). Nothing sent.');

            return self::FAILURE;
        }
        if (!SmsAllowList::allows($phone)) {
            $this->error(SmsAllowList::mask($phone) . ' is not on SPAR_SMS_ALLOWLIST. Nothing sent.');

            return self::FAILURE;
        }
        if (!$client->isConfigured()) {
            $this->error('BulkSMS token is not set (SPAR_SMS_TOKEN_ID / SPAR_SMS_TOKEN_SECRET). Nothing sent.');

            return self::FAILURE;
        }

        $sent = $client->send($phone, 'SPAR Wapadrand test message from the medication tracker. No action needed.');
        $sent ? $this->info('Sent to ' . SmsAllowList::mask($phone) . '.') : $this->error('BulkSMS did not accept the message. See the log.');

        return $sent ? self::SUCCESS : self::FAILURE;
    }
}
