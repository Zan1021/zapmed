<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Onboarding follow-up (spec: .kiro/specs/spar-onboarding-followup).
 *
 *  - spar_patients: outreach state used by the follow-up list.
 *  - spar_outreach_events: audit trail, one row per event (no PHI in detail).
 *  - spar_claim_requests: people who scanned the counter flyer with a number we
 *    do not hold. Staff match them to a member; until then they see no data.
 *
 * SQLite-safe and idempotent (guards allow a re-run on partial state).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('spar_patients')) {
            Schema::table('spar_patients', function (Blueprint $table) {
                if (! Schema::hasColumn('spar_patients', 'outreach_status')) {
                    $table->string('outreach_status', 20)->nullable()->index();
                }
                if (! Schema::hasColumn('spar_patients', 'outreach_attempts')) {
                    $table->unsignedTinyInteger('outreach_attempts')->default(0);
                }
                if (! Schema::hasColumn('spar_patients', 'outreach_last_at')) {
                    $table->timestamp('outreach_last_at')->nullable();
                }
                if (! Schema::hasColumn('spar_patients', 'outreach_opened_at')) {
                    $table->timestamp('outreach_opened_at')->nullable();
                }
                if (! Schema::hasColumn('spar_patients', 'details_completed_at')) {
                    $table->timestamp('details_completed_at')->nullable();
                }
                if (! Schema::hasColumn('spar_patients', 'do_not_contact')) {
                    $table->boolean('do_not_contact')->default(false);
                }
                if (! Schema::hasColumn('spar_patients', 'outreach_note')) {
                    $table->text('outreach_note')->nullable();
                }
            });
        }

        if (! Schema::hasTable('spar_outreach_events')) {
            Schema::create('spar_outreach_events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('spar_patient_id')->index();
                $table->string('event', 30);              // invite_sent|reminder_sent|opened|consented|details_saved|failed|marked_dnc|note|qr_shown|claim_matched
                $table->string('channel', 20)->nullable(); // sms|whatsapp|qr|staff|flyer
                $table->string('template_key', 40)->nullable();
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->string('result', 20)->nullable();  // accepted|refused|failed
                $table->string('detail', 255)->nullable(); // never PHI
                $table->timestamp('created_at')->useCurrent();

                $table->index(['spar_patient_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('spar_claim_requests')) {
            Schema::create('spar_claim_requests', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('spar_pharmacy_id')->nullable()->index();
                $table->string('first_name', 100);
                $table->string('last_name', 100);
                $table->text('cellphone');                 // encrypted
                $table->string('cellphone_hash', 64)->nullable()->index();
                $table->text('email')->nullable();         // encrypted
                $table->string('status', 15)->default('pending')->index(); // pending|matched|rejected
                $table->unsignedBigInteger('matched_patient_id')->nullable();
                $table->unsignedBigInteger('handled_by_id')->nullable();
                $table->timestamp('consent_given_at')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('spar_claim_requests');
        Schema::dropIfExists('spar_outreach_events');

        if (Schema::hasTable('spar_patients')) {
            Schema::table('spar_patients', function (Blueprint $table) {
                foreach (['outreach_status', 'outreach_attempts', 'outreach_last_at', 'outreach_opened_at',
                          'details_completed_at', 'do_not_contact', 'outreach_note'] as $column) {
                    if (Schema::hasColumn('spar_patients', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
