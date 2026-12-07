<?php

namespace App\Services\Assistant;

use App\Models\AiKnowledgeEntry;
use App\Models\AiUnansweredQuestion;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the admin inbox of questions the site could not answer.
 */
class UnansweredQuestionService
{
    public function __construct(private KnowledgeIndexer $indexer) {}

    /**
     * Record that a question could not be answered. Repeats of the same meaning raise ask_count
     * instead of creating a new row.
     *
     * @param  array<int,float>|null  $embedding
     */
    public function record(string $question, ?array $embedding, ?string $sourcePage = null): AiUnansweredQuestion
    {
        $clean = PiiScrubber::scrub($question);
        $normalised = PiiScrubber::normalise($question);
        $now = now();

        $match = AiUnansweredQuestion::open()->where('normalized_question', $normalised)->first();

        if (! $match && $embedding !== null) {
            $threshold = (float) config('ai_assistant.dedupe_threshold', 0.88);
            $best = 0.0;
            foreach (AiUnansweredQuestion::open()->whereNotNull('embedding')->get() as $candidate) {
                $score = Similarity::cosine($embedding, (array) $candidate->embedding);
                if ($score >= $threshold && $score > $best) {
                    $best = $score;
                    $match = $candidate;
                }
            }
        }

        if ($match) {
            $match->update([
                'ask_count' => $match->ask_count + 1,
                'last_asked_at' => $now,
                'last_source_page' => $sourcePage ?: $match->last_source_page,
            ]);

            return $match;
        }

        return AiUnansweredQuestion::create([
            'normalized_question' => mb_substr($normalised, 0, 250),
            'example_question' => $clean,
            'ask_count' => 1,
            'status' => AiUnansweredQuestion::OPEN,
            'embedding' => $embedding,
            'first_asked_at' => $now,
            'last_asked_at' => $now,
            'last_source_page' => $sourcePage,
        ]);
    }

    /**
     * Admin writes the answer once. It becomes a knowledge entry that is searchable straight away.
     */
    public function answer(AiUnansweredQuestion $question, string $answer, ?string $link, ?int $adminId): AiKnowledgeEntry
    {
        $entry = DB::transaction(function () use ($question, $answer, $link, $adminId) {
            $entry = AiKnowledgeEntry::create([
                'title' => mb_substr($question->example_question, 0, 190),
                'category' => 'faq',
                'content' => $answer,
                'link_url' => $link ?: null,
                'source_question_id' => $question->id,
                'is_active' => true,
                'sort_order' => (int) AiKnowledgeEntry::max('sort_order') + 1,
                'created_by' => $adminId,
            ]);

            $question->update([
                'status' => AiUnansweredQuestion::ANSWERED,
                'answer' => $answer,
                'answer_link' => $link ?: null,
                'answered_by' => $adminId,
                'answered_at' => now(),
                'knowledge_entry_id' => $entry->id,
            ]);

            return $entry;
        });

        $this->indexer->indexEntry($entry);

        return $entry;
    }

    public function dismiss(AiUnansweredQuestion $question): void
    {
        $question->update(['status' => AiUnansweredQuestion::DISMISSED]);
    }
}
