<?php

namespace App\Services\Assistant;

/**
 * Removes contact details and ID numbers from visitor text before it is stored (POPIA).
 */
class PiiScrubber
{
    public static function scrub(string $text): string
    {
        // Email addresses
        $text = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email removed]', $text) ?? $text;

        // South African ID numbers: 13 digits
        $text = preg_replace('/\b\d{13}\b/', '[id removed]', $text) ?? $text;

        // Phone numbers: +27 / 0 prefix, 9-10 digits, optional spaces, dashes, brackets
        $text = preg_replace('/(?<!\d)(?:\+?27|0)[\s\-()]*\d(?:[\s\-()]*\d){7,9}(?!\d)/', '[phone removed]', $text) ?? $text;

        return trim($text);
    }

    /** Lower-case, single spaces, no punctuation noise. Used for grouping identical questions. */
    public static function normalise(string $text): string
    {
        $text = mb_strtolower(self::scrub($text));
        $text = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }
}
