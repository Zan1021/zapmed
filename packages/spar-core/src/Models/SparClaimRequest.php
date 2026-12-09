<?php

namespace Zapmed\SparCore\Models;

use Illuminate\Database\Eloquent\Model;
use Zapmed\PlatformSupport\Concerns\EncryptsSensitiveFields;

/**
 * Someone scanned the counter flyer with a cell number we do not hold.
 * They proved they control the number (one-time code) and consented, but they
 * are NOT linked to a member until staff match them. Until then they see no
 * member data at all.
 */
class SparClaimRequest extends Model
{
    use EncryptsSensitiveFields;

    public const PENDING = 'pending';
    public const MATCHED = 'matched';
    public const REJECTED = 'rejected';

    protected $table = 'spar_claim_requests';

    protected array $encryptedFields = ['cellphone', 'email'];

    protected $fillable = [
        'spar_pharmacy_id',
        'first_name',
        'last_name',
        'cellphone',
        'cellphone_hash',
        'email',
        'status',
        'matched_patient_id',
        'handled_by_id',
        'consent_given_at',
        'ip_address',
    ];

    protected function casts(): array
    {
        return ['consent_given_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $claim) {
            if ($claim->isDirty('cellphone') || ($claim->cellphone && empty($claim->cellphone_hash))) {
                $claim->cellphone_hash = SparPatient::blindIndex($claim->cellphone, 'phone');
            }
        });
    }

    public function scopePending($query)
    {
        return $query->where('status', self::PENDING);
    }

    public function pharmacy()
    {
        return $this->belongsTo(SparPharmacy::class, 'spar_pharmacy_id');
    }

    public function matchedPatient()
    {
        return $this->belongsTo(SparPatient::class, 'matched_patient_id');
    }
}
