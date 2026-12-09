<div class="max-w-5xl mx-auto py-6">
    <x-spar::page-header eyebrow="SPAR Pharmacy" title="Needs contact details"
        subtitle="Patients we cannot message yet. Add a cellphone number so they can be sent their medication tracker link.">
        <button wire:click="exportCsv" type="button"
                class="text-sm font-semibold rounded-lg border border-gray-200 bg-white px-3 py-2 text-gray-700 hover:bg-gray-50">
            Download list (CSV)
        </button>
    </x-spar::page-header>

    @if($flash)
        <div class="bg-green-50 border border-green-200 rounded-xl p-3 mb-4">
            <p class="text-sm text-green-800">{{ $flash }}</p>
        </div>
    @endif

    @php
        $tabs = [
            'all' => 'Everyone',
            'named' => 'Have a name, need a number',
            'unlisted' => 'Not on the member list',
        ];
    @endphp
    <div class="flex flex-wrap gap-2 mb-4">
        @foreach($tabs as $key => $label)
            <button wire:click="setTab('{{ $key }}')" type="button"
                    class="px-4 py-2 text-sm rounded-lg transition {{ $tab === $key ? 'bg-green-600 text-white' : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50' }}">
                {{ $label }} <span class="opacity-75">({{ $counts[$key] }})</span>
            </button>
        @endforeach
    </div>

    @if($tab === 'unlisted')
        <p class="text-sm text-gray-500 mb-3">These patients appear on the sales sheet but not on the member list, so we have no name or number. Capture both at the counter.</p>
    @endif

    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-left">
                <tr>
                    <th class="px-4 py-3">Profile Code</th>
                    <th class="px-4 py-3">Name</th>
                    <th class="px-4 py-3">Medicine</th>
                    <th class="px-4 py-3">Last collected</th>
                    <th class="px-4 py-3 text-right">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($patients as $patient)
                    @php
                        $meds = $this->medicineNames($patient);
                        $last = $patient->dispense_records_max_completed_at;
                        $hasName = trim((string) $patient->first_name) !== '';
                    @endphp
                    <tr wire:key="capture-{{ $patient->id }}">
                        <td class="px-4 py-3 font-medium text-gray-900">{{ $patient->profile_code }}
                            @php $depN = $dependantCounts[$patient->profile_code_hash] ?? 0; @endphp
                            @if($depN > 0)
                                <span class="text-xs text-gray-400">+{{ $depN }} {{ $depN === 1 ? 'dependant' : 'dependants' }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-700">
                            @if($hasName)
                                {{ $patient->display_name }}
                            @else
                                <span class="text-xs font-medium px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">Not on member list</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-600">
                            @if(count($meds))
                                {{ implode(', ', array_slice($meds, 0, 2)) }}
                                @if(count($meds) > 2)
                                    <span class="text-xs text-gray-400">+{{ count($meds) - 2 }} more</span>
                                @endif
                            @else
                                <span class="text-xs font-medium px-2 py-0.5 rounded-full bg-red-100 text-red-700">No medicine listed</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-600 whitespace-nowrap">
                            {{ $last ? \Illuminate\Support\Carbon::parse($last)->format('j M Y') : '—' }}
                        </td>
                        <td class="px-4 py-3 text-right">
                            <button wire:click="edit({{ $patient->id }})"
                                    class="text-green-700 font-medium hover:text-green-800">Capture</button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-8 text-center text-gray-400">
                            Nobody here needs contact details right now.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        </div>
        <div class="p-4">{{ $patients->links() }}</div>
    </div>

    {{-- Capture modal --}}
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
                        <label class="block text-sm text-gray-600 mb-1">Cellphone</label>
                        <input type="text" wire:model="cellphone" class="w-full border border-gray-300 rounded-lg px-3 py-2" placeholder="0821234567" />
                        @error('cellphone') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-sm text-gray-600 mb-1">Email</label>
                        <input type="email" wire:model="email" class="w-full border border-gray-300 rounded-lg px-3 py-2" placeholder="name@example.co.za" />
                        @error('email') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <p class="text-xs text-gray-400">At least one of cellphone or email is required.</p>

                    <label class="flex items-start gap-2 pt-2 cursor-pointer">
                        <input type="checkbox" wire:model="consentConfirmed" class="mt-1 rounded border-gray-300 text-green-600" />
                        <span class="text-sm text-gray-700">
                            The patient has agreed in-store to receive medication reminders and to
                            {{ config('spar.branding.name', 'SPAR Pharmacy') }} processing their information.
                            (They will confirm again on their phone.)
                        </span>
                    </label>
                </div>

                <div class="flex items-center justify-end gap-3 mt-6">
                    <button wire:click="cancel" class="text-gray-500 text-sm">Cancel</button>
                    <button wire:click="save"
                            class="bg-green-600 hover:bg-green-700 text-white font-semibold rounded-lg px-4 py-2">
                        Save &amp; send link
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
