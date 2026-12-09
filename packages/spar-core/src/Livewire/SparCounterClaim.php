<?php

namespace Zapmed\SparCore\Livewire;

use Livewire\Attributes\Locked;
use Zapmed\SparCore\Models\SparPatient;
use Zapmed\SparCore\Services\SparCounterQr;
use Zapmed\SparCore\Services\SparOutreachStatus;
use Zapmed\SparCore\Services\SparPatientSession;

/**
 * The staff-shown counter QR. Staff have already identified the member at the
 * counter; the member scans, types their own cell number and proves it with a
 * one-time code. The number is then saved on THEIR record and they continue
 * to consent, details and the dashboard.
 *
 * The link is signed, short lived and single use (see SparCounterQr).
 */
class SparCounterClaim extends SparJoinBase
{
    #[Locked]
    public int $patientId = 0;

    #[Locked]
    public string $nonce = '';

    public function mount(SparPatient $patient): void
    {
        $nonce = (string) request()->query('n', '');

        if (! app(SparCounterQr::class)->valid($nonce, $patient->id)) {
            $this->step = 'expired';

            return;
        }

        $this->patientId = $patient->id;
        $this->nonce = $nonce;
    }

    protected function mode(): string
    {
        return 'counter';
    }

    protected function canStart(): bool
    {
        return $this->patientId !== 0 && app(SparCounterQr::class)->valid($this->nonce, $this->patientId);
    }

    protected function onVerified(string $local): void
    {
        $qr = app(SparCounterQr::class);

        if ($this->patientId === 0 || ! $qr->valid($this->nonce, $this->patientId)) {
            $this->step = 'expired';

            return;
        }

        $patient = SparPatient::where('id', $this->patientId)->where('is_primary_member', true)->first();
        if (! $patient) {
            $this->step = 'expired';

            return;
        }

        // Single use: burn before anything else so a second scan cannot repeat this.
        $qr->burn($this->nonce);

        $changed = $patient->cellphone !== $local;
        if ($changed) {
            $patient->update(['cellphone' => $local]);
        }
        $patient->refreshOnboardingStatus();

        if (SparPatient::hasOutreachColumns()) {
            app(SparOutreachStatus::class)->record($patient, 'qr_claimed', [
                'channel' => 'qr',
                'result' => 'accepted',
                'detail' => $changed ? 'number saved' : 'number confirmed',
            ]);
        }

        $session = app(SparPatientSession::class);
        $session->establish($patient);
        $session->markVerified();

        $this->redirect(route('my-meds.track'));
    }
}
