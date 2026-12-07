<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_conversations', function (Blueprint $table) {
            $table->string('answer_source', 12)->nullable();   // kb | fallback | emergency | error
            $table->boolean('answered')->default(true);
            $table->float('top_score')->nullable();
            $table->smallInteger('feedback')->nullable();      // 1 helpful, -1 not helpful
            $table->index('answered');
        });

        Schema::table('ai_knowledge_entries', function (Blueprint $table) {
            $table->string('link_url')->nullable();
            $table->unsignedBigInteger('source_question_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_conversations', function (Blueprint $table) {
            $table->dropIndex(['answered']);
            $table->dropColumn(['answer_source', 'answered', 'top_score', 'feedback']);
        });

        Schema::table('ai_knowledge_entries', function (Blueprint $table) {
            $table->dropColumn(['link_url', 'source_question_id']);
        });
    }
};
