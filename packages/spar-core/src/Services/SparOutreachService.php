<?php

namespace Zapmed\SparCore\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Zapmed\SparCore\Contracts\MessagingChannel;
use Zapmed\SparCore\Models\SparPatient;
use Zapmed\SparCore\Services\Channels\WhatsAppChannel;

/**
 * Sends the onboarding invite and its reminders to ONE member, one place for
 * every guard. The follow-up list (single and bulk) calls this and nothing else.
 *
 * Invites go out BEFORE consent exists, so they bypass the consent-gated
 * MessagingDispatcher on purpose (same reason PatientDetail::sendOptIn does).
 * That makes these guards the only protection, so they are strict:
 *
 *   dependant            only main members are invited
 *   do_not_contact       staff or the member said stop
 *   declined             the member withdrew consent
 *   already_done         consented already
 *   no_number            nothing to send to
 *   max_reached          at most `max_messages` per member (invite + reminders)
 *   too_soon             at least `cooldown_days` between messages
 *   channel_unavailable  the chosen channel is off, blocked or has no approved template
 *   not_allowed          pilot approved-numbers list refused the number
 *
 * A blocked or failed send never uses up one of the member's messages.
 */
class SparOutreachService
{
    public function __construct(
        private SparOutreachStatus $status,
        private SparOnboardingPath $path,
        private SparPhone $phone,
    ) {
    }

    /** Plain-words reasons for the staff screen. */
    public const REASONS = [
        'dependant' => 'Dependants are not invited',
        'do_not_contact' => 'Marked do not contact',
        'declined' => 'Declined consent',
        'already_done' => 'Already set up',
        'no_number' => 'No cell number',
        'max_reached' => 'Already had the maximum messages',
        'too_soon' => 'Messaged too recently',
        'channel_unavailable' => 'That channel is not available',
        'not_allowed' => 'Number is not on the approved list',
        'send_failed' => 'The provider did not accept the message',
    ];

    /** Which channels the UI may offer right now. @return array<string, bool> */
    public function channels(): array
    {
        return [
            'sms' => $this->smsChannel() !== null,
            'whatsapp' => (bool) config('spar.whatsapp.enabled', false)
                && $this->templateName($this->templateKey(null, 0)) !== null,
        ];
    }

    /** Why this member cannot be messaged right now, or null when they can. */
    public function blockedReason(SparPatient $patient): ?string
    {
        if (! $patient->is_primary_member) {
            return 'dependant';
        }
        if ($patient->do_not_contact) {
            return 'do_not_contact';
        }
        if ($patient->consent_status === 'opted_out') {
            return 'declined';
        }
        if ($patient->hasConsented()) {
            return 'already_done';
        }
        if (trim((string) $patient->primaryPhone()) === '') {
            return 'no_number';
        }
        if ((int) $patient->outreach_attempts >= (int) config('spar.onboarding.max_messages', 3)) {
            return 'max_reached';
        }

        $cooldown = (int) config('spar.onboarding.cooldown_days', 3);
        if ($patient->outreach_last_at !== null && $patient->outreach_last_at->gt(now()->subDays($cooldown))) {
            return 'too_soon';
        }

        return null;
    }

    /**
     * @return array{ok: bool, reason: ?string, channel: string}
     */
    public function sendInvite(SparPatient $patient, string $channel = 'sms', ?int $actorId = null, bool $fallbackToSms = false): array
    {
        $result = $this->attempt($patient, $channel, $actorId);

        if (! $result['ok'] && $fallbackToSms && $channel !== 'sms'
            && in_array($result['reason'], ['channel_unavailable', 'not_allowed', 'send_failed'], true)) {
            $result = $this->attempt($patient, 'sms', $actorId);
        }

        return $result;
    }

