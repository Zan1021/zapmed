<?php

namespace App\Console\Commands;

use App\Services\Assistant\ContentExtractor;
use App\Services\Assistant\EmbeddingService;
use App\Services\Assistant\KnowledgeIndexer;
use Illuminate\Console\Command;

class AssistantReindex extends Command
{
    protected $signature = 'assistant:reindex
        {--source=* : Only these sources (treatment, faq, page, help, admin)}
        {--force : Re-embed everything, even unchanged pieces}';

    protected $description = 'Refresh the AI assistant knowledge index from the website content';

    public function handle(KnowledgeIndexer $indexer, EmbeddingService $embeddings): int
    {
        if (! $embeddings->isConfigured()) {
            $this->warn('OPENAI_API_KEY is not set, so nothing can be indexed. The assistant will use its simple fallback.');

            return self::SUCCESS;
        }

        $only = array_values(array_filter((array) $this->option('source')));
        $bad = array_diff($only, ContentExtractor::TYPES);
        if ($bad) {
            $this->error('Unknown source: '.implode(', ', $bad).'. Use: '.implode(', ', ContentExtractor::TYPES));

            return self::FAILURE;
        }

        $stats = $indexer->reindex($only ?: null, (bool) $this->option('force'));

        $this->info(sprintf(
            'Pieces: %d. Embedded: %d. Unchanged: %d. Removed: %d. Failed: %d.',
            $stats['pieces'], $stats['embedded'], $stats['unchanged'], $stats['removed'], $stats['failed']
        ));

        return $stats['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
