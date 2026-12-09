<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Delivery reports for onboarding messages: the provider's message id, so a
 * WhatsApp status report (sent / delivered / read / failed) can be matched to
 * the invite it belongs to. SQLite-safe and idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('spar_outreach_events')) {
            return;
        }

        Schema::table('spar_outreach_events', function (Blueprint $table) {
            if (! Schema::hasColumn('spar_outreach_events', 'provider_message_id')) {
                $table->string('provider_message_id', 128)->nullable()->index();
            }
            if (! Schema::hasColumn('spar_outreach_events', 'delivery_status')) {
                $table->string('delivery_status', 20)->nullable(); // sent|delivered|read|failed
            }
            if (! Schema::hasColumn('spar_outreach_events', 'delivery_updated_at')) {
                $table->timestamp('delivery_updated_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('spar_outreach_events')) {
            return;
        }

        Schema::table('spar_outreach_events', function (Blueprint $table) {
            foreach (['provider_message_id', 'delivery_status', 'delivery_updated_at'] as $column) {
                if (Schema::hasColumn('spar_outreach_events', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
