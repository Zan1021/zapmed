<?php

namespace Zapmed\SparCore\Console;

use Illuminate\Console\Command;
use Zapmed\SparCore\Models\SparPatient;
use Zapmed\SparCore\Services\SparOutreachStatus;

/**
 * Sets the onboarding follow-up status for members that do not have one yet
 * (run once after deploying the follow-up migration; the list also heals itself).
 * Safe to run again: it only touches members with no status.
 */
class SparBackfillOutreach extends Command
{
    protected $signature = 'spar:backfill-outreach {--chunk=500 : Members per batch}';

    protected $description = 'Set the onboarding follow-up status for members that have none yet';

    public function handle(SparOutreachStatus $status): int
    {
        $chunk = max(1, (int) $this->option('chunk'));
        $total = 0;

        do {
            $done = $status->backfill(SparPatient::query(), $chunk);
            $total += $done;
        } while ($done === $chunk);

        $this->info("Set the follow-up status for {$total} member(s).");

        return self::SUCCESS;
    }
}