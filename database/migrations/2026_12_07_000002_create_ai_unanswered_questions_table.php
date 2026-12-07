<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_unanswered_questions', function (Blueprint $table) {
            $table->id();
            $table->string('normalized_question');
            $table->text('example_question');
            $table->unsignedInteger('ask_count')->default(1);
            $table->string('status', 12)->default('open'); // open | answered | dismissed
            $table->json('embedding')->nullable();
            $table->timestamp('first_asked_at')->nullable();
            $table->timestamp('last_asked_at')->nullable();
            $table->string('last_source_page')->nullable();
            $table->text('answer')->nullable();
            $table->string('answer_link')->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->unsignedBigInteger('knowledge_entry_id')->nullable();
            $table->timestamp('digest_sent_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('normalized_question');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_unanswered_questions');
    }
};
