<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_knowledge_chunks', function (Blueprint $table) {
            $table->id();
            $table->string('source_type', 20);   // treatment | faq | page | help | admin
            $table->string('source_ref');        // stable reference, e.g. "acne-treatment" or "entry:12"
            $table->unsignedSmallInteger('chunk_no')->default(0);
            $table->string('url')->nullable();   // where we send the visitor
            $table->string('title');
            $table->text('content');
            $table->char('content_hash', 40);
            $table->json('embedding')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('indexed_at')->nullable();
            $table->timestamps();

            $table->unique(['source_type', 'source_ref', 'chunk_no'], 'ai_chunks_source_unique');
            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_knowledge_chunks');
    }
};
