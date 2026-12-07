<?php

namespace App\Console\Commands;

use App\Mail\AiUnansweredDigest;
use App\Models\AiUnansweredQuestion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class AssistantSendDigest extends Command
{
    protected $signature = 'assistant:send-digest';

    protected $description = 'Email admin the questions the website could not answer (only new ones, only if notifications are on)';

    public function handle(): int
    {
        $to = (array) config('ai_assistant.notify_emails', []);
        if ($to === []) {
            $this->line('Notifications are off (AI_ASSISTANT_NOTIFY is empty).');

            return self::SUCCESS;
        }

        $new = AiUnansweredQuestion::open()->whereNull('digest_sent_at')->orderByDesc('ask_count')->limit(20)->get();
        if ($new->isEmpty()) {
            $this->line('Nothing new to report.');

            return self::SUCCESS;
        }

        Mail::to($to)->send(new AiUnansweredDigest($new, AiUnansweredQuestion::open()->count()));

        AiUnansweredQuestion::whereIn('id', $new->pluck('id'))->update(['digest_sent_at' => now()]);
        $this->info("Digest sent with {$new->count()} question(s).");

        return self::SUCCESS;
    }
}
