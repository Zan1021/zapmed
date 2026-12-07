<?php

/*
|--------------------------------------------------------------------------
| AI assistant + knowledge base
|--------------------------------------------------------------------------
| Spec: .kiro/specs/ai-assistant-knowledge/
*/

return [
    'embedding_model' => env('AI_EMBEDDING_MODEL', 'text-embedding-3-small'),
    'chat_model' => env('AI_CHAT_MODEL', env('OPENAI_MODEL', 'gpt-4o-mini')),

    // Minimum cosine similarity for a stored piece to count as "the site has an answer". Tune on real questions.
    'answer_threshold' => (float) env('AI_ANSWER_THRESHOLD', 0.45),

    // Two unanswered questions at or above this similarity are treated as the same question.
    'dedupe_threshold' => (float) env('AI_DEDUPE_THRESHOLD', 0.88),

    // How many pieces are handed to the model as reference.
    'top_k' => 5,

    // Safety net on cost: maximum assistant answers per day across the whole site.
    'daily_call_cap' => (int) env('AI_DAILY_CALL_CAP', 2000),

    // Who is emailed (digest + new lead). Comma separated in AI_ASSISTANT_NOTIFY. Empty = notifications OFF.
    'notify_emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('AI_ASSISTANT_NOTIFY', ''))))),

    // Questions and hashed IPs older than this are purged by assistant:purge.
    'retention_months' => 12,

    // Chunking for the knowledge index (approximate words per piece).
    'chunk_words' => 260,

    // Fixed emergency reply is shown (no AI call) when the question contains any of these.
    'emergency_terms' => [
        'chest pain', 'heart attack', 'can\'t breathe', 'cannot breathe', 'difficulty breathing',
        'suicide', 'suicidal', 'kill myself', 'end my life', 'want to die', 'self harm', 'self-harm',
        'overdose', 'overdosed', 'severe bleeding', 'unconscious', 'stroke', 'seizure', 'anaphylaxis',
        'allergic reaction', 'poisoned',
    ],

    'emergency_reply' => 'This sounds like it could be an emergency. Please call 112 or go to your nearest emergency room right away. '
        . 'If you are thinking about harming yourself, you can call the SADAG helpline on 0800 567 567 at any time. '
        . 'Zapmed is not an emergency service.',
];
