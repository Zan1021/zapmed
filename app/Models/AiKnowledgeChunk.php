<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One searchable piece of ZapMed content with its embedding.
 * Built by App\Services\Assistant\KnowledgeIndexer. Spec: .kiro/specs/ai-assistant-knowledge/
 */
class AiKnowledgeChunk extends Model
{
    protected $fillable = [
        'source_type', 'source_ref', 'chunk_no', 'url', 'title', 'content',
        'content_hash', 'embedding', 'is_active', 'indexed_at',
    ];

    protected function casts(): array
    {
        return [
            'embedding' => 'array',
            'is_active' => 'boolean',
            'indexed_at' => 'datetime',
        ];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->whereNotNull('embedding');
    }
}
