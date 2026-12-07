<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiKnowledgeEntry extends Model
{
    protected $fillable = [
        'title',
        'category',
        'content',
        'is_active',
        'sort_order',
        'created_by',
        'link_url',
        'source_question_id',
    ];

    protected static function booted(): void
    {
        // Keep the AI search index in step with admin edits (spec: ai-assistant-knowledge).
        static::saved(function (self $entry) {
            try {
                app(\App\Services\Assistant\KnowledgeIndexer::class)->indexEntry($entry);
            } catch (\Throwable $e) {
                report($e);
            }
        });

        static::deleted(function (self $entry) {
            try {
                app(\App\Services\Assistant\KnowledgeIndexer::class)->removeEntry($entry);
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order');
    }
}
