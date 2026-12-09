<?php

namespace Zapmed\SparCore\Services;

/**
 * Pilot lock for real WhatsApp messages: while the 'cloud_api' driver is on,
 * only numbers on SPAR_WHATSAPP_ALLOWLIST may be messaged. Empty list = nobody.
 * The 'log' driver never leaves the server, so it is always allowed.
 *
 * Used by every WhatsApp send that is not consent-gated (invites, login codes).
 */
class SparWhatsAppAllowList
{
    public function __construct(private SparPhone $phone)
    {
    }

    public function allows(?string $phone): bool
    {
        if (config('spar.whatsapp.driver') !== 'cloud_api') {
            return true;
        }

        $local = $this->phone->normalise($phone);
        if ($local === null) {
            return false;
        }

        foreach ((array) config('spar.whatsapp.allowlist', []) as $allowed) {
            if ($this->phone->normalise((string) $allowed) === $local) {
                return true;
            }
        }

        return false;
    }
}
