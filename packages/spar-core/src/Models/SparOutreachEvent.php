<?php

namespace Zapmed\SparCore\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One row per onboarding follow-up event (invite sent, link opened, consent,
 * details saved, ...). Audit trail only: never holds names, numbers or health
 * details.
 */
class SparOutreachEvent extends Model
{
    protected $table = 'spar_outreach_events';

    public $timestamps = false;

    protected $fillable = [
        'spar_patient_id',
        'event',
        'channel',
        'template_key',
        'actor_id',
        'result',
        'detail',
        'provider_message_id',
        'delivery_status',
        'delivery_updated_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'delivery_updated_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $event) {
            $event->created_at ??= now();
        });
    }

    public function patient()
    {
        return $this->belongsTo(SparPatient::class, 'spar_patient_id');
    }
}
