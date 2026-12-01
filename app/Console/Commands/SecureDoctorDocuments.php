<?php

namespace App\Console\Commands;

use App\Models\DoctorApplication;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * One-off: moves doctor applicants' ID documents and certificates from the public disk
 * (reachable by link) to the private disk. Safe to run more than once.
 */
class SecureDoctorDocuments extends Command
{
    protected $signature = 'zapmed:secure-doctor-documents {--dry-run : Show what would move without moving it}';

    protected $description = "Move doctor applicants' ID and certificate files from the public disk to the private disk";

    public function handle(): int
    {
        $public = Storage::disk('public');
        $private = Storage::disk('local');
        $moved = 0;
        $missing = 0;

        foreach (DoctorApplication::query()->get(['id', 'hpcsa_certificate_path', 'id_document_path']) as $application) {
            foreach (['hpcsa_certificate_path', 'id_document_path'] as $column) {
                $path = $application->{$column};

                if (! $path || ! $public->exists($path)) {
                    continue;
                }

                if ($this->option('dry-run')) {
                    $this->line("Would move {$path}");
                    $moved++;

                    continue;
                }

                // Copy first and check it arrived before deleting the public copy.
                $private->put($path, $public->get($path));

                if ($private->exists($path) && $private->size($path) === $public->size($path)) {
                    $public->delete($path);
                    $moved++;
                } else {
                    $missing++;
                    $this->error("Could not copy {$path}; left in place.");
                }
            }
        }

        $this->info(($this->option('dry-run') ? 'Would move' : 'Moved')." {$moved} file(s)".($missing ? ", {$missing} failed" : '').'.');

        return $missing ? self::FAILURE : self::SUCCESS;
    }
}
