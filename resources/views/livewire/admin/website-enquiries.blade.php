<div>
    <x-slot name="header">Website Enquiries</x-slot>

    @if(session('message'))
        <div class="mb-4 p-4 bg-green-50 border border-green-200 rounded-lg">
            <p class="text-sm text-green-700">{{ session('message') }}</p>
        </div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="p-5 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-semibold text-gray-900">People who left their email on the website</h3>
                <p class="text-xs text-gray-500 mt-1">Each one shows where it came from. They agreed to be emailed about their question.</p>
            </div>
            <div class="flex items-center gap-3">
                <div class="flex gap-1 bg-gray-100 rounded-lg p-1 text-xs">
                    @foreach(['new' => 'New ('.$counts['new'].')', 'contacted' => 'Contacted ('.$counts['contacted'].')', 'all' => 'All'] as $key => $label)
                        <button wire:click="$set('status', '{{ $key }}')" class="px-3 py-1.5 rounded-md font-medium {{ $status === $key ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-700' }}">{{ $label }}</button>
                    @endforeach
                </div>
                <button wire:click="exportCsv" class="px-3 py-1.5 text-xs font-medium bg-white border border-gray-200 text-gray-600 rounded-lg hover:bg-gray-50">Download CSV</button>
            </div>
        </div>

        <div class="divide-y divide-gray-50">
            @forelse($leads as $lead)
                <div class="p-5" wire:key="lead-{{ $lead->id }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-medium text-gray-900">
                                {{ $lead->name ?: $lead->email }}
                                @if($lead->name)<span class="text-gray-500 font-normal">&middot; {{ $lead->email }}</span>@endif
                                @if($lead->phone)<span class="text-gray-500 font-normal">&middot; {{ $lead->phone }}</span>@endif
                            </p>
                            <p class="mt-1">
                                <span class="inline-block text-xs font-medium bg-emerald-50 text-emerald-700 px-2 py-0.5 rounded-full">{{ $lead->source_label }}</span>
                                @if(isset($patients[$lead->email]))
                                    <span class="inline-block text-xs font-medium bg-blue-50 text-blue-700 px-2 py-0.5 rounded-full">Has since signed up</span>
                                @endif
                                @if($lead->answer_sent_at)
                                    <span class="inline-block text-xs font-medium bg-gray-100 text-gray-600 px-2 py-0.5 rounded-full">Answer emailed {{ $lead->answer_sent_at->diffForHumans() }}</span>
                                @endif
                            </p>
                            @if($lead->question)
                                <p class="text-sm text-gray-700 mt-2">&ldquo;{{ $lead->question }}&rdquo;</p>
                            @endif
                            <p class="text-xs text-gray-400 mt-2">{{ $lead->created_at->format('d M Y H:i') }} ({{ $lead->created_at->diffForHumans() }})</p>
                        </div>
                        <div class="flex gap-2">
                            @if($lead->unanswered_question_id)
                                <button wire:click="sendAnswer({{ $lead->id }})" wire:confirm="Email the saved answer to {{ $lead->email }}?" class="px-3 py-1.5 text-xs font-medium bg-emerald-600 text-white rounded-lg hover:bg-emerald-700">Send saved answer</button>
                            @endif
                            @if($lead->status === 'new')
                                <button wire:click="markContacted({{ $lead->id }})" class="px-3 py-1.5 text-xs font-medium bg-gray-100 text-gray-600 rounded-lg hover:bg-gray-200">Mark contacted</button>
                            @else
                                <button wire:click="markNew({{ $lead->id }})" class="px-3 py-1.5 text-xs font-medium bg-gray-100 text-gray-600 rounded-lg hover:bg-gray-200">Mark new</button>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="p-8 text-center text-sm text-gray-400">No enquiries here yet.</div>
            @endforelse
        </div>

        @if($leads->hasPages())
            <div class="p-4 border-t border-gray-100">{{ $leads->links() }}</div>
        @endif
    </div>
</div>
