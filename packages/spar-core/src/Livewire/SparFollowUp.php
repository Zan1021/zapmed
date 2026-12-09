<?php

namespace Zapmed\SparCore\Livewire;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Zapmed\SparCore\Concerns\LogsSparActivity;
use Zapmed\SparCore\Contracts\SparIdentityProvider;
use Zapmed\SparCore\Models\SparClaimRequest;
use Zapmed\SparCore\Models\SparOutreachEvent;
use Zapmed\SparCore\Models\SparPatient;
use Zapmed\SparCore\Models\SparPharmacy;
use Zapmed\SparCore\Services\SparCounterQr;
use Zapmed\SparCore\Services\SparOutreachService;
use Zapmed\SparCore\Services\SparOutreachStatus;
use Zapmed\SparCore\Services\SparPhone;
use Zapmed\SparCore\Services\SparQrCode;

/**
 * Onboarding follow-up list (spec: .kiro/specs/spar-onboarding-followup).
 *
 * One page for SPAR store staff (their own store) and for admins (all stores
 * they may see, with a store filter). Shows who still needs to be set up,
 * lets staff capture a number, show a counter QR, send an invite one by one,
 * and lets admins send to a ticked group in one go (capped, with a preview).
 *
 * Main members only: a dependant's link opens the main member's page.
 */
class SparFollowUp extends Component
{
    use WithPagination;
    use LogsSparActivity;

    public string $tab = 'not_contacted';
    public string $search = '';
    public ?int $storeId = null;
    public bool $onlyRunning = true;

    /** @var array<int, int> Ticked member ids on the current page set. */
    public array $selected = [];
    /** Tick means "everyone in this tab" (stored as a filter, not as ids). */
    public bool $selectAllInTab = false;

    // Capture modal
    public ?int $editingId = null;
    public string $firstName = '';
    public string $lastName = '';
    public string $cellphone = '';
    public string $email = '';

    // Note modal
    public ?int $noteId = null;
    public string $noteText = '';

    // Counter QR modal
    public ?int $qrPatientId = null;
    public string $qrName = '';
    public string $qrUrl = '';
    public string $qrSvg = '';

    // Bulk send
    public bool $bulkOpen = false;
    public string $channel = 'sms';
    public bool $fallbackToSms = false;
    /** @var array<string, mixed> */
    public array $bulkPreview = [];

    // Claim matching
    public ?int $matchingClaimId = null;
    public string $matchSearch = '';

    public string $flash = '';
    public string $flashKind = 'ok';

    /** Which route family this page was opened from (decides the flyer link). */
    #[Locked]
    public bool $adminRoute = false;

    public function mount(): void
    {
        $this->adminRoute = request()->routeIs('admin.*');

        // WhatsApp is the main channel (decision 9 Dec); text message is the backup.
        // Only once it really sends: in test mode ('log') nothing leaves the server.
        if ((app(SparOutreachService::class)->channels()['whatsapp'] ?? false) && config('spar.whatsapp.driver') === 'cloud_api') {
            $this->channel = 'whatsapp';
            $this->fallbackToSms = true;
        }
        $this->storeId = $this->isStoreScoped() ? $this->identity()->currentPharmacyId() : null;

        // Heal members that have no status yet, then open on the first tab with work in it.
        app(SparOutreachStatus::class)->backfill($this->baseQuery(false));

        $counts = $this->counts();
        foreach (['not_contacted', 'no_number', 'invited', 'opened', 'requests', 'done', 'declined'] as $tab) {
            if (($counts[$tab] ?? 0) > 0) {
                $this->tab = $tab;
                break;
            }
        }
    }

    // ---- scope ------------------------------------------------------------

    private function identity(): SparIdentityProvider
    {
        return app(SparIdentityProvider::class);
    }

    /** A store user (staff or store admin) works on their own store only. */
    public function isStoreScoped(): bool
    {
        return $this->identity()->currentPharmacyId() !== null;
    }

    /** Sending to a ticked group is for admins (group, super, ZapMed admin), not store staff. */
    public function canBulk(): bool
    {
        return ! $this->isStoreScoped();
    }

