<?php

namespace App\Services\Assistant;

use App\Models\AiKnowledgeChunk;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Finds the stored pieces closest in meaning to a question.
 */
class KnowledgeRetriever
{
    public const CACHE_KEY = 'ai_assistant.chunk_vectors';

    /**
     * @param  array<int,float>  $questionVector
     * @return array{chunks: Collection<int,AiKnowledgeChunk>, top_score: float}
     */
    public function search(array $questionVector, ?int $limit = null): array
    {
        $limit ??= (int) config('ai_assistant.top_k', 5);

        $scores = [];
        foreach ($this->vectors() as $id => $vector) {
            $scores[$id] = Similarity::cosine($questionVector, $vector);
        }
        arsort($scores);
        $top = array_slice($scores, 0, $limit, true);

        if ($top === []) {
            return ['chunks' => collect(), 'top_score' => 0.0];
        }

        $chunks = AiKnowledgeChunk::whereIn('id', array_keys($top))->get()
            ->each(fn ($c) => $c->setAttribute('score', $top[$c->id]))
            ->sortByDesc('score')
            ->values();

        return ['chunks' => $chunks, 'top_score' => (float) reset($top)];
    }

    /** @return array<int,array<int,float>> chunk id => vector */
    private function vectors(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addMinutes(30), function () {
            return AiKnowledgeChunk::active()->get(['id', 'embedding'])
                ->mapWithKeys(fn ($c) => [$c->id => $c->embedding])
                ->all();
        });
    }
}
