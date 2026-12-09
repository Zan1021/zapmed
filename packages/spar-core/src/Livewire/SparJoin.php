<?php

namespace Zapmed\SparCore\Livewire;

use Livewire\Attributes\Locked;
use Zapmed\SparCore\Models\SparClaimRequest;
use Zapmed\SparCore\Models\SparPatient;
use Zapmed\SparCore\Models\SparPharmacy;
use Zapmed\SparCore\Services\SparOutreachStatus;
use Zapmed\SparCore\Services\SparPatientSession;
use Zapmed\SparCore\Services\SparPhone;

/**
 * The counter flyer. Every store has one printed QR that opens this page.
 *
 *   phone -> one-time code -> either
 *     a) the number belongs to exactly ONE member on our list:
 *        straight into their tracker (consent, details, dashboard)
 *     b) the number is not on our list (or belongs to several members):
 *        name + surname + consent, saved as a CLAIM REQUEST. The person sees
 *        no member data. Staff match the request to a member from the
 *        follow-up list.
 *
 * The page never lets anyone choose a member record.
 */
class SparJoin extends SparJoinBase
{
    #[Locked]
    public int $pharmacyId = 0;

    public string $pharmacyName = '';

    public string $firstName = '';
    public string $lastName = '';
    public string $email = '';
    public bool $consent = false;

    public function mount(SparPharmacy $pharmacy): void
    {
        abort_unless($pharmacy->is_active, 404);

        $this->pharmacyId = $pharmacy->id;
        $this->pharmacyName = (string) $pharmacy->name;
    }

    protected function mode(): string
    {
        return 'flyer';
    }

    protected function onVerified(string $local): void
    {
        $matches = app(SparPhone::class)->mainMembers($local);

        // Exactly one member holds this number: they are who they say they are.
        if ($matches->count() === 1) {
            /** @var SparPatient $patient */
            $patient = $matches->first();

            $session = app(SparPatientSession::class);
            $session->establish($patient);
            $session->markVerified();

            if (SparPatient::hasOutreachColumns()) {
                app(SparOutreachStatus::class)->record($patient, 'flyer_login', ['channel' => 'flyer']);
            }

            $this->redirect(route('my-meds.track'));

            return;
        }

        // Not on the list, or shared by several members: take a request for staff to match.
        $this->rememberVerified($local);
        $this->step = 'details';
    }

    public function submitDetails(): void
    {
        $this->error = '';

        $local = $this->verifiedPhone();
        if ($local === null) {
            $this->error = 'Please verify your number again.';
            $this->step = 'phone';
            return;
        }

        $this->validate([
            'firstName' => 'required|string|max:100',
            'lastName' => 'required|string|max:100',
            'email' => 'nullable|email|max:150',
        ]);

        if (! $this->consent) {
            $this->error = 'Please tick the box to give your consent.';
            return;
        }

        $hash = SparPatient::blindIndex($local, 'phone');

        $claim = SparClaimRequest::query()
            ->where('cellphone_hash', $hash)
            ->where('spar_pharmacy_id', $this->pharmacyId)
            ->pending()
            ->first() ?? new SparClaimRequest();

        $claim->fill([
            'spar_pharmacy_id' => $this->pharmacyId,
            'first_name' => trim($this->firstName),
            'last_name' => trim($this->lastName),
            'cellphone' => $local,
            'email' => trim($this->email) ?: null,
            'status' => SparClaimRequest::PENDING,
            'consent_given_at' => now(),
            'ip_address' => request()->ip(),
        ])->save();

        $this->forgetVerified();
        $this->reset(['firstName', 'lastName', 'email', 'consent']);
        $this->step = 'done';
    }
}
