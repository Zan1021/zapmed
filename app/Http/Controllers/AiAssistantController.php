<?php

namespace App\Http\Controllers;

use App\Mail\AiLeadReceived;
use App\Models\AiConversation;
use App\Models\AiLead;
use App\Models\AiUnansweredQuestion;
use App\Services\AiAssistantService;
use App\Services\Assistant\PiiScrubber;
use App\Services\Assistant\SourceLabel;
use App\Services\Assistant\UnansweredQuestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

class AiAssistantController extends Controller
{
    public function __construct(
        private AiAssistantService $assistant,
        private UnansweredQuestionService $unanswered,
    ) {}

    /**
     * Handle a visitor question (home page bar, topic bars, chat widget).
     */
    public function ask(Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'required|string|max:500',
            'page' => 'nullable|string|max:300',
        ]);

        // Rate limit: 10 queries per minute per IP
        $key = 'ai-assistant:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return response()->json([
                'response' => 'You\'re asking too many questions too quickly. Please wait a moment and try again.',
                'treatment_slug' => null,
                'treatment_name' => null,
                'treatment_url' => null,
                'page_url' => null,
                'page_title' => null,
                'needs_lead_offer' => false,
            ], 429);
        }

        RateLimiter::hit($key, 60);

        $message = (string) $request->input('message');
        $result = $this->assistant->ask($message);
        $page = SourceLabel::path($request->input('page') ?: $request->header('Referer'));

        $questionId = null;
        if (! $result['answered'] && $result['answer_source'] !== 'emergency') {
            $questionId = $this->unanswered->record($message, $result['embedding'], $page)->id;
        }

        // Log the conversation. Contact details and ID numbers are removed first; the IP is stored only as a hash.
        $conversation = AiConversation::create([
            'question' => PiiScrubber::scrub($message),
            'response' => $result['response'],
            'matched_treatment_slug' => $result['treatment_slug'],
            'matched_treatment_name' => $result['treatment_name'],
            'had_match' => ! empty($result['page_url']),
            'ip_address' => substr(hash('sha256', $request->ip().config('app.key')), 0, 40),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 250),
            'source_page' => $page,
            'answer_source' => $result['answer_source'],
            'answered' => $result['answered'],
            'top_score' => $result['top_score'],
        ]);

        return response()->json([
            'response' => $result['response'],
            'treatment_slug' => $result['treatment_slug'],
            'treatment_name' => $result['treatment_name'],
            'treatment_url' => $result['treatment_slug'] ? route('treatments.show', $result['treatment_slug'], false) : null,
            'page_url' => $result['page_url'],
            'page_title' => $result['page_title'],
            'needs_lead_offer' => $result['needs_lead_offer'],
            'conversation_id' => $conversation->id,
            'question_id' => $questionId,
        ]);
    }

    /**
     * A visitor leaves contact details so the team can answer personally.
     */
    public function lead(Request $request): JsonResponse
    {
        // Hidden field that real visitors never fill in. Bots do. Pretend success.
        if ($request->filled('website')) {
            return response()->json(['ok' => true]);
        }

        $data = $request->validate([
            'email' => 'required|email:rfc|max:190',
            'name' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:30',
            'consent' => 'accepted',
            'conversation_id' => 'nullable|integer',
            'question_id' => 'nullable|integer',
            'page' => 'nullable|string|max:300',
        ]);

        $key = 'ai-lead:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['ok' => false, 'message' => 'Please wait a moment and try again.'], 429);
        }
        RateLimiter::hit($key, 60);

        $conversation = ! empty($data['conversation_id']) ? AiConversation::find($data['conversation_id']) : null;
        $question = ! empty($data['question_id']) ? AiUnansweredQuestion::find($data['question_id']) : null;
        $page = SourceLabel::path($data['page'] ?? null) ?? $conversation?->source_page;

        $email = mb_strtolower(trim($data['email']));

        // Same person, same question, within ten minutes: do not create a second row.
        $duplicate = AiLead::where('email', $email)
            ->where('unanswered_question_id', $question?->id)
            ->where('created_at', '>=', now()->subMinutes(10))
            ->exists();

        if (! $duplicate) {
            $lead = AiLead::create([
                'email' => $email,
                'name' => $data['name'] ?? null,
                'phone' => $data['phone'] ?? null,
                'question' => $conversation?->question ?? $question?->example_question,
                'unanswered_question_id' => $question?->id,
                'conversation_id' => $conversation?->id,
                'consent_at' => now(),
                'status' => 'new',
                'source_page' => $page,
                'source_label' => SourceLabel::forPage($page),
            ]);

            $this->notifyNewLead($lead);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Thumbs up / down on an answer.
     */
    public function feedback(Request $request): JsonResponse
    {
        $data = $request->validate([
            'conversation_id' => 'required|integer|exists:ai_conversations,id',
            'value' => 'required|in:1,-1',
        ]);

        $key = 'ai-feedback:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 20)) {
            return response()->json(['ok' => false], 429);
        }
        RateLimiter::hit($key, 60);

        AiConversation::whereKey($data['conversation_id'])->update(['feedback' => (int) $data['value']]);

        return response()->json(['ok' => true]);
    }

    private function notifyNewLead(AiLead $lead): void
    {
        $to = (array) config('ai_assistant.notify_emails', []);
        if ($to === []) {
            return; // notifications are OFF until AI_ASSISTANT_NOTIFY is set
        }

        try {
            Mail::to($to)->send(new AiLeadReceived($lead));
        } catch (\Throwable $e) {
            report($e); // never fail the visitor because an email could not be sent
        }
    }
}
