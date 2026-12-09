<?php

namespace Zapmed\SparCore\Services;

use Zapmed\SparCore\Models\SparOutreachEvent;
use Zapmed\SparCore\Models\SparPatient;

/**
 * The one place that derives and stores a member's onboarding follow-up status
 * and writes the audit events. Views and components never set the status by hand.
 */
class SparOutreachStatus
{
    public const NO_NUMBER = 'no_number';
    public const NOT_CONTACTED = 'not_contacted';
    public const INVITED = 'invited';
    public const OPENED = 'opened';
    public const CONSENTED = 'consented';
    public const COMPLETED = 'completed';
    public const DECLINED = 'declined';
    public const DO_NOT_CONTACT = 'do_not_contact';
    public const FAILED = 'failed';

    /** Tab key => statuses shown in that tab. */
    public const TABS = [
        'no_number' => [self::NO_NUMBER],
        'not_contacted' => [self::NOT_CONTACTED],
        'invited' => [self::INVITED],
        'opened' => [self::OPENED, self::CONSENTED],
        'done' => [self::COMPLETED],
        'declined' => [self::DECLINED, self::DO_NOT_CONTACT, self::FAILED],
    ];

    public function __construct(private ?SparOnboardingPath $path = null)
    {
        $this->path ??= new SparOnboardingPath();
    }

    /** Work out the status from the member's current state. Does not save. */
    public function derive(SparPatient $patient): string
    {
        if ($patient->do_not_contact) {
            return self::DO_NOT_CONTACT;
        }

        if ($patient->consent_status === 'opted_out') {
            return self::DECLINED;
        }

        if ($patient->hasConsented()) {
            return $this->path->needsDetailsStep($patient) ? self::CONSENTED : self::COMPLETED;
        }

        if (trim((string) $patient->primaryPhone()) === '') {
            return self::NO_NUMBER;
        }

        if ((int) $patient->outreach_attempts > 0) {
            if ($patient->outreach_opened_at !== null) {
                return self::OPENED;
            }

            $last = SparOutreachEvent::where('spar_patient_id', $patient->id)
                ->whereIn('event', ['invite_sent', 'reminder_sent', 'failed'])
                ->orderByDesc('id')
                ->value('event');

            return $last === 'failed' ? self::FAILED : self::INVITED;
        }

        $failed = SparOutreachEvent::where('spar_patient_id', $patient->id)->where('event', 'failed')->exists();

        return $failed ? self::FAILED : self::NOT_CONTACTED;
    }

    /** Recompute and store. Returns the status. */
    public function refresh(SparPatient $patient): string
    {
        $status = $this->derive($patient);

        if ($patient->outreach_status !== $status) {
            $patient->forceFill(['outreach_status' => $status])->saveQuietly();
        }

        return $status;
    }

    /**
     * Write an audit event and refresh the status. `detail` must never hold PHI.
     */
    public function record(SparPatient $patient, string $event, array $meta = []): SparOutreachEvent
    {
        $row = SparOutreachEvent::create([
            'spar_patient_id' => $patient->id,
            'event' => $event,
            'channel' => $meta['channel'] ?? null,
            'template_key' => $meta['template_key'] ?? null,
            'actor_id' => $meta['actor_id'] ?? null,
            'result' => $meta['result'] ?? null,
            'detail' => isset($meta['detail']) ? mb_substr((string) $meta['detail'], 0, 255) : null,
            'provider_message_id' => $meta['provider_message_id'] ?? null,
            'delivery_status' => isset($meta['provider_message_id']) ? 'sent' : null,
        ]);

        $this->refresh($patient->refresh());

        return $row;
    }

    /**
     * Fill in the status for members that do not have one yet (new imports,
     * or members created before the follow-up feature). Runs from the list so
     * it heals itself, and from `spar:backfill-outreach`.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<SparPatient>  $query
     */
    public function backfill($query, int $limit = 2000): int
    {
        $done = 0;

        (clone $query)->whereNull('outreach_status')->limit($limit)->get()->each(function (SparPatient $p) use (&$done) {
            $this->refresh($p);
            $done++;
        });

        return $done;
    }

    /** First time the member opens their link. Later opens change nothing. */
    public function markOpened(SparPatient $patient): void
    {
        if ($patient->outreach_opened_at !== null) {
            return;
        }

        $patient->forceFill(['outreach_opened_at' => now()])->saveQuietly();
        $this->record($patient, 'opened', ['channel' => 'web']);
    }
}
