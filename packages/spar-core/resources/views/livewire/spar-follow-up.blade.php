<div class="max-w-6xl mx-auto py-6">
    @php
        $tabs = [
            'no_number' => 'No cell number',
            'not_contacted' => 'Not contacted',
            'invited' => 'Invite sent',
            'opened' => 'In progress',
            'requests' => 'Flyer requests',
            'done' => 'Done',
            'declined' => 'Declined or stopped',
        ];
        $badge = [
            'no_number' => ['No number', 'bg-gray-100 text-gray-700'],
            'not_contacted' => ['Not contacted', 'bg-slate-100 text-slate-700'],
            'invited' => ['Invite sent', 'bg-blue-100 text-blue-800'],
            'opened' => ['Opened the link', 'bg-indigo-100 text-indigo-800'],
            'consented' => ['Consented, details missing', 'bg-teal-100 text-teal-800'],
            'completed' => ['Done', 'bg-green-100 text-green-800'],
            'declined' => ['Declined', 'bg-red-100 text-red-700'],
            'do_not_contact' => ['Do not contact', 'bg-red-100 text-red-700'],
            'failed' => ['Send failed', 'bg-amber-100 text-amber-800'],
        ];
        $pct = $progress['total'] > 0 ? round(100 * $progress['done'] / $progress['total']) : 0;
    @endphp

    <x-spar::page-header eyebrow="SPAR Pharmacy" title="Onboarding follow-up"
        subtitle="Who still needs to be set up, and what to do next. Members get a link, give consent and confirm their details.">
        <div class="flex flex-wrap gap-2">
            @if($flyerStoreId)
                <a href="{{ route($adminRoute ? 'admin.spar.flyer' : 'spar.flyer', ['pharmacy' => $flyerStoreId]) }}" target="_blank"
                   class="text-sm font-semibold rounded-lg border border-gray-200 bg-white px-3 py-2 text-gray-700 hover:bg-gray-50">
                    Print counter flyer
                </a>
            @endif
            <button wire:click="exportCsv" type="button"
                    class="text-sm font-semibold rounded-lg border border-gray-200 bg-white px-3 py-2 text-gray-700 hover:bg-gray-50">
                Download list (CSV)
            </button>
        </div>
    </x-spar::page-header>

    @if($flash)
        <div class="rounded-xl p-3 mb-4 border {{ $flashKind === 'warn' ? 'bg-amber-50 border-amber-200' : 'bg-green-50 border-green-200' }}">
            <p class="text-sm {{ $flashKind === 'warn' ? 'text-amber-800' : 'text-green-800' }}">{{ $flash }}</p>
        </div>
    @endif

    @if($smsOff)
        <div class="rounded-xl p-3 mb-4 border bg-amber-50 border-amber-200">
            <p class="text-sm text-amber-800">Text messages are switched off on this system. Sending is recorded, but nothing reaches the member.</p>
        </div>
    @endif

    @if($whatsappTestMode)
        <div class="rounded-xl p-3 mb-4 border bg-amber-50 border-amber-200">
            <p class="text-sm text-amber-800">WhatsApp is in test mode on this system. WhatsApp messages are recorded, but nothing reaches the member.</p>
        </div>
    @endif

    {{-- Progress --}}
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 mb-4">
        <div class="flex items-center justify-between text-sm mb-2">
            <span class="font-medium text-gray-800">{{ $progress['done'] }} of {{ $progress['total'] }} set up</span>
            <span class="text-gray-500">{{ $pct }}%</span>
        </div>
        <div class="h-2 bg-gray-100 rounded-full overflow-hidden"><div class="h-2 bg-green-600" style="width: {{ $pct }}%"></div></div>
    </div>

    {{-- Search + filters --}}
    <div class="flex flex-wrap items-center gap-3 mb-4">
        <input type="search" wire:model.live.debounce.400ms="search"
               placeholder="Search name, surname, profile code, cell number or medicine"
               class="flex-1 min-w-[16rem] border border-gray-300 rounded-lg px-3 py-2 text-sm" />
        @if($stores->count() > 1)
            <select wire:model.live="storeId" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">All stores</option>
                @foreach($stores as $store)
                    <option value="{{ $store->id }}">{{ $store->name }}</option>
                @endforeach
            </select>
        @endif
        <label class="flex items-center gap-2 text-sm text-gray-600 cursor-pointer">
            <input type="checkbox" wire:model.live="onlyRunning" class="rounded border-gray-300 text-green-600" />
            Only members with a running script
        </label>
    </div>

    {{-- Tabs --}}
    <div class="flex flex-wrap gap-2 mb-4">
        @foreach($tabs as $key => $label)
            <button wire:click="setTab('{{ $key }}')" type="button"
                    class="px-4 py-2 text-sm rounded-lg transition {{ $tab === $key && ! $searching ? 'bg-green-600 text-white' : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50' }}">
                {{ $label }} <span class="opacity-75">({{ $counts[$key] ?? 0 }})</span>
            </button>
        @endforeach
    </div>

    @if($searching)
        <p class="text-sm text-gray-500 mb-3">Showing search results from every tab.</p>
    @elseif($tab === 'no_number')
        <p class="text-sm text-gray-500 mb-3">We cannot message these members yet. Ask for their number at the counter and press Capture, or press Counter QR and let them type it in on their own phone. Members who collect most recently are first.</p>
    @elseif($tab === 'requests')
        <p class="text-sm text-gray-500 mb-3">People who scanned the counter flyer with a number we do not hold. Match each one to a member, or dismiss. They see no medication details until you do.</p>
    @endif

    {{-- Bulk bar (admins) --}}
    @if($this->canBulk() && $patients && ! $searching && in_array($tab, ['not_contacted', 'invited', 'opened'], true))
        <div class="flex flex-wrap items-center gap-3 bg-gray-50 border border-gray-200 rounded-xl p-3 mb-4">
            <span class="text-sm text-gray-600">
                @if($selectAllInTab) Everyone in this tab ({{ $counts[$tab] ?? 0 }}) @else {{ count($selected) }} ticked @endif
            </span>
            <label class="flex items-center gap-2 text-sm text-gray-600 cursor-pointer">
                <input type="checkbox" wire:model.live="selectAllInTab" class="rounded border-gray-300 text-green-600" />
                Select everyone in this tab
            </label>
            <select wire:model="channel" class="border border-gray-300 rounded-lg px-2 py-1.5 text-sm">
                <option value="sms">Text message</option>
                @if($channels['whatsapp'])<option value="whatsapp">WhatsApp</option>@endif
            </select>
            @if($channels['whatsapp'])
                <label class="flex items-center gap-2 text-sm text-gray-600 cursor-pointer">
                    <input type="checkbox" wire:model="fallbackToSms" class="rounded border-gray-300 text-green-600" />
                    Use text message if WhatsApp fails
                </label>
            @endif
            <button wire:click="openBulk" type="button"
                    @disabled(! $selectAllInTab && count($selected) === 0)
                    class="ml-auto bg-green-600 hover:bg-green-700 disabled:opacity-40 text-white text-sm font-semibold rounded-lg px-4 py-2">
                Preview and send
            </button>
        </div>
    @endif

    {{-- ===== Flyer requests ===== --}}
    @if($claims)
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-left">
                    <tr>
                        <th class="px-4 py-3">Name</th>
                        <th class="px-4 py-3">Store</th>
                        <th class="px-4 py-3">Received</th>
                        <th class="px-4 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($claims as $claim)
                        <tr wire:key="claim-{{ $claim->id }}">
                            <td class="px-4 py-3 font-medium text-gray-900">{{ $claim->first_name }} {{ $claim->last_name }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ $claim->pharmacy?->name }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ $claim->created_at->diffForHumans() }}</td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <button type="button" wire:click="startMatch({{ $claim->id }})" class="inline-flex items-center rounded-lg bg-green-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-green-700">Match to a member</button>
                                <button type="button" wire:click="rejectClaim({{ $claim->id }})" wire:confirm="Dismiss this request?" class="ml-2 inline-flex items-center rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-600 hover:bg-gray-50">Dismiss</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-8 text-center text-gray-400">No requests waiting.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="p-4">{{ $claims->links() }}</div>
        </div>

    {{-- ===== Members ===== --}}
    @else
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-left">
                    <tr>
                        @if($this->canBulk() && ! $searching)
                            <th class="px-3 py-3 w-8"></th>
                        @endif
                        <th class="px-4 py-3">Member</th>
                        <th class="px-4 py-3">Medicine</th>
                        <th class="px-4 py-3">Last collected</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Messages</th>
                        <th class="px-4 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($patients as $patient)
                        @php
                            $meds = $this->medicineNames($patient);
                            $last = $patient->dispense_records_max_completed_at;
                            $hasName = trim((string) $patient->first_name) !== '';
                            $depN = $dependantCounts[$patient->profile_code_hash] ?? 0;
                            $status = $patient->outreach_status ?? 'not_contacted';
                            [$statusLabel, $statusClass] = $badge[$status] ?? [$status, 'bg-gray-100 text-gray-700'];
                            $blocked = $service->blockedReason($patient);
                        @endphp
                        <tr wire:key="fu-{{ $patient->id }}">
                            @if($this->canBulk() && ! $searching)
                                <td class="px-3 py-3">
                                    <input type="checkbox" value="{{ $patient->id }}" wire:model.live="selected" class="rounded border-gray-300 text-green-600" @disabled($selectAllInTab) />
                                </td>
                            @endif
                            <td class="px-4 py-3">
                                <div class="font-medium text-gray-900">
                                    @if($hasName) {{ $patient->display_name }} @else <span class="text-xs font-medium px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">Not on member list</span> @endif
                                </div>
                                <div class="text-xs text-gray-400">
                                    {{ $patient->profile_code }}
                                    @if($depN > 0) +{{ $depN }} {{ $depN === 1 ? 'dependant' : 'dependants' }} @endif
                                    @if($patient->pharmacy && $stores->count() > 1) · {{ $patient->pharmacy->name }} @endif
                                </div>
                                @if($patient->outreach_note)
                                    <div class="text-xs text-gray-500 mt-1">Note: {{ $patient->outreach_note }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-gray-600">
                                @if(count($meds))
                                    {{ implode(', ', array_slice($meds, 0, 2)) }}
                                    @if(count($meds) > 2) <span class="text-xs text-gray-400">+{{ count($meds) - 2 }} more</span> @endif
                                @else
                                    <span class="text-xs font-medium px-2 py-0.5 rounded-full bg-red-100 text-red-700">No medicine listed</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-gray-600 whitespace-nowrap">{{ $last ? \Illuminate\Support\Carbon::parse($last)->format('j M Y') : '—' }}</td>
                            <td class="px-4 py-3">
                                <span class="text-xs font-medium px-2 py-0.5 rounded-full whitespace-nowrap {{ $statusClass }}">{{ $statusLabel }}</span>
                                @if($patient->outreach_last_at)
                                    <div class="text-xs text-gray-400 mt-1">{{ $patient->outreach_last_at->format('j M') }}</div>
                                @endif
                                @php $d = $deliveries[$patient->id] ?? null; @endphp
                                @if($d && $d['channel'] === 'whatsapp')
                                    @php
                                        [$dLabel, $dClass] = match ($d['status']) {
                                            'read' => ['WhatsApp: read', 'text-green-700'],
                                            'delivered' => ['WhatsApp: delivered', 'text-green-700'],
                                            'failed' => ['WhatsApp: not delivered', 'text-red-600'],
                                            default => ['WhatsApp: sent, waiting for delivery', 'text-gray-500'],
                                        };
                                    @endphp
                                    <div class="text-xs mt-1 whitespace-nowrap {{ $dClass }}">{{ $dLabel }}</div>
                                @elseif($d && $d['channel'] === 'sms')
                                    <div class="text-xs mt-1 text-gray-500 whitespace-nowrap">By text message</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-gray-600">{{ (int) $patient->outreach_attempts }} of {{ $maxMessages }}</td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap justify-end gap-2">
                                    <button type="button" wire:click="edit({{ $patient->id }})"
                                            class="inline-flex items-center rounded-lg border border-green-600 bg-white px-3 py-1.5 text-xs font-semibold text-green-700 hover:bg-green-50">Capture</button>
                                    @if($blocked === null)
                                        <button type="button" wire:click="sendOne({{ $patient->id }})" wire:loading.attr="disabled"
                                                class="inline-flex items-center rounded-lg bg-green-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-green-700 disabled:opacity-50">
                                            {{ (int) $patient->outreach_attempts > 0 ? 'Send reminder' : 'Send invite' }}
                                        </button>
                                    @elseif(! in_array($blocked, ['already_done', 'dependant'], true))
                                        <span class="inline-flex items-center rounded-lg bg-gray-100 px-3 py-1.5 text-xs font-medium text-gray-500" title="{{ $service::REASONS[$blocked] ?? '' }}">{{ $service::REASONS[$blocked] ?? '' }}</span>
                                    @endif
                                    @if(! in_array($status, ['completed', 'declined', 'do_not_contact'], true))
                                        <button type="button" wire:click="showQr({{ $patient->id }})"
                                                class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50">Counter QR</button>
                                    @endif
                                    <button type="button" wire:click="openNote({{ $patient->id }})"
                                            class="inline-flex items-center rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-medium text-gray-600 hover:bg-gray-50">Note</button>
                                    <button type="button" wire:click="toggleDoNotContact({{ $patient->id }})"
                                            class="inline-flex items-center rounded-lg border border-red-200 bg-white px-3 py-1.5 text-xs font-medium text-red-600 hover:bg-red-50">{{ $patient->do_not_contact ? 'Allow messages' : 'Do not contact' }}</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-gray-400">
                                {{ $searching ? 'Nobody matches that search.' : 'Nobody here right now.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            </div>
            <div class="p-4">{{ $patients->links() }}</div>
        </div>
    @endif

    {{-- ===== Capture modal ===== --}}
    @if($editingId)
        <div class="fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6">
                <h2 class="text-lg font-bold text-gray-900 mb-4">Capture contact details</h2>
                <div class="space-y-3">
                    <div>
                        <label class="block text-sm text-gray-600 mb-1">First name</label>
                        <input type="text" wire:model="firstName" class="w-full border border-gray-300 rounded-lg px-3 py-2" />
                        @error('firstName') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-sm text-gray-600 mb-1">Surname</label>
                        <input type="text" wire:model="lastName" class="w-full border border-gray-300 rounded-lg px-3 py-2" />
                        @error('lastName') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-sm text-gray-600 mb-1">Cell number</label>
                        <input type="text" wire:model="cellphone" class="w-full border border-gray-300 rounded-lg px-3 py-2" placeholder="082 123 4567" />
                        @error('cellphone') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-sm text-gray-600 mb-1">Email (optional)</label>
                        <input type="email" wire:model="email" class="w-full border border-gray-300 rounded-lg px-3 py-2" />
                        @error('email') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <p class="text-xs text-gray-500">The member gives their own consent when they open their link. Nothing is sent until you press Send invite.</p>
                </div>
                <div class="flex items-center justify-end gap-3 mt-6">
                    <button wire:click="cancel" class="text-gray-500 text-sm">Cancel</button>
                    <button wire:click="save" class="bg-green-600 hover:bg-green-700 text-white font-semibold rounded-lg px-4 py-2">Save</button>
                </div>
            </div>
        </div>
    @endif

    {{-- ===== Note modal ===== --}}
    @if($noteId)
        <div class="fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6">
                <h2 class="text-lg font-bold text-gray-900 mb-3">Note</h2>
                <textarea wire:model="noteText" rows="3" maxlength="500" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"
                          placeholder="For example: asked on 3 Dec, will bring number next week"></textarea>
                <p class="text-xs text-gray-500 mt-1">Do not write health details here.</p>
                <div class="flex items-center justify-end gap-3 mt-4">
                    <button wire:click="closeNote" class="text-gray-500 text-sm">Cancel</button>
                    <button wire:click="saveNote" class="bg-green-600 hover:bg-green-700 text-white font-semibold rounded-lg px-4 py-2">Save note</button>
                </div>
            </div>
        </div>
    @endif

    {{-- ===== Counter QR modal ===== --}}
    @if($qrPatientId)
        <div class="fixed inset-0 bg-black/60 flex items-center justify-center p-4 z-50">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-sm p-6 text-center">
                <h2 class="text-lg font-bold text-gray-900">{{ $qrName }}</h2>
                <p class="text-sm text-gray-500 mb-4">Only show this to the member in front of you. Ask them to scan it with their phone camera and type in their own cell number.</p>
                <div class="inline-block border border-gray-200 rounded-xl p-2 bg-white">{!! $qrSvg !!}</div>
                <p class="text-xs text-gray-400 mt-3">Works once and expires in {{ (int) config('spar.onboarding.counter_qr_ttl_minutes', 15) }} minutes.</p>
                <button wire:click="closeQr" class="mt-4 w-full bg-green-600 hover:bg-green-700 text-white font-semibold rounded-lg px-4 py-2">Done</button>
            </div>
        </div>
    @endif

    {{-- ===== Bulk preview modal ===== --}}
    @if($bulkOpen)
        <div class="fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6">
                <h2 class="text-lg font-bold text-gray-900 mb-3">Check before sending</h2>
                @if(($bulkPreview['eligible'] ?? 0) === 0)
                    <p class="text-sm text-gray-600">Nobody in your selection can be messaged right now.</p>
                @else
                    <p class="text-sm text-gray-700">
                        <strong>{{ $bulkPreview['will_send'] }}</strong> {{ $bulkPreview['will_send'] === 1 ? 'member' : 'members' }}
                        will get a {{ $bulkPreview['channel'] === 'whatsapp' ? 'WhatsApp message' : 'text message' }}.
                    </p>
                    @if($bulkPreview['eligible'] > $bulkPreview['cap'])
                        <p class="text-xs text-amber-700 mt-1">{{ $bulkPreview['eligible'] }} could be messaged. One run sends at most {{ $bulkPreview['cap'] }}. Run it again for the rest.</p>
                    @endif
                    <p class="text-xs text-gray-500 mt-3">First names on the list: {{ implode(', ', $bulkPreview['names']) }}@if($bulkPreview['eligible'] > count($bulkPreview['names'])) and others @endif</p>
                @endif
                @if(! empty($bulkPreview['skipped']))
                    <div class="mt-3 text-xs text-gray-500">
                        Left out:
                        @foreach($bulkPreview['skipped'] as $reason => $n)
                            {{ $n }} {{ mb_strtolower($service::REASONS[$reason] ?? $reason) }}@if(! $loop->last), @endif
                        @endforeach
                    </div>
                @endif
                <div class="flex items-center justify-end gap-3 mt-6">
                    <button wire:click="closeBulk" class="text-gray-500 text-sm">Cancel</button>
                    @if(($bulkPreview['eligible'] ?? 0) > 0)
                        <button wire:click="confirmBulk" wire:loading.attr="disabled" class="bg-green-600 hover:bg-green-700 text-white font-semibold rounded-lg px-4 py-2">
                            <span wire:loading.remove wire:target="confirmBulk">Send now</span>
                            <span wire:loading wire:target="confirmBulk">Sending...</span>
                        </button>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- ===== Match a flyer request ===== --}}
    @if($matchingClaimId)
        <div class="fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg p-6">
                <h2 class="text-lg font-bold text-gray-900 mb-1">Match to a member</h2>
                <p class="text-sm text-gray-500 mb-3">Check their ID at the counter first, then choose the member. Their number is saved on that member.</p>
                <input type="search" wire:model.live.debounce.300ms="matchSearch" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mb-3" placeholder="Search name, profile code or cell number" />
                <div class="space-y-2 max-h-72 overflow-y-auto">
                    @forelse($matchCandidates as $candidate)
                        <div class="flex items-center justify-between border border-gray-100 rounded-lg px-3 py-2">
                            <div>
                                <div class="text-sm font-medium text-gray-900">{{ $candidate->display_name }}</div>
                                <div class="text-xs text-gray-400">{{ $candidate->profile_code }} · {{ $candidate->pharmacy?->name }}</div>
                            </div>
                            <button wire:click="matchTo({{ $candidate->id }})" wire:confirm="Match this request to {{ $candidate->display_name }}?" class="text-green-700 font-medium text-sm">Match</button>
                        </div>
                    @empty
                        <p class="text-sm text-gray-400 py-4 text-center">No members found. Try another spelling or the profile code.</p>
                    @endforelse
                </div>
                <div class="flex justify-end mt-4"><button wire:click="cancelMatch" class="text-gray-500 text-sm">Close</button></div>
            </div>
        </div>
    @endif
</div>
