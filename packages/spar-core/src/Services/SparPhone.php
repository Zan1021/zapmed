<?php

namespace Zapmed\SparCore\Services;

use Illuminate\Support\Collection;
use Zapmed\SparCore\Models\SparPatient;

/**
 * South African cellphone helpers for the join/claim flows.
 *
 * Numbers are stored encrypted; lookup uses the blind index (digits-only hash).
 * Stored numbers appear in two shapes (0821234567 and 27821234567), so both
 * are tried. No decrypting or scanning of other members' numbers.
 */
class SparPhone
{
    /** "+27 82 123 4567", "27821234567", "082 123 4567" -> "0821234567". Null when it is not a valid SA mobile number. */
    public function normalise(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === null || $digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0027')) {
            $digits = substr($digits, 4);
        } elseif (str_starts_with($digits, '27') && strlen($digits) === 11) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0') && strlen($digits) === 10) {
            $digits = substr($digits, 1);
        }

        // Nine digits remain for a South African number, starting 6, 7 or 8 for mobiles.
        if (strlen($digits) !== 9 || ! in_array($digits[0], ['6', '7', '8'], true)) {
            return null;
        }

        return '0' . $digits;
    }

    /** Same number masked for screens and logs: "082 *** 4567". */
    public function mask(string $local): string
    {
        return strlen($local) === 10 ? substr($local, 0, 3) . ' *** ' . substr($local, -4) : '***';
    }

    /**
     * Active MAIN members holding this number. Dependants are never matched:
     * their link would open the main member's page.
     *
     * @return Collection<int, SparPatient>
     */
    public function mainMembers(string $local): Collection
    {
        $nine = substr($local, -9);
        $hashes = array_values(array_filter([
            SparPatient::blindIndex('0' . $nine, 'phone'),
            SparPatient::blindIndex('27' . $nine, 'phone'),
        ]));

        if ($hashes === []) {
            return collect();
        }

        return SparPatient::query()
            ->where('is_primary_member', true)
            ->where('is_active', true)
            ->whereIn('cellphone_hash', $hashes)
            ->get();
    }
}
