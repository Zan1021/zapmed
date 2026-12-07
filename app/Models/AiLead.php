<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A website visitor who left contact details through the AI assistant.
 * Shown in the CRM area as "Website enquiries", labelled with where it came from (source_label).
 */
class AiLead extends Model
{
    protected $fillable = [
        'email', 'name', 'phone', 'question', 'unanswered_question_id', 'conversation_id',
        'consent_at', 'status', 'source_page', 'source_label', 'patient_id', 'answer_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'consent_at' => 'datetime',
            'answer_sent_at' => 'datetime',
        ];
    }

    public function scopeNew($query)
    {
        return $query->where('status', 'new');
    }
}
