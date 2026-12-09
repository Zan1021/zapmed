<?php

namespace Zapmed\SparCore\Livewire;

use Zapmed\SparCore\Concerns\LogsSparActivity;
use Zapmed\SparCore\Contracts\SparIdentityProvider;
use Zapmed\SparCore\Models\SparPatient;
use Zapmed\SparCore\Services\MessagingDispatcher;
use Illuminate\Support\Facades\URL;
use Livewire\Component;
use Livewire\WithPagination;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pharmacist capture interface — Mode B onboarding (spec FR-6.3).
 *
 * Store-scoped. Lists patients imported without contact details
 * (onboarding_status = awaiting_contact) and lets the pharmacist capture
 * name/surname + cellphone/email and a consent basis, activate the patient,
 * and send the tracker link. Attaches to already-imported medication history
 * via Profile Code (the SparPatient row already exists).
 */
class PharmacistCapture extends Component
{
    use WithPagination;
    use LogsSparActivity;

    public ?int $editingId = null;

    public string $firstName = '';
    public string $lastName = '';
    public string $cellphone = '';
    public string $email = '';
    public bool $consentConfirmed = false;
    public string $consentChannel = 'in_store';

    public string $search = '';
    public string $flash = '';

    /** 'all' | 'named' (we have a name, need a number) | 'unlisted' (not on SPAR's member list). */
    public string $tab = 'all';