    private function attempt(SparPatient $patient, string $channel, ?int $actorId): array
    {
        $fail = function (string $reason) use ($patient, $channel, $actorId) {
            // Refusals before sending are not events worth keeping for a member who
            // cannot be messaged at all; real send problems are.
            if (in_array($reason, ['channel_unavailable', 'not_allowed', 'send_failed'], true)) {
                $this->status->record($patient, 'failed', [
                    'channel' => $channel, 'actor_id' => $actorId, 'result' => 'refused', 'detail' => $reason,
                ]);
            }

            return ['ok' => false, 'reason' => $reason, 'channel' => $channel];
        };

        if ($reason = $this->blockedReason($patient)) {
            return ['ok' => false, 'reason' => $reason, 'channel' => $channel];
        }

        $attempts = (int) $patient->outreach_attempts;
        $isReminder = $attempts > 0;
        $templateKey = $this->templateKey($patient, $attempts);

        $impl = match ($channel) {
            'whatsapp' => $this->whatsappChannel(),
            default => $this->smsChannel(),
        };
        if ($impl === null) {
            return $fail('channel_unavailable');
        }

        if ($channel === 'whatsapp' && ! $this->whatsappAllows((string) $patient->primaryPhone())) {
            return $fail('not_allowed');
        }

        $link = $this->trackerLink($patient);
        $firstName = trim((string) $patient->first_name) !== '' ? trim((string) $patient->first_name) : 'there';
        $pharmacy = $this->pharmacyName($patient);

        $payload = [
            'subject' => config('spar.branding.name', 'SPAR Pharmacy') . ': your medication tracker',
            'body' => $this->body($templateKey, $firstName, $pharmacy),
            'link' => $link,
            'template' => $templateKey,
            'vars' => $templateKey === 'onboarding_consent' ? [$firstName] : [$firstName, $pharmacy],
        ];

        if ($channel === 'whatsapp' && $this->templateName($templateKey) === null) {
            return $fail('channel_unavailable');
        }

        try {
            $sent = $impl->send($patient, $payload);
        } catch (\Throwable $e) {
            Log::warning('SPAR outreach send threw', ['spar_patient_id' => $patient->id, 'error' => $e->getMessage()]);
            $sent = false;
        }

        if (! $sent) {
            return $fail('send_failed');
        }

        $patient->forceFill([
            'outreach_attempts' => $attempts + 1,
            'outreach_last_at' => now(),
        ])->saveQuietly();

        $this->status->record($patient, $isReminder ? 'reminder_sent' : 'invite_sent', [
            'channel' => $channel, 'template_key' => $templateKey, 'actor_id' => $actorId, 'result' => 'accepted',
        ]);

        return ['ok' => true, 'reason' => null, 'channel' => $channel];
    }

    /** Which template this message uses (also decides the wording for SMS). */
    public function templateKey(?SparPatient $patient, int $attempts): string
    {
        if ($attempts > 0) {
            return 'onboarding_reminder';
        }

        return $patient !== null && $this->path->for($patient) === SparOnboardingPath::NEEDS_DETAILS
            ? 'onboarding_details'
            : 'onboarding_consent';
    }

    private function body(string $templateKey, string $firstName, string $pharmacy): string
    {
        $copyKey = match ($templateKey) {
            'onboarding_reminder' => 'reminder_sms',
            'onboarding_details' => 'invite_details_sms',
            default => 'invite_sms',
        };

        return strtr((string) config("spar.onboarding.copy.{$copyKey}"), [
            '{first_name}' => $firstName,
            '{pharmacy}' => $pharmacy,
        ]);
    }

    private function pharmacyName(SparPatient $patient): string
    {
        $name = $patient->pharmacy?->name;

        return trim((string) $name) !== '' ? (string) $name : (string) config('spar.branding.name', 'SPAR Pharmacy');
    }

    private function trackerLink(SparPatient $patient): string
    {
        $ttl = (int) config('spar.link.ttl_minutes', 60 * 24 * 7);

        return URL::temporarySignedRoute('spar.track', now()->addMinutes($ttl), ['patient' => $patient->id]);
    }

    private function templateName(string $key): ?string
    {
        $name = config("spar.whatsapp.templates.{$key}");

        return is_string($name) && trim($name) !== '' ? $name : null;
    }

    /** While the real WhatsApp driver is on, only approved numbers may be messaged. */
    private function whatsappAllows(string $phone): bool
    {
        if (config('spar.whatsapp.driver') !== 'cloud_api') {
            return true; // 'log' driver never leaves the server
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

    private function smsChannel(): ?MessagingChannel
    {
        return $this->resolve(config('spar.channel_factories.sms'));
    }

    private function whatsappChannel(): ?MessagingChannel
    {
        if (! config('spar.whatsapp.enabled', false)) {
            return null;
        }

        return app(WhatsAppChannel::class);
    }

    private function resolve(mixed $factory): ?MessagingChannel
    {
        try {
            $instance = is_callable($factory) ? $factory() : (is_string($factory) && class_exists($factory) ? app($factory) : null);
        } catch (\Throwable) {
            return null;
        }

        return $instance instanceof MessagingChannel ? $instance : null;
    }
}