    /** @return \Illuminate\Support\Collection<int, SparPharmacy> */
    public function stores()
    {
        $identity = $this->identity();

        if ($identity->currentPharmacyId() !== null) {
            return SparPharmacy::whereKey($identity->currentPharmacyId())->get();
        }
        if ($identity->isSuperAdmin()) {
            return SparPharmacy::orderBy('name')->get();
        }
        if (($group = $identity->currentGroupId()) !== null) {
            return SparPharmacy::where('group_id', $group)->orderBy('name')->get();
        }

        return collect();
    }

    private function allowedStoreId(): ?int
    {
        if ($this->isStoreScoped()) {
            return $this->identity()->currentPharmacyId();
        }

        // Admins may narrow to one store, but only one they can see.
        return $this->storeId !== null && $this->stores()->contains('id', $this->storeId) ? $this->storeId : null;
    }

    private function baseQuery(bool $applyRunning = true): Builder
    {
        $query = SparPatient::query()
            ->visibleToCurrentActor()
            ->where('is_primary_member', true)
            ->where('is_active', true);

        if (($store = $this->allowedStoreId()) !== null) {
            $query->forPharmacy($store);
        }

        if ($applyRunning && $this->onlyRunning) {
            $query->whereHas('journeys', fn ($j) => $j->whereIn('status', ['active', 'renewal_due']));
        }

        return $query;
    }

    private function scopedPatient(int $id): SparPatient
    {
        return (clone $this->baseQuery(false))->whereKey($id)->firstOrFail();
    }

    // ---- counts / listing -------------------------------------------------

    /** @return array<string, int> */
    public function counts(): array
    {
        $byStatus = (clone $this->baseQuery())
            ->select('outreach_status', DB::raw('COUNT(*) as c'))
            ->groupBy('outreach_status')
            ->pluck('c', 'outreach_status');

        $counts = [];
        foreach (SparOutreachStatus::TABS as $tab => $statuses) {
            $counts[$tab] = (int) collect($statuses)->sum(fn ($s) => (int) ($byStatus[$s] ?? 0));
        }
        $counts['requests'] = $this->claimsQuery()->count();

        return $counts;
    }

    private function claimsQuery()
    {
        $query = SparClaimRequest::query()->pending();

        $ids = $this->stores()->pluck('id')->all();
        if (($store = $this->allowedStoreId()) !== null) {
            $ids = [$store];
        }

        return $query->whereIn('spar_pharmacy_id', $ids ?: [0]);
    }

    private function applySearch(Builder $query, string $term): Builder
    {
        $term = trim($term);
        $digits = preg_replace('/\D+/', '', $term);
        $like = '%' . mb_strtolower($term) . '%';

        return $query->where(function (Builder $q) use ($term, $digits, $like) {
            // Name: every word must match the first name or the surname, so
            // "Bongi Naztest" finds Bongi Naztest. Any case.
            $words = array_values(array_filter(preg_split('/\s+/', mb_strtolower($term)) ?: []));
            $q->where(function (Builder $names) use ($words) {
                foreach ($words as $word) {
                    $w = '%' . $word . '%';
                    $names->where(fn (Builder $n) => $n
                        ->whereRaw('LOWER(COALESCE(first_name, \'\')) LIKE ?', [$w])
                        ->orWhereRaw('LOWER(COALESCE(last_name, \'\')) LIKE ?', [$w]));
                }
            })
              // Medicine: contains the whole search text.
              ->orWhereHas('journeys', fn ($j) => $j->whereRaw('LOWER(CAST(medications AS TEXT)) LIKE ?', [$like]));

            // Profile code: exact, through the blind index.
            if ($hash = SparPatient::blindIndex($term, 'profile')) {
                $q->orWhere('profile_code_hash', $hash);
            }

            // Cell number: exact, any common shape, through the blind index.
            if (strlen((string) $digits) >= 9) {
                $nine = substr($digits, -9);
                $hashes = array_values(array_filter([
                    SparPatient::blindIndex('0' . $nine, 'phone'),
                    SparPatient::blindIndex('27' . $nine, 'phone'),
                ]));
                if ($hashes) {
                    $q->orWhereIn('cellphone_hash', $hashes);
                }
            }
        });
    }

