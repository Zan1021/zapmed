<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_leads', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->string('name')->nullable();
            $table->string('phone', 30)->nullable();
            $table->text('question')->nullable();            // scrubbed of contact details
            $table->unsignedBigInteger('unanswered_question_id')->nullable();
            $table->unsignedBigInteger('conversation_id')->nullable();
            $table->timestamp('consent_at');
            $table->string('status', 12)->default('new');    // new | contacted
            $table->string('source_page')->nullable();
            $table->string('source_label');                  // e.g. "AI Assistant - Home page"
            $table->unsignedBigInteger('patient_id')->nullable(); // set when the same email later signs up
            $table->timestamp('answer_sent_at')->nullable();
            $table->timestamps();

            $table->index('email');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_leads');
    }
};