    protected function rules(): array
    {
        return [
            'firstName' => 'required|string|max:100',
            'lastName' => 'required|string|max:100',
            'cellphone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:150',
        ];
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['all', 'named', 'unlisted'], true) ? $tab : 'all';
        $this->resetPage();
    }

    /**
     * Patients still needing contact details at this store. Medicine and last
     * collection are loaded so staff can see who matters most.
     */
    private function awaitingQuery(string $tab): Builder
    {
        $query = SparPatient::forPharmacy($this->pharmacyId())
            ->where('is_primary_member', true)   // dependants are covered by the main member's link
            ->where('onboarding_status', 'awaiting_contact')
            ->with(['journeys' => fn ($j) => $j->select('id', 'spar_patient_id', 'status', 'medications')])
            ->withMax('dispenseRecords', 'completed_at');

        // "Unlisted" = never on SPAR's member list, so there is no name at all.
        $unnamed = fn (Builder $q) => $q->whereNull('first_name')->orWhere('first_name', '');

        if ($tab === 'unlisted') {
            $query->where($unnamed);
        } elseif ($tab === 'named') {
            $query->whereNot($unnamed);
        }

        return $query;
    }

    /**
     * Medicine names for a patient, running scripts first. Returns every
     * distinct name; the view trims for display.
     *
     * @return array<int, string>
     */
    public function medicineNames(SparPatient $patient): array
    {
        $journeys = $patient->journeys;
        $live = $journeys->whereIn('status', ['active', 'renewal_due']);
        $pool = $live->isNotEmpty() ? $live : $journeys;

        return $pool
            ->flatMap(fn ($j) => collect($j->medications ?? [])->pluck('name'))
            ->map(fn ($n) => trim((string) $n))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Download the current tab as a CSV so SPAR Wapadrand can work through it.
     * Deliberately holds no names or contact details: profile code, medicine
     * and last collection only.
     */
    public function exportCsv(): StreamedResponse
    {
        $patients = $this->awaitingQuery($this->tab)->orderBy('profile_code_hash')->get();

        return response()->streamDownload(function () use ($patients) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Profile code', 'Dependant code', 'On member list', 'Medicine', 'Last collected']);
            foreach ($patients as $p) {
                $last = $p->dispense_records_max_completed_at;
                fputcsv($out, [
                    $this->csvSafe($p->profile_code),
                    $this->csvSafe($p->dependent_code),
                    trim((string) $p->first_name) !== '' ? 'Yes' : 'No',
                    $this->csvSafe(implode('; ', $this->medicineNames($p))),
                    $last ? substr((string) $last, 0, 10) : '',
                ]);
            }
            fclose($out);
        }, 'patients-needing-contact-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv']);
    }

    /** Stop spreadsheet formulas in imported text (=, +, -, @) from running when opened. */
    private function csvSafe(?string $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
    }

    private function pharmacyId(): int
    {
        // Store scope enforced by EnsureSparPharmacyScope; admins pass through.
        // Prefer an explicit scoped id set by middleware, else the host identity
        // provider's current pharmacy scope.
        return (int) (request('_spar_pharmacy_id')
            ?? app(SparIdentityProvider::class)->currentPharmacyId());
    }

    public function edit(int $patientId): void
    {
        $patient = $this->scopedPatient($patientId);

        $this->editingId = $patient->id;
        $this->firstName = $patient->first_name ?? '';
        $this->lastName = $patient->last_name ?? '';
        $this->cellphone = $patient->cellphone ?? '';
        $this->email = $patient->email ?? '';
        $this->consentConfirmed = false;
        $this->consentChannel = 'in_store';
    }

    public function cancel(): void
    {
        $this->reset(['editingId', 'firstName', 'lastName', 'cellphone', 'email', 'consentConfirmed']);
        $this->resetValidation();
    }

    /**
     * Save captured identity. Requires name + at least one contact channel
     * (spec FR-6.4). Optionally records consent + sends the link if confirmed.
     */
    public function save(): void
    {
        $this->validate();

        if (empty(trim($this->cellphone)) && empty(trim($this->email))) {
            $this->addError('cellphone', 'Enter a cellphone or an email — at least one is required to send the tracker link.');
            return;
        }

        $patient = $this->scopedPatient($this->editingId);

        $patient->update([
            'first_name' => trim($this->firstName),
            'last_name' => trim($this->lastName),
            'cellphone' => trim($this->cellphone) ?: null,
            'email' => trim($this->email) ?: null,
            // Provenance: who onboarded this patient + when + where (set once).
            'captured_by_id' => $patient->captured_by_id ?? auth()->id(),
            'captured_at' => $patient->captured_at ?? now(),
            'onboarding_pharmacy_id' => $patient->onboarding_pharmacy_id ?? $patient->spar_pharmacy_id ?? $this->pharmacyId(),
        ]);

        // Record consent if the pharmacist confirmed the patient agreed in-store.
        // This is the preliminary basis; the binding grant is the patient's own
        // tap on the consent screen when they open the link (double opt-in).
        if ($this->consentConfirmed) {
            $patient->optIn($this->consentChannel, [
                'source' => 'pharmacist:' . auth()->id(),
                'ip_address' => request()->ip(),
                'user_agent' => (string) request()->userAgent(),
            ]);
        }

        $patient->refreshOnboardingStatus();

        $this->logSparActivity('patient_captured', 'Pharmacist captured patient contact', [
            'spar_patient_id' => $patient->id,
            'consent_confirmed' => $this->consentConfirmed,
        ]);

        // Send the tracker link if the patient is now contactable + consented.
        if ($patient->isOnboarded()) {
            $this->flash = $this->sendTrackerLink($patient)
                ? "Saved and tracker link sent to {$patient->display_name}."
                : "Saved. The link was NOT sent to {$patient->display_name} (SMS did not go out). Open their patient page to resend.";
        } else {
            $this->flash = "Saved. {$patient->display_name} is contactable; link will send once consent is granted.";
        }

        $this->cancel();
    }

    /** @return bool Whether the invite was handed off by a push channel. */
    private function sendTrackerLink(SparPatient $patient): bool
    {
        $ttl = (int) config('spar.link.ttl_minutes', 60 * 24 * 7);
        $link = URL::temporarySignedRoute('spar.track', now()->addMinutes($ttl), ['patient' => $patient->id]);

        return app(MessagingDispatcher::class)->send($patient, [
            'subject' => config('spar.branding.name', 'SPAR Pharmacy') . ' — your medication tracker',
            'body' => "Hi {$patient->first_name}, tap the link to view and manage your chronic medication with "
                . config('spar.branding.name', 'SPAR Pharmacy') . '.',
            'link' => $link,
            // Onboarding invites go by SMS only (WhatsApp/email come later).
            'channels' => ['sms'],
        ]);
    }

    private function scopedPatient(int $id): SparPatient
    {
        // Main members only: a dependant's link would open the main member's
        // page, so dependants are never captured or sent a link directly.
        return SparPatient::where('id', $id)
            ->where('spar_pharmacy_id', $this->pharmacyId())
            ->where('is_primary_member', true)
            ->firstOrFail();
    }

    public function render()
    {
        $patients = $this->awaitingQuery($this->tab)
            ->orderByDesc('created_at')
            ->paginate(20);

        $counts = [
            'all' => $this->awaitingQuery('all')->count(),
            'named' => $this->awaitingQuery('named')->count(),
            'unlisted' => $this->awaitingQuery('unlisted')->count(),
        ];

        // How many dependants sit under each main member on this page.
        $hashes = collect($patients->items())->pluck('profile_code_hash')->filter()->unique()->values();
        $dependantCounts = $hashes->isEmpty() ? [] : SparPatient::forPharmacy($this->pharmacyId())
            ->where('is_primary_member', false)
            ->whereIn('profile_code_hash', $hashes)
            ->get(['id', 'profile_code_hash'])
            ->groupBy('profile_code_hash')
            ->map->count()
            ->all();

        return view('spar::livewire.pharmacist-capture', [
            'patients' => $patients,
            'counts' => $counts,
            'dependantCounts' => $dependantCounts,
        ])
            ->layout(config('spar.layouts.staff', 'layouts.app'));
    }
}
