<?php

namespace Zapmed\SparCore\Services\Channels;

use Zapmed\SparCore\Contracts\MessagingChannel;
use Zapmed\SparCore\Models\SparPatient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * WhatsApp delivery channel — Meta Cloud API direct (spec FR-12, Phase 6.4/6.5).
 *
 * DRIVER SWITCH (`config('spar.whatsapp.driver')`, env SPAR_WHATSAPP_DRIVER):
 *   'log'       (default) — renders and LOGS the exact payload it would send.
 *                No HTTP, no credentials. Lets the whole system be tested and
 *                demoed BEFORE a WhatsApp Business Account / token exists.
 *   'cloud_api' — real POST to graph.facebook.com Cloud API. Requires
 *                phone_number_id + token in config.
 *
 * 24-HOUR SESSION WINDOW (Meta rule, spec FR-12.4 / 6.5):
 *   - Inside the 24h window since the patient's last inbound message, free-form
 *     text is allowed.
 *   - Outside it (all proactive reminders), only PRE-APPROVED TEMPLATES may be
 *     sent. If a proactive send has no template configured, we DO NOT send a
 *     free-form message (Meta would reject it); we report false so the
 *     dispatcher falls back to SMS.
 */
class WhatsAppChannel implements MessagingChannel
{
    /**
     * Meta's id for the last message this instance sent (wamid...), so the
     * caller can match later delivery reports to it. Null when nothing was sent.
     */
    public ?string $lastMessageId = null;

    /**
     * Send an approved template to a phone number that may not belong to any
     * member yet (for example the login code on the counter flyer).
     *
     * @param  array<int, string>  $vars  Body variables, in order.
     * @param  string|null  $button  Value for the template's first button (a link path, or the code for a copy-code button).
     */
    public function sendTemplateToPhone(string $phone, string $templateKey, array $vars, ?string $button = null): bool
    {
        $this->lastMessageId = null;

        $name = $this->resolveTemplateName($templateKey);
        if (! $this->enabled() || $name === null || trim($phone) === '') {
            return false;
        }

        return $this->dispatch(null, $this->templateMessage($phone, $name, [
            'vars' => $vars,
            'button_link' => $button,
        ]));
    }

    public function key(): string
    {
        return 'whatsapp';
    }

    /**
     * Reachable when WhatsApp is enabled and the patient has a cellphone.
     * (Meta uses the phone number as the WhatsApp identity.)
     */
    public function canReach(SparPatient $patient): bool
    {
        return $this->enabled() && !empty($patient->primaryPhone());
    }

    public function send(SparPatient $patient, array $payload): bool
    {
        $this->lastMessageId = null;

        $to = $patient->primaryPhone();
        if (!$this->enabled() || empty($to)) {
            return false;
        }

        $template = $payload['template'] ?? null;
        $withinWindow = $this->withinSessionWindow($patient);

        // Outside the 24h window, proactive sends MUST use an approved template.
        if (!$withinWindow) {
            $templateName = $this->resolveTemplateName($template);
            if (!$templateName) {
                Log::info('SPAR WhatsApp: proactive send outside 24h window with no approved template — deferring to fallback channel', [
                    'spar_patient_id' => $patient?->id,
                    'template_key' => $template,
                ]);

                return false;
            }

            return $this->dispatch($patient, $this->templateMessage($to, $templateName, $payload));
        }

        // Inside the window: a template is still preferred if provided, else free-form text.
        if ($template && $this->resolveTemplateName($template)) {
            return $this->dispatch($patient, $this->templateMessage($to, $this->resolveTemplateName($template), $payload));
        }

        return $this->dispatch($patient, $this->textMessage($to, $payload));
    }

    // ---- message builders ---------------------------------------------------

