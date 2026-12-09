<?php

namespace App\Spar;

/**
 * The only cellphone numbers the pilot may text. An empty list allows nobody.
 */
class SmsAllowList
{
    /**
     * Normalise a South African cellphone number to +27XXXXXXXXX so
     * "0832810909", "+27 83 281 0909" and "27832810909" compare equal.
     * Returns null when the input has no usable digits.
     */
    public static function normalise(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '' || $digits === null) {
            return null;
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (str_starts_with($digits, '0')) {
            $digits = '27' . substr($digits, 1);
        }

        return '+' . $digits;
    }

    public static function allows(?string $phone): bool
    {
        $number = self::normalise($phone);
        if ($number === null) {
            return false;
        }

        foreach ((array) config('spar_sms.allowlist', []) as $allowed) {
            if (self::normalise((string) $allowed) === $number) {
                return true;
            }
        }

        return false;
    }

    /** Last 3 digits only, for logs: "+27*******909". */
    public static function mask(?string $phone): string
    {
        $number = self::normalise($phone) ?? '';

        return strlen($number) > 6 ? substr($number, 0, 3) . str_repeat('*', strlen($number) - 6) . substr($number, -3) : '***';
    }
}
