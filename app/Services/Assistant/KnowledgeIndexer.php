<?php

namespace App\Services\Assistant;

use App\Models\AiKnowledgeChunk;
use App\Models\AiKnowledgeEntry;
use Illuminate\Support\Facades\Cache;

/**
 * Keeps ai_knowledge_chunks in step with the site's content. Only pieces whose text changed are re-embedded.
 */
class KnowledgeIndexer
{
    public function __construct(
        private ContentExtractor $extractor,
        private EmbeddingService $embeddings,
    ) {}

    /**
     * @param  array<int,string>|null  $only  limit to some source types
     * @return array{pieces:int,embedded:int,unchanged:int,removed:int,failed:int}
     */
    public function reindex(?array $only = null, bool $force = false): array
    {
        $stats = ['pieces' => 0, 'embedded' => 0, 'unchanged' => 0, 'removed' => 0, 'failed' => 0];
        $types = $only ?: ContentExtractor::TYPES;

        $wanted = []; // key => piece
        foreach ($this->extractor->documents($types) as $doc) {
            foreach ($this->pieces($doc) as $piece) {
                $wanted[$this->key($piece['source_type'], $piece['source_ref'], $piece['chunk_no'])] = $piece;
            }
        }
        $stats['pieces'] = count($wanted);

        $existing = AiKnowledgeChunk::whereIn('source_type', $types)->get()->keyBy(
            fn ($c) => $this->key($c->source_type, $c->source_ref, $c->chunk_no)
        );

        // Remove pieces whose source no longer exists.
        foreach ($existing as $key => $chunk) {
            if (! isset($wanted[$key])) {
                $chunk->delete();
                $stats['removed']++;
            }
        }

        // Work out what needs a fresh embedding.
        $todo = [];
        foreach ($wanted as $key => $piece) {
            $current = $existing->get($key);
            if (! $force && $current && $current->content_hash === $piece['content_hash'] && ! empty($current->embedding)) {
                $stats['unchanged']++;

                continue;
            }
            $todo[$key] = $piece;
        }

        if ($todo !== []) {
            $keys = array_keys($todo);
            $vectors = $this->embeddings->embedMany(array_map(
                fn ($p) => $p['title']."\n".$p['content'],
                array_values($todo)
            ));

            foreach ($keys as $i => $key) {
                $piece = $todo[$key];
                $vector = $vectors[$i] ?? null;
                if ($vector === null) {
                    $stats['failed']++;

                    continue;
                }
                AiKnowledgeChunk::updateOrCreate(
                    ['source_type' => $piece['source_type'], 'source_ref' => $piece['source_ref'], 'chunk_no' => $piece['chunk_no']],
                    $piece + ['embedding' => $vector, 'is_active' => true, 'indexed_at' => now()]
                );
                $stats['embedded']++;
            }
        }

        $this->flushCache();

        return $stats;
    }

    /** Index (or re-index) one admin answer straight away. */
    public function indexEntry(AiKnowledgeEntry $entry): bool
    {
        $ref = 'entry:'.$entry->id;

        if (! $entry->is_active) {
            $this->removeEntry($entry);

            return true;
        }

        $piece = $this->pieces($this->extractor->entryDocument($entry))[0] ?? null;
        if (! $piece) {
            return false;
        }

        $vector = $this->embeddings->embed($piece['title']."\n".$piece['content']);
        if ($vector === null) {
            return false;
        }

        AiKnowledgeChunk::updateOrCreate(
            ['source_type' => 'admin', 'source_ref' => $ref, 'chunk_no' => 0],
            $piece + ['embedding' => $vector, 'is_active' => true, 'indexed_at' => now()]
        );
        $this->flushCache();

        return true;
    }

    public function removeEntry(AiKnowledgeEntry $entry): void
    {
        AiKnowledgeChunk::where('source_type', 'admin')->where('source_ref', 'entry:'.$entry->id)->delete();
        $this->flushCache();
    }

    public function flushCache(): void
    {
        Cache::forget(KnowledgeRetriever::CACHE_KEY);
    }

    /**
     * @param  array<string,mixed>  $doc
     * @return array<int,array<string,mixed>>
     */
    private function pieces(array $doc): array
    {
        $out = [];
        foreach ($this->extractor->chunk((string) $doc['text'], (int) config('ai_assistant.chunk_words', 260)) as $n => $text) {
            $out[] = [
                'source_type' => $doc['type'],
                'source_ref' => $doc['ref'],
                'chunk_no' => $n,
                'url' => $doc['url'],
                'title' => $doc['title'],
                'content' => $text,
                'content_hash' => sha1($doc['title']."\n".($doc['url'] ?? '')."\n".$text),
            ];
        }

        return $out;
    }

    private function key(string $type, string $ref, int $chunk): string
    {
        return "{$type}|{$ref}|{$chunk}";
    }
}
