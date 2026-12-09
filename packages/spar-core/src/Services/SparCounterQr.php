<?php

namespace Zapmed\SparCore\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Zapmed\SparCore\Models\SparPatient;

/**
 * Counter QR: staff identify ONE member at the counter, show a QR for that
 * member, and the member scans it on their own phone.
 *
 * The link is signed (cannot be edited), expires after a few minutes, and
 * carries a one-time nonce held on the server, so a photo of the screen cannot
 * be reused after the member has finished.
 */
class SparCounterQr
{
    private const CACHE_PREFIX = 'spar_counter_qr_';

    /** Create a fresh link for one member. */
    public function issue(SparPatient $patient): string
    {
        $ttl = (int) config('spar.onboarding.counter_qr_ttl_minutes', 15);
        $nonce = Str::random(40);

        Cache::put(self::CACHE_PREFIX . $nonce, $patient->id, now()->addMinutes($ttl));

        return URL::temporarySignedRoute('spar.claim', now()->addMinutes($ttl), [
            'patient' => $patient->id,
            'n' => $nonce,
        ]);
    }

    /** True when the nonce exists, is unused and belongs to this member. */
    public function valid(?string $nonce, int $patientId): bool
    {
        return is_string($nonce) && $nonce !== ''
            && (int) Cache::get(self::CACHE_PREFIX . $nonce) === $patientId;
    }

    /** One use only. */
    public function burn(?string $nonce): void
    {
        if (is_string($nonce) && $nonce !== '') {
            Cache::forget(self::CACHE_PREFIX . $nonce);
        }
    }

    /** The permanent, per-store flyer link (signed, never expires). */
    public function flyerUrl(int $pharmacyId): string
    {
        return URL::signedRoute('spar.join', ['pharmacy' => $pharmacyId]);
    }
}
