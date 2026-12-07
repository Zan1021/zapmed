<?php

namespace Tests\Fakes;

use App\Services\Assistant\EmbeddingService;

/**
 * Stand-in for OpenAI embeddings in tests: no network, no cost, and similar wording gives similar vectors
 * (a hashed bag of words), so "answered or not" behaves predictably.
 */
class FakeEmbeddingService extends EmbeddingService
{
    public int $calls = 0;

    public function isConfigured(): bool
    {
        return true;
    }

    public function embedMany(array $texts): array
    {
        $this->calls += count($texts);

        return array_map(fn ($t) => $this->vector((string) $t), array_values($texts));
    }

    /** @return array<int,float> */
    private function vector(string $text): array
    {
        $v = array_fill(0, 256, 0.0);
        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            if (mb_strlen($word) < 4) {
                continue;
            }
            $v[crc32($word) % 256] += 1.0;
        }

        return $v;
    }
}
