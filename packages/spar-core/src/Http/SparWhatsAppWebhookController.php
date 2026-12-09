<?php

namespace Zapmed\SparCore\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Zapmed\SparCore\Models\SparOutreachEvent;
use Zapmed\SparCore\Models\SparPatient;
use Zapmed\SparCore\Services\SparOutreachStatus;
use Zapmed\SparCore\Services\SparPhone;

/**
 * Meta WhatsApp webhook: delivery reports and member replies.
 *
 *   GET   Meta's one-time check when Craig saves the webhook URL. We answer only
 *         when the verify token matches the one we gave him.
 *   POST  Every call must carry Meta's signature (X-Hub-Signature-256, an HMAC of
 *         the raw body with the app secret). Unsigned or wrongly signed calls are
 *         refused, so nobody can fake "delivered" or "STOP".
 *
 * What a POST can change:
 *   - statuses[]  sent / delivered / read / failed on the matching invite. A
 *                 failed invite does not use up one of the member's messages.
 *   - messages[]  a reply opens Meta's 24-hour window (free-form replies allowed);
 *                 "STOP" marks the member do-not-contact.
 *
 * Nothing in the reply text is stored.
 */
class SparWhatsAppWebhookController
{
    private const RANK = ['sent' => 1, 'delivered' => 2, 'read' => 3];

    private const STOP_WORDS = ['STOP', 'UNSUBSCRIBE', 'OPT OUT', 'OPTOUT', 'STOP ALL'];

    public function verify(Request $request)
    {
        $token = (string) config('spar.whatsapp.webhook_verify_token');

        if ($token !== ''
            && $request->query('hub_mode') === 'subscribe'
            && hash_equals($token, (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    public function receive(Request $request)
    {
        $secret = (string) config('spar.whatsapp.app_secret');
        $raw = $request->getContent();
        $given = (string) $request->header('X-Hub-Signature-256');

        if ($secret === '' || $given === '' || ! hash_equals('sha256=' . hash_hmac('sha256', $raw, $secret), $given)) {
            Log::warning('SPAR WhatsApp webhook refused: bad or missing signature');

            return response('Forbidden', 403);
        }

        $payload = json_decode($raw, true);
        if (! is_array($payload)) {
            return response('OK', 200);
        }

        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $value = (array) ($change['value'] ?? []);

                // This Meta app also carries other numbers (ZapMed's own). Only act on
                // events for the SPAR number, once its id is configured.
                $ours = (string) config('spar.whatsapp.phone_number_id');
                $theirs = (string) ($value['metadata']['phone_number_id'] ?? '');
                if ($ours !== '' && $theirs !== $ours) {
                    continue;
                }

                foreach ((array) ($value['statuses'] ?? []) as $status) {
                    $this->applyStatus((array) $status);
                }
                foreach ((array) ($value['messages'] ?? []) as $message) {
                    $this->applyInbound((array) $message);
                }
            }
        }

        // Meta retries anything that is not a 200, so always acknowledge.
        return response('OK', 200);
    }

    private function applyStatus(array $status): void
    {
        $id = (string) ($status['id'] ?? '');
        $new = (string) ($status['status'] ?? '');
        if ($id === '' || ! in_array($new, ['sent', 'delivered', 'read', 'failed'], true)) {
            return;
        }

        $event = SparOutreachEvent::where('provider_message_id', $id)->first();
        if (! $event) {
            return; // a reminder, order alert or login code: nothing to track here yet
        }

        $current = (string) $event->delivery_status;

        // Reports can arrive out of order. Only move forward; "failed" never undoes a "read".
        if ($new === 'failed') {
            if ($current === 'read' || $current === 'failed') {
                return;
            }
        } elseif ((self::RANK[$new] ?? 0) <= (self::RANK[$current] ?? 0)) {
            return;
        }

        $event->forceFill(['delivery_status' => $new, 'delivery_updated_at' => now()])->save();

        if ($new !== 'failed' || ! in_array($event->event, ['invite_sent', 'reminder_sent'], true)) {
            return;
        }

        $patient = SparPatient::find($event->spar_patient_id);
        if (! $patient) {
            return;
        }

        // The message never arrived: give the message back and allow a retry now.
        $patient->forceFill([
            'outreach_attempts' => max(0, (int) $patient->outreach_attempts - 1),
            'outreach_last_at' => null,
        ])->saveQuietly();

        $code = (string) ($status['errors'][0]['code'] ?? '');
        app(SparOutreachStatus::class)->record($patient, 'failed', [
            'channel' => 'whatsapp',
            'template_key' => $event->template_key,
            'result' => 'failed',
            'detail' => 'not delivered' . ($code !== '' ? " (WhatsApp error {$code})" : ''),
        ]);
    }

    private function applyInbound(array $message): void
    {
        $local = app(SparPhone::class)->normalise((string) ($message['from'] ?? ''));
        if ($local === null) {
            return;
        }

        $members = app(SparPhone::class)->mainMembers($local);
        if ($members->isEmpty()) {
            return;
        }

        $text = strtoupper(trim((string) ($message['text']['body'] ?? $message['button']['text'] ?? '')));
        $isStop = in_array($text, self::STOP_WORDS, true);

        foreach ($members as $patient) {
            // A reply opens Meta's 24-hour window for free-form messages.
            $meta = (array) ($patient->metadata ?? []);
            $meta['wa_last_inbound_at'] = now()->toIso8601String();
            $patient->forceFill(['metadata' => $meta])->saveQuietly();

            if ($isStop && ! $patient->do_not_contact) {
                $patient->forceFill(['do_not_contact' => true])->saveQuietly();
                app(SparOutreachStatus::class)->record($patient, 'marked_dnc', [
                    'channel' => 'whatsapp',
                    'detail' => 'member replied STOP',
                ]);
            }
        }
    }
}
