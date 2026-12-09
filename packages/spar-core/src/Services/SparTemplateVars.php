<?php

namespace Zapmed\SparCore\Services;

use Illuminate\Support\Facades\URL;
use Zapmed\SparCore\Models\SparPatient;

/**
 * Values every WhatsApp template needs, in one place so each send site builds
 * its payload the same way. See apps/spar-standalone/docs/whatsapp-templates-complete.md.
 *
 * Nothing here may contain health details (medicine names, conditions).
 */
class SparTemplateVars
{
    /** First name, or "there" when we do not have one. */
    public static function first(SparPatient $patient): string
    {
        $name = trim((string) $patient->first_name);

        return $name !== '' ? $name : 'there';
    }

    /** Short pharmacy name for message wording. */
    public static function pharmacy(SparPatient $patient): string
    {
        $name = trim((string) $patient->pharmacy?->name);

        return $name !== '' ? $name : (string) config('spar.branding.name', 'SPAR Pharmacy');
    }

    /** The member's private, signed, expiring tracker link. */
    public static function trackerLink(SparPatient $patient): string
    {
        return URL::temporarySignedRoute(
            'spar.track',
            now()->addMinutes((int) config('spar.link.ttl_minutes', 60 * 24 * 7)),
            ['patient' => $patient->id]
        );
    }
}