    /**
     * Free-form text (session-window only). Appends the tracker link + up to
     * two interactive reply buttons hint into the body for the log driver;
     * the cloud_api driver sends them as an interactive message where possible.
     */
    private function textMessage(string $to, array $payload): array
    {
        $body = (string) ($payload['body'] ?? '');
        if (!empty($payload['link'])) {
            $body = rtrim($body) . "\n\n" . $payload['link'];
        }

        return [
            'messaging_product' => 'whatsapp',
            'to' => $this->normalize($to),
            'type' => 'text',
            'text' => ['preview_url' => true, 'body' => $body],
        ];
    }

    /**
     * Template message (proactive / outside window). Body variables are passed
     * as ordered {{1}}, {{2}}… parameters; a URL button param carries the link.
     *
     * HEADER: the SPAR template uses ONE STATIC image header (same banner for
     * every send, uploaded into the approved template). A static header needs
     * NO component here — Meta renders it automatically. We therefore never
     * send a header component. (If a future template ever needs a per-message
     * dynamic image, add a 'header' component with the image link — but sending
     * a header the template doesn't expect, or omitting a required one, causes
     * Meta error #132000 param mismatch, so keep payload + template in lockstep.)
     */
    private function templateMessage(string $to, string $templateName, array $payload): array
    {
        $vars = array_values($payload['vars'] ?? []);
        $components = [];

        // HEADER: some approved templates (e.g. onboarding_consent) are created
        // with an IMAGE header. Meta then REQUIRES a header component with an
        // image on every send (else error #132012 "expected IMAGE, received
        // UNKNOWN"). Send one when a header image is configured (per-payload
        // override first, then the template-keyed config, then a global fallback).
        // Per template only: a header on a template that has none (for example the
        // login code) makes Meta refuse the message. The onboarding template's
        // config entry already falls back to SPAR_WA_HEADER_IMAGE.
        $headerImage = $payload['header_image']
            ?? config("spar.whatsapp.header_images.{$templateName}");

        if (!empty($headerImage)) {
            $components[] = [
                'type' => 'header',
                'parameters' => [[
                    'type' => 'image',
                    'image' => ['link' => $headerImage],
                ]],
            ];
        }

        if (!empty($vars)) {
            $components[] = [
                'type' => 'body',
                // Meta rejects variables with line breaks, tabs or long runs of spaces.
                'parameters' => array_map(fn ($v) => ['type' => 'text', 'text' => $this->cleanVar($v)], $vars),
            ];
        }

        // The template button needs the member's link even where the SMS text must
        // not carry one (BulkSMS refuses links on new accounts), so a send site can
        // pass utton_link separately from link.
        $buttonLink = $payload['button_link'] ?? $payload['link'] ?? null;
        if (!empty($buttonLink)) {
            $components[] = [
                'type' => 'button',
                'sub_type' => 'url',
                'index' => '0',
                'parameters' => [['type' => 'text', 'text' => $this->buttonUrlParam($buttonLink)]],
            ];
        }

        return [
            'messaging_product' => 'whatsapp',
            'to' => $this->normalize($to),
            'type' => 'template',
            'template' => [
                'name' => $templateName,
                'language' => ['code' => config('spar.whatsapp.language', 'en')],
                'components' => $components,
            ],
        ];
    }

    // ---- drivers ------------------------------------------------------------

    private function dispatch(?SparPatient $patient, array $message): bool
    {
        return match ($this->driver()) {
            'cloud_api' => $this->sendViaCloudApi($patient, $message),
            default => $this->sendViaLog($patient, $message),
        };
    }

    /**
     * Log driver — no network, no creds. Records exactly what WOULD be sent so
     * the flow is fully testable/demoable before Meta onboarding completes.
     */
    private function sendViaLog(?SparPatient $patient, array $message): bool
    {
        Log::channel(config('logging.channels.spar_audit') ? 'spar_audit' : 'stack')->info(
            'SPAR WhatsApp (log driver) — would send',
            ['spar_patient_id' => $patient?->id, 'message' => $message]
        );

        $this->lastMessageId = 'log-' . bin2hex(random_bytes(8));

        return true;
    }

