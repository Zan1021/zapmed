<?php

namespace App\Services\Assistant;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Turns text into a vector (a fingerprint of its meaning) using OpenAI embeddings.
 * Tests replace this class with a fake, so no real calls or cost.
 */
class EmbeddingService
{
    public function isConfigured(): bool
    {
        return (string) config('services.openai.api_key', '') !== '';
    }

    /**
     * @return array<int,float>|null null when the service is unavailable
     */
    public function embed(string $text): ?array
    {
        return $this->embedMany([$text])[0] ?? null;
    }

    /**
     * @param  array<int,string>  $texts
     * @return array<int,array<int,float>|null> same order as the input; null for any text that failed
     */
    public function embedMany(array $texts): array
    {
        $texts = array_values($texts);
        $out = array_fill(0, count($texts), null);

        if ($texts === [] || ! $this->isConfigured()) {
            return $out;
        }

        foreach (array_chunk($texts, 64, true) as $batch) {
            try {
                $response = Http::withToken((string) config('services.openai.api_key'))
                    ->timeout(30)
                    ->retry(2, 500, throw: false)
                    ->post('https://api.openai.com/v1/embeddings', [
                        'model' => config('ai_assistant.embedding_model'),
                        'input' => array_map(fn ($t) => mb_substr($t, 0, 6000), array_values($batch)),
                    ]);

                if ($response->failed()) {
                    Log::warning('Embedding request failed', ['status' => $response->status()]);

                    continue;
                }

                $keys = array_keys($batch);
                foreach ($response->json('data', []) as $row) {
                    $position = $row['index'] ?? null;
                    if ($position !== null && isset($keys[$position]) && isset($row['embedding'])) {
                        $out[$keys[$position]] = array_map('floatval', $row['embedding']);
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('Embedding request error', ['error' => $e->getMessage()]);
            }
        }

        return $out;
    }
}
