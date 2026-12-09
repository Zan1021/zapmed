<?php

namespace Tests\Support;

use Zapmed\SparCore\Contracts\MessagingChannel;
use Zapmed\SparCore\Models\SparPatient;

/** Test double for the SMS channel: records what would be texted; can be told to refuse. */
class FakeSmsChannel implements MessagingChannel
{
    public static array $sent = [];
    public static bool $succeed = true;

    public function key(): string
    {
        return 'sms';
    }

    public function canReach(SparPatient $patient): bool
    {
        return true;
    }

    public function send(SparPatient $patient, array $payload): bool
    {
        if (! self::$succeed) {
            return false;
        }
        self::$sent[] = ['patient' => $patient->id] + $payload;

        return true;
    }
}