    /**
     * Meta Cloud API driver. POSTs to the WABA phone number's /messages edge.
     */
    private function sendViaCloudApi(?SparPatient $patient, array $message): bool
    {
        $phoneNumberId = config('spar.whatsapp.phone_number_id');
        $token = config('spar.whatsapp.token');
        $version = config('spar.whatsapp.api_version', 'v21.0');

        if (empty($phoneNumberId) || empty($token)) {
            Log::warning('SPAR WhatsApp cloud_api driver missing phone_number_id/token — cannot send', [
                'spar_patient_id' => $patient?->id,
            ]);

            return false;
        }

        try {
            $response = Http::withToken($token)
                ->asJson()
                ->post("https://graph.facebook.com/{$version}/{$phoneNumberId}/messages", $message);

            if ($response->successful()) {
                $this->lastMessageId = (string) ($response->json('messages.0.id') ?? '') ?: null;

                return true;
            }

            Log::error('SPAR WhatsApp cloud_api send failed', [
                'spar_patient_id' => $patient?->id,
                'status' => $response->status(),
                'error' => $response->json('error.message') ?? $response->body(),
            ]);

            return false;
        } catch (\Throwable $e) {
            Log::error('SPAR WhatsApp cloud_api exception', [
                'spar_patient_id' => $patient?->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    // ---- helpers ------------------------------------------------------------

    private function driver(): string
    {
        return (string) config('spar.whatsapp.driver', 'log');
    }

    private function enabled(): bool
    {
        return (bool) config('spar.whatsapp.enabled', false);
    }

    /**
     * Map a payload template KEY (e.g. 'renewal_due') to the Meta-approved
     * template NAME configured for it. Returns null if none configured.
     */
    private function resolveTemplateName(?string $key): ?string
    {
        if (!$key) {
            return null;
        }
        $name = config("spar.whatsapp.templates.{$key}");

        return !empty($name) ? $name : null;
    }

    /**
     * Whether we're inside the 24h customer-service window for this patient,
     * based on the last recorded inbound message time in patient metadata.
     */
    private function withinSessionWindow(SparPatient $patient): bool
    {
        $meta = $patient->metadata ?? [];
        $last = $meta['wa_last_inbound_at'] ?? null;
        if (empty($last)) {
            return false;
        }

        try {
            return Carbon::parse($last)->gt(now()->subDay());
        } catch (\Throwable) {
            return false;
        }
    }

    private function normalize(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);

        // South African local (0XXXXXXXXX) → E.164 (27XXXXXXXXX).
        if (str_starts_with($digits, '0')) {
            $digits = '27' . substr($digits, 1);
        }

        return $digits;
    }

    /**
     * Convert a full tracker URL into the path+query the WhatsApp dynamic URL
     * button expects. Meta APPENDS the button parameter to the template's base
     * URL (e.g. base "https://spar.zapmed.africa/" + param "track/42?sig=…"),
     * so sending the full URL here would double the scheme+host and produce a
     * broken link. We strip the scheme+host and any leading slash, keeping the
     * path + query (+ fragment). Non-URL / relative input is returned as-is.
     */
    /** One line, single spaces, at most 1000 characters (Meta's limits for a template variable). */
    private function cleanVar(mixed $value): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return mb_substr($text !== '' ? $text : '-', 0, 1000);
    }

    private function buttonUrlParam(string $link): string
    {
        $parts = parse_url($link);

        // Not an absolute URL (no host) — assume it's already a relative path.
        if ($parts === false || empty($parts['host'])) {
            return ltrim($link, '/');
        }

        $out = ltrim($parts['path'] ?? '', '/');
        if (!empty($parts['query'])) {
            $out .= '?' . $parts['query'];
        }
        if (!empty($parts['fragment'])) {
            $out .= '#' . $parts['fragment'];
        }

        return $out;
    }
}
