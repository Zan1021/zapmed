<?php

namespace App\Console\Commands;

use App\Models\AiConversation;
use App\Models\AiUnansweredQuestion;
use Illuminate\Console\Command;

class AssistantPurge extends Command
{
    protected $signature = 'assistant:purge';

    protected $description = 'Delete assistant conversations and dismissed/answered questions older than the retention period';

    public function handle(): int
    {
        $cutoff = now()->subMonths((int) config('ai_assistant.retention_months', 12));

        $conversations = AiConversation::where('created_at', '<', $cutoff)->delete();
        $questions = AiUnansweredQuestion::whereIn('status', [AiUnansweredQuestion::ANSWERED, AiUnansweredQuestion::DISMISSED])
            ->where('updated_at', '<', $cutoff)->delete();

        $this->info("Removed {$conversations} old conversation(s) and {$questions} closed question(s).");

        return self::SUCCESS;
    }
}
