<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A question the site could not answer. Repeats of the same meaning increase ask_count.
 */
class AiUnansweredQuestion extends Model
{
    public const OPEN = 'open';
    public const ANSWERED = 'answered';
    public const DISMISSED = 'dismissed';

    protected $fillable = [
        'normalized_question', 'example_question', 'ask_count', 'status', 'embedding',
        'first_asked_at', 'last_asked_at', 'last_source_page', 'answer', 'answer_link',
        'answered_by', 'answered_at', 'knowledge_entry_id', 'digest_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'embedding' => 'array',
            'first_asked_at' => 'datetime',
            'last_asked_at' => 'datetime',
            'answered_at' => 'datetime',
            'digest_sent_at' => 'datetime',
        ];
    }

    public function scopeOpen($query)
    {
        return $query->where('status', self::OPEN);
    }

    public function answeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }
}