    private function listQuery(): Builder
    {
        $query = $this->baseQuery()
            ->with([
                'journeys' => fn ($j) => $j->select('id', 'spar_patient_id', 'status', 'medications'),
                'pharmacy:id,name',
            ])
            ->withMax('dispenseRecords', 'completed_at');

        if (trim($this->search) !== '') {
            // A search looks in every tab.
            return $this->applySearch($query, $this->search);
        }

        return $query->whereIn('outreach_status', SparOutreachStatus::TABS[$this->tab] ?? []);
    }

    /** Medicine names, running scripts first (same rule as the capture screen). */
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

    // ---- state changes that reset paging/selection -------------------------

    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function updatedStoreId(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function updatedOnlyRunning(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function setTab(string $tab): void
    {
        $valid = array_merge(array_keys(SparOutreachStatus::TABS), ['requests']);
        $this->tab = in_array($tab, $valid, true) ? $tab : 'not_contacted';
        $this->search = '';
        $this->resetPage();
        $this->clearSelection();
    }

    private function clearSelection(): void
    {
        $this->selected = [];
        $this->selectAllInTab = false;
        $this->bulkOpen = false;
        $this->bulkPreview = [];
    }

    private function say(string $message, string $kind = 'ok'): void
    {
        $this->flash = $message;
        $this->flashKind = $kind;
    }

    // ---- capture ----------------------------------------------------------

    public function edit(int $id): void
    {
        $patient = $this->scopedPatient($id);

        $this->editingId = $patient->id;
        $this->firstName = (string) $patient->first_name;
        $this->lastName = (string) $patient->last_name;
        $this->cellphone = (string) $patient->cellphone;
        $this->email = (string) $patient->email;
        $this->resetValidation();
    }

    public function cancel(): void
    {
        $this->reset(['editingId', 'firstName', 'lastName', 'cellphone', 'email']);
        $this->resetValidation();
    }

    /**
     * Save what staff learned at the counter. No consent is recorded here: the
     * member gives their own consent on their phone (that is the binding one).
     */
    public function save(): void
    {
        $this->validate([
            'firstName' => 'required|string|max:100',
            'lastName' => 'required|string|max:100',
            'cellphone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:150',
        ]);

        $phone = null;
        if (trim($this->cellphone) !== '') {
            $phone = app(SparPhone::class)->normalise($this->cellphone);
            if ($phone === null) {
                $this->addError('cellphone', 'That does not look like a South African cell number.');
                return;
            }
        }

        $patient = $this->scopedPatient((int) $this->editingId);

        $patient->update([
            'first_name' => trim($this->firstName),
            'last_name' => trim($this->lastName),
            'cellphone' => $phone ?? ($patient->cellphone ?: null),
            'email' => trim($this->email) ?: null,
            'captured_by_id' => $patient->captured_by_id ?? auth()->id(),
            'captured_at' => $patient->captured_at ?? now(),
            'onboarding_pharmacy_id' => $patient->onboarding_pharmacy_id ?? $patient->spar_pharmacy_id,
        ]);

        $patient->refreshOnboardingStatus();
        app(SparOutreachStatus::class)->record($patient, 'details_captured', ['channel' => 'staff', 'actor_id' => auth()->id()]);
        $this->logSparActivity('patient_captured', 'Staff captured patient contact details', ['spar_patient_id' => $patient->id]);

        $this->say($phone
            ? "Saved. {$patient->display_name} can now be sent an invite."
            : "Saved. {$patient->display_name} still has no cell number.");
        $this->cancel();
    }

    // ---- single actions ---------------------------------------------------

    public function sendOne(int $id): void
    {
        $patient = $this->scopedPatient($id);
        $result = app(SparOutreachService::class)->sendInvite($patient, $this->channelFor(false), auth()->id(), $this->fallbackToSms);

        $this->logSparActivity('outreach_sent', 'Staff sent onboarding message', [
            'spar_patient_id' => $patient->id, 'ok' => $result['ok'], 'reason' => $result['reason'],
        ]);

        $this->say(
            $result['ok']
                ? "Message sent to {$patient->display_name}."
                : "Not sent to {$patient->display_name}: " . (SparOutreachService::REASONS[$result['reason']] ?? $result['reason']) . '.',
            $result['ok'] ? 'ok' : 'warn'
        );
    }

    private function channelFor(bool $bulk): string
    {
        $available = app(SparOutreachService::class)->channels();

        return $this->channel === 'whatsapp' && ($available['whatsapp'] ?? false) ? 'whatsapp' : 'sms';
    }

    public function toggleDoNotContact(int $id): void
    {
        $patient = $this->scopedPatient($id);
        $now = ! $patient->do_not_contact;

        $patient->forceFill(['do_not_contact' => $now])->saveQuietly();
        app(SparOutreachStatus::class)->record($patient, $now ? 'marked_dnc' : 'unmarked_dnc', ['channel' => 'staff', 'actor_id' => auth()->id()]);

        $this->say($now ? "{$patient->display_name} will not be messaged." : "{$patient->display_name} can be messaged again.");
    }

    public function openNote(int $id): void
    {
        $patient = $this->scopedPatient($id);
        $this->noteId = $patient->id;
        $this->noteText = (string) $patient->outreach_note;
    }

    public function saveNote(): void
    {
        $this->validate(['noteText' => 'nullable|string|max:500']);
        $patient = $this->scopedPatient((int) $this->noteId);

        $patient->forceFill(['outreach_note' => trim($this->noteText) ?: null])->saveQuietly();
        app(SparOutreachStatus::class)->record($patient, 'note', ['channel' => 'staff', 'actor_id' => auth()->id()]);

        $this->reset(['noteId', 'noteText']);
    }

    public function closeNote(): void
    {
        $this->reset(['noteId', 'noteText']);
    }

    // ---- counter QR -------------------------------------------------------

    public function showQr(int $id): void
    {
        $patient = $this->scopedPatient($id);
        $qr = app(SparQrCode::class);

        if (! $qr->available()) {
            $this->say('The QR code library is not installed on this server.', 'warn');
            return;
        }

        $url = app(SparCounterQr::class)->issue($patient);

        $this->qrPatientId = $patient->id;
        $this->qrName = $patient->display_name;
        $this->qrUrl = $url;
        $this->qrSvg = $qr->svg($url, 340);

        app(SparOutreachStatus::class)->record($patient, 'qr_shown', ['channel' => 'qr', 'actor_id' => auth()->id()]);
    }

    public function closeQr(): void
    {
        $this->reset(['qrPatientId', 'qrName', 'qrUrl', 'qrSvg']);
    }

    // ---- bulk (admins) ----------------------------------------------------

    /** Ids the bulk action would act on: the ticked rows, or everyone in this tab. */
    private function bulkIds(): array
    {
        if ($this->selectAllInTab) {
            return $this->listQuery()->pluck('spar_patients.id')->map(fn ($v) => (int) $v)->all();
        }

        // Only ids the actor can see, never what the browser claims.
        return $this->baseQuery(false)->whereIn('spar_patients.id', array_map('intval', $this->selected))->pluck('spar_patients.id')->map(fn ($v) => (int) $v)->all();
    }

    public function openBulk(): void
    {
        abort_unless($this->canBulk(), 403);

        $svc = app(SparOutreachService::class);
        $cap = (int) config('spar.onboarding.bulk_cap', 25);
        $eligible = [];
        $skipped = [];

        foreach (SparPatient::whereIn('id', $this->bulkIds())->with('pharmacy:id,name')->get() as $patient) {
            $reason = $svc->blockedReason($patient);
            if ($reason === null) {
                $eligible[] = $patient;
            } else {
                $skipped[$reason] = ($skipped[$reason] ?? 0) + 1;
            }
        }

        $channel = $this->channelFor(true);

        $this->bulkPreview = [
            'channel' => $channel,
            'eligible' => count($eligible),
            'will_send' => min(count($eligible), $cap),
            'cap' => $cap,
            'skipped' => $skipped,
            'names' => collect($eligible)->take(5)->map(fn (SparPatient $p) => $p->display_name)->all(),
            'template' => $eligible ? $svc->templateKey($eligible[0], (int) $eligible[0]->outreach_attempts) : null,
        ];
        $this->bulkOpen = true;
    }

    public function closeBulk(): void
    {
        $this->bulkOpen = false;
        $this->bulkPreview = [];
    }

    public function confirmBulk(): void
    {
        abort_unless($this->canBulk(), 403);

        $svc = app(SparOutreachService::class);
        $cap = (int) config('spar.onboarding.bulk_cap', 25);
        $channel = $this->channelFor(true);
        $sent = 0;
        $refused = [];

        // Work from the live list, not from the preview the browser holds.
        $patients = SparPatient::whereIn('id', $this->bulkIds())->get()
            ->filter(fn (SparPatient $p) => $svc->blockedReason($p) === null)
            ->take($cap);

        foreach ($patients as $patient) {
            $result = $svc->sendInvite($patient, $channel, auth()->id(), $this->fallbackToSms);
            if ($result['ok']) {
                $sent++;
            } else {
                $refused[$result['reason']] = ($refused[$result['reason']] ?? 0) + 1;
            }
        }

        $this->logSparActivity('outreach_bulk', 'Admin sent onboarding messages in bulk', [
            'sent' => $sent, 'refused' => $refused, 'channel' => $channel,
        ]);

        $message = "Sent {$sent} message" . ($sent === 1 ? '' : 's') . '.';
        if ($refused) {
            $message .= ' Not sent: ' . collect($refused)->map(fn ($n, $r) => $n . ' ' . mb_strtolower(SparOutreachService::REASONS[$r] ?? $r))->implode(', ') . '.';
        }
        $this->say($message, $sent > 0 ? 'ok' : 'warn');

        $this->clearSelection();
    }

    // ---- claim requests (from the counter flyer) ----------------------------

    public function startMatch(int $claimId): void
    {
        $claim = $this->claimsQuery()->whereKey($claimId)->firstOrFail();
        $this->matchingClaimId = $claim->id;
        $this->matchSearch = trim($claim->first_name . ' ' . $claim->last_name);
    }

    public function cancelMatch(): void
    {
        $this->reset(['matchingClaimId', 'matchSearch']);
    }

    /** Candidate members for the claim being matched. */
    public function matchCandidates()
    {
        if ($this->matchingClaimId === null || trim($this->matchSearch) === '') {
            return collect();
        }

        return $this->applySearch($this->baseQuery(false), $this->matchSearch)
            ->with('pharmacy:id,name')
            ->limit(8)
            ->get();
    }

    public function matchTo(int $patientId): void
    {
        $claim = $this->claimsQuery()->whereKey((int) $this->matchingClaimId)->firstOrFail();
        $patient = $this->scopedPatient($patientId);

        $updates = [];
        $note = 'matched';
        if (trim((string) $patient->cellphone) === '') {
            $updates['cellphone'] = $claim->cellphone;
        } elseif (SparPatient::blindIndex($patient->cellphone, 'phone') !== $claim->cellphone_hash) {
            $note = 'matched; member already had a different number, kept';
        }
        if (trim((string) $patient->email) === '' && trim((string) $claim->email) !== '') {
            $updates['email'] = $claim->email;
        }
        if ($updates) {
            $patient->update($updates);
        }
        $patient->refreshOnboardingStatus();

        $claim->update([
            'status' => SparClaimRequest::MATCHED,
            'matched_patient_id' => $patient->id,
            'handled_by_id' => auth()->id(),
        ]);

        app(SparOutreachStatus::class)->record($patient, 'claim_matched', [
            'channel' => 'flyer', 'actor_id' => auth()->id(), 'detail' => $note,
        ]);

        $this->say("Matched to {$patient->display_name}. They can now be sent an invite.");
        $this->cancelMatch();
    }

    public function rejectClaim(int $claimId): void
    {
        $claim = $this->claimsQuery()->whereKey($claimId)->firstOrFail();
        $claim->update(['status' => SparClaimRequest::REJECTED, 'handled_by_id' => auth()->id()]);
        $this->say('Request dismissed.');
    }

    // ---- CSV (no names, no numbers) ----------------------------------------

    public function exportCsv(): StreamedResponse
    {
        $rows = $this->listQuery()->orderBy('profile_code_hash')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Profile code', 'On member list', 'Status', 'Messages sent', 'Last contact', 'Medicine', 'Last collected']);
            foreach ($rows as $p) {
                $last = $p->dispense_records_max_completed_at;
                fputcsv($out, [
                    $this->csvSafe($p->profile_code),
                    trim((string) $p->first_name) !== '' ? 'Yes' : 'No',
                    $p->outreach_status,
                    (int) $p->outreach_attempts,
                    $p->outreach_last_at?->format('Y-m-d') ?? '',
                    $this->csvSafe(implode('; ', $this->medicineNames($p))),
                    $last ? substr((string) $last, 0, 10) : '',
                ]);
            }
            fclose($out);
        }, 'onboarding-follow-up-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv']);
    }

    private function csvSafe(?string $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
    }

    // ---- render -----------------------------------------------------------

    public function render()
    {
        $counts = $this->counts();
        $searching = trim($this->search) !== '';

        $patients = null;
        $claims = null;
        if ($this->tab === 'requests' && ! $searching) {
            $claims = $this->claimsQuery()->with('pharmacy:id,name')->latest()->paginate(20);
        } else {
            $patients = $this->listQuery()->orderByDesc('dispense_records_max_completed_at')->paginate(20);
        }

        $hashes = $patients
            ? collect($patients->items())->pluck('profile_code_hash')->filter()->unique()->values()
            : collect();
        $dependantCounts = $hashes->isEmpty() ? [] : SparPatient::query()
            ->where('is_primary_member', false)
            ->whereIn('profile_code_hash', $hashes)
            ->get(['id', 'profile_code_hash'])
            ->groupBy('profile_code_hash')
            ->map->count()
            ->all();

        $done = $counts['done'];
        $total = array_sum(array_diff_key($counts, ['requests' => 0]));

        // Latest invite per member on this page, with WhatsApp's delivery report if any.
        $deliveries = [];
        if ($patients && count($patients->items()) > 0) {
            $deliveries = SparOutreachEvent::query()
                ->whereIn('spar_patient_id', collect($patients->items())->pluck('id'))
                ->whereIn('event', ['invite_sent', 'reminder_sent'])
                ->orderByDesc('id')
                ->get(['spar_patient_id', 'channel', 'delivery_status'])
                ->unique('spar_patient_id')
                ->mapWithKeys(fn ($e) => [$e->spar_patient_id => ['channel' => $e->channel, 'status' => $e->delivery_status]])
                ->all();
        }

        $flyerStore = $this->allowedStoreId() ?? ($this->stores()->count() === 1 ? $this->stores()->first()->id : null);

        return view('spar::livewire.spar-follow-up', [
            'patients' => $patients,
            'claims' => $claims,
            'counts' => $counts,
            'searching' => $searching,
            'dependantCounts' => $dependantCounts,
            'deliveries' => $deliveries,
            'progress' => ['done' => $done, 'total' => $total],
            'channels' => app(SparOutreachService::class)->channels(),
            'maxMessages' => (int) config('spar.onboarding.max_messages', 3),
            'flyerStoreId' => $flyerStore,
            'stores' => $this->stores(),
            'matchCandidates' => $this->matchingClaimId ? $this->matchCandidates() : collect(),
            'service' => app(SparOutreachService::class),
            'smsOff' => config('spar_sms.enabled') === false,
            'whatsappTestMode' => (bool) config('spar.whatsapp.enabled') && config('spar.whatsapp.driver') !== 'cloud_api',
        ])->layout(config('spar.layouts.staff', 'layouts.app'));
    }
}
