<div>
    <x-slot name="header">AI Assistant Management</x-slot>

    @if(session('message'))
        <div class="mb-4 p-4 bg-green-50 border border-green-200 rounded-lg">
            <p class="text-sm text-green-700">{{ session('message') }}</p>
        </div>
    @endif

    <!-- Stats Row -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4 mb-6">
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500">Total Queries</p>
            <p class="text-xl font-bold text-gray-900">{{ number_format($this->stats['total_queries']) }}</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500">Today</p>
            <p class="text-xl font-bold text-gray-900">{{ $this->stats['today'] }}</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500">This Week</p>
            <p class="text-xl font-bold text-gray-900">{{ $this->stats['this_week'] }}</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500">Match Rate</p>
            <p class="text-xl font-bold text-green-600">{{ $this->stats['matched_rate'] }}%</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500">Unmatched</p>
            <p class="text-xl font-bold text-amber-600">{{ $this->stats['unmatched_count'] }}</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500">Knowledge Base</p>
            <p class="text-xl font-bold text-gray-900">{{ $this->stats['knowledge_entries'] }}</p>
        </div>
    </div>

    <!-- Tabs -->
    <div class="flex flex-wrap gap-1 bg-gray-100 rounded-lg p-1 w-fit mb-6">
        <button wire:click="$set('tab', 'unanswered')" class="px-4 py-2 rounded-md text-sm font-medium transition-colors {{ $tab === 'unanswered' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-700' }}">
            Unanswered
            @if($this->unansweredCounts['open'] > 0)
                <span class="ml-1 text-xs font-semibold bg-amber-100 text-amber-700 px-1.5 py-0.5 rounded-full">{{ $this->unansweredCounts['open'] }}</span>
            @endif
        </button>        <button wire:click="$set('tab', 'stats')" class="px-4 py-2 rounded-md text-sm font-medium transition-colors {{ $tab === 'stats' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-700' }}">Insights</button>
        <button wire:click="$set('tab', 'conversations')" class="px-4 py-2 rounded-md text-sm font-medium transition-colors {{ $tab === 'conversations' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-700' }}">Conversations</button>
        <button wire:click="$set('tab', 'knowledge')" class="px-4 py-2 rounded-md text-sm font-medium transition-colors {{ $tab === 'knowledge' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-700' }}">Teach AI</button>
        <button wire:click="$set('tab', 'index')" class="px-4 py-2 rounded-md text-sm font-medium transition-colors {{ $tab === 'index' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-700' }}">Index &amp; Quality</button>    </div>

    <!-- Unanswered Tab -->
    @if($tab === 'unanswered')
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="p-5 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-semibold text-gray-900">Questions the website could not answer</h3>
                <p class="text-xs text-gray-500 mt-1">Write the answer once. The AI uses it from then on, including for similar wording.</p>
            </div>
            <div class="flex gap-1 bg-gray-100 rounded-lg p-1 text-xs">
                @foreach(['open' => 'Open', 'answered' => 'Answered', 'dismissed' => 'Dismissed'] as $key => $label)
                    <button wire:click="$set('unansweredFilter', '{{ $key }}')" class="px-3 py-1.5 rounded-md font-medium {{ $unansweredFilter === $key ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-700' }}">
                        {{ $label }} ({{ $this->unansweredCounts[$key] }})
                    </button>
                @endforeach
            </div>
        </div>

        <div class="divide-y divide-gray-50">
            @forelse($this->unansweredList as $item)
                <div class="p-5" wire:key="uq-{{ $item->id }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-medium text-gray-900">{{ $item->example_question }}</p>
                            <p class="text-xs text-gray-500 mt-1">
                                Asked {{ $item->ask_count }} time{{ $item->ask_count === 1 ? '' : 's' }}
                                &middot; last {{ $item->last_asked_at?->diffForHumans() }}
                                @if($item->last_source_page) &middot; from {{ $item->last_source_page }} @endif
                            </p>
                            @if($item->status === 'answered')
                                <div class="mt-3 bg-green-50 border border-green-100 rounded-lg p-3 text-sm text-gray-700">
                                    <p class="whitespace-pre-line">{{ $item->answer }}</p>
                                    @if($item->answer_link)<p class="text-xs text-gray-500 mt-2">Link: {{ $item->answer_link }}</p>@endif
                                    <p class="text-xs text-gray-400 mt-2">Answered {{ $item->answered_at?->diffForHumans() }} by {{ $item->answeredBy?->name ?? 'admin' }}. Edit it under Teach AI.</p>
                                </div>
                            @endif
                        </div>
                        @if($item->status === 'open')
                            <div class="flex gap-2">
                                <button wire:click="startAnswer({{ $item->id }})" class="px-3 py-1.5 text-xs font-medium bg-emerald-600 text-white rounded-lg hover:bg-emerald-700">Answer</button>
                                <button wire:click="dismissQuestion({{ $item->id }})" wire:confirm="Dismiss this question?" class="px-3 py-1.5 text-xs font-medium bg-gray-100 text-gray-600 rounded-lg hover:bg-gray-200">Dismiss</button>
                            </div>
                        @elseif($item->status === 'dismissed')
                            <button wire:click="reopenQuestion({{ $item->id }})" class="px-3 py-1.5 text-xs font-medium bg-gray-100 text-gray-600 rounded-lg hover:bg-gray-200">Reopen</button>
                        @endif
                    </div>

                    @if($answeringId === $item->id)
                        <form wire:submit="saveAnswer" class="mt-4 space-y-3 bg-gray-50 rounded-lg p-4">
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">Your answer (visitors will see this, so keep it clear and simple)</label>
                                <textarea wire:model="answerText" rows="4" maxlength="2000" class="w-full rounded-lg border-gray-300 text-sm"></textarea>
                                @error('answerText') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">Page to send them to (optional), e.g. /gp-consult</label>
                                <input type="text" wire:model="answerLink" maxlength="255" class="w-full rounded-lg border-gray-300 text-sm">
                                @error('answerLink') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                            </div>
                            <div class="flex gap-2">
                                <button type="submit" class="px-4 py-2 text-sm font-medium bg-emerald-600 text-white rounded-lg hover:bg-emerald-700">Save answer</button>
                                <button type="button" wire:click="cancelAnswer" class="px-4 py-2 text-sm font-medium bg-white border border-gray-200 text-gray-600 rounded-lg">Cancel</button>
                            </div>
                        </form>
                    @endif
                </div>
            @empty
                <div class="p-8 text-center text-sm text-gray-400">
                    @if($unansweredFilter === 'open') Nothing waiting. Every question so far has been answered by the website. @else Nothing here. @endif
                </div>
            @endforelse
        </div>
    </div>
    @endif

    <!-- Index & Quality Tab -->
    @if($tab === 'index')
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
            <h3 class="text-sm font-semibold text-gray-900">What the AI has read</h3>
            <p class="text-xs text-gray-500 mt-1 mb-4">Treatment pages, FAQs, help articles and your own answers. It refreshes every night and whenever you save an answer.</p>
            @if(! $this->indexStatus['configured'])
                <p class="text-sm text-amber-700 bg-amber-50 border border-amber-100 rounded-lg p-3 mb-4">The OpenAI key is not set on this server. The AI is using its simple fallback.</p>
            @endif
            <dl class="text-sm space-y-2">
                @foreach(['treatment' => 'Treatment pages', 'faq' => 'FAQs', 'page' => 'Care category pages', 'help' => 'Help articles', 'admin' => 'Your answers'] as $key => $label)
                    <div class="flex justify-between"><dt class="text-gray-600">{{ $label }}</dt><dd class="font-medium text-gray-900">{{ $this->indexStatus['by_source'][$key] ?? 0 }} pieces</dd></div>
                @endforeach
                <div class="flex justify-between border-t border-gray-100 pt-2"><dt class="text-gray-600">Last refreshed</dt><dd class="font-medium text-gray-900">{{ $this->indexStatus['last_indexed'] ? \Illuminate\Support\Carbon::parse($this->indexStatus['last_indexed'])->diffForHumans() : 'never' }}</dd></div>
            </dl>
            <button wire:click="refreshIndex" wire:loading.attr="disabled" class="mt-5 px-4 py-2 text-sm font-medium bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 disabled:opacity-60">
                <span wire:loading.remove wire:target="refreshIndex">Refresh now</span>
                <span wire:loading wire:target="refreshIndex">Refreshing...</span>
            </button>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
            <h3 class="text-sm font-semibold text-gray-900">How visitors rate the answers</h3>
            <div class="flex gap-6 mt-4">
                <div><p class="text-2xl font-bold text-green-600">{{ $this->feedbackStats['helpful'] }}</p><p class="text-xs text-gray-500">Helpful</p></div>
                <div><p class="text-2xl font-bold text-amber-600">{{ $this->feedbackStats['not_helpful'] }}</p><p class="text-xs text-gray-500">Not helpful</p></div>
            </div>
            <h4 class="text-xs font-semibold text-gray-500 uppercase mt-6 mb-2">Latest "not helpful" questions</h4>
            <ul class="text-sm text-gray-700 space-y-1">
                @forelse($this->feedbackStats['worst'] as $row)
                    <li class="truncate">{{ $row->question }}</li>
                @empty
                    <li class="text-gray-400">None yet.</li>
                @endforelse
            </ul>
        </div>
    </div>
    @endif
    <!-- Stats Tab -->
    @if($tab === 'stats')
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Top Questions -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="p-5 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-900">Most Asked Questions</h3>
            </div>
            <div class="divide-y divide-gray-50">
                @forelse($this->topQuestions as $q)
                <div class="p-4 flex items-center justify-between">
                    <p class="text-sm text-gray-700 truncate flex-1 mr-3">{{ $q->question }}</p>
                    <span class="text-xs font-medium bg-gray-100 text-gray-600 px-2 py-0.5 rounded-full">{{ $q->ask_count }}x</span>
                </div>
                @empty
                <div class="p-6 text-center text-sm text-gray-400">No conversations yet.</div>
                @endforelse
            </div>
        </div>

        <!-- Top Treatments -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="p-5 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-900">Most Requested Treatments</h3>
            </div>
            <div class="divide-y divide-gray-50">
                @forelse($this->topTreatments as $t)
                <div class="p-4 flex items-center justify-between">
                    <p class="text-sm text-gray-700">{{ $t->matched_treatment_name }}</p>
                    <span class="text-xs font-medium bg-zapmed-100 text-zapmed-700 px-2 py-0.5 rounded-full">{{ $t->count }}x</span>
                </div>
                @empty
                <div class="p-6 text-center text-sm text-gray-400">No matched treatments yet.</div>
                @endforelse
            </div>
        </div>

        <!-- Unanswered / Unmatched -->
        <div class="lg:col-span-2 bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="p-5 border-b border-gray-100 flex items-center justify-between">
                <h3 class="text-sm font-semibold text-gray-900">Questions Without a Match</h3>
                <span class="text-xs text-gray-400">These need knowledge base entries</span>
            </div>
            <div class="divide-y divide-gray-50">
                @forelse($this->unmatchedQuestions as $q)
                <div class="p-4 flex items-center justify-between">
                    <p class="text-sm text-gray-700">{{ $q->question }}</p>
                    <span class="text-xs font-medium bg-amber-100 text-amber-700 px-2 py-0.5 rounded-full">{{ $q->ask_count }}x</span>
                </div>
                @empty
                <div class="p-6 text-center text-sm text-gray-400">All questions are being matched. Nice.</div>
                @endforelse
            </div>
        </div>
    </div>
    @endif

    <!-- Conversations Tab -->
    @if($tab === 'conversations')
    <div class="mb-4">
        <select wire:model.live="filterMatch" class="rounded-lg border-gray-300 text-sm">
            <option value="">All Conversations</option>
            <option value="matched">Matched (found treatment)</option>
            <option value="unmatched">Unmatched (no treatment)</option>
        </select>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="divide-y divide-gray-50">
            @forelse($conversations as $conv)
            <div class="p-4">
                <div class="flex items-start justify-between mb-2">
                    <p class="text-sm font-medium text-gray-900">{{ $conv->question }}</p>
                    <div class="flex items-center space-x-2 flex-shrink-0 ml-3">
                        @if($conv->had_match)
                            <span class="text-xs bg-green-100 text-green-700 px-2 py-0.5 rounded-full">{{ $conv->matched_treatment_name }}</span>
                        @else
                            <span class="text-xs bg-amber-100 text-amber-700 px-2 py-0.5 rounded-full">No match</span>
                        @endif
                    </div>
                </div>
                <p class="text-xs text-gray-500 line-clamp-2">{{ $conv->response }}</p>
                <p class="text-xs text-gray-400 mt-2">{{ $conv->created_at->diffForHumans() }} &middot; {{ $conv->ip_address }}</p>
            </div>
            @empty
            <div class="p-8 text-center text-sm text-gray-400">No conversations logged yet.</div>
            @endforelse
        </div>

        @if($conversations->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $conversations->links() }}</div>
        @endif
    </div>
    @endif

    <!-- Knowledge Base Tab -->
    @if($tab === 'knowledge')
    <div class="mb-4">
        <button wire:click="createEntry" class="px-4 py-2 bg-zapmed-600 hover:bg-zapmed-700 text-white text-sm font-medium rounded-lg transition-colors">
            + Add Knowledge Entry
        </button>
    </div>

    @if($showForm)
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 mb-6">
        <h3 class="text-base font-semibold text-gray-900 mb-4">{{ $editingId ? 'Edit Entry' : 'Teach the AI Something New' }}</h3>
        <form wire:submit="saveEntry" class="space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Title *</label>
                    <input wire:model="title" type="text" class="w-full rounded-lg border-gray-300 text-sm" placeholder="e.g. Operating hours">
                    @error('title') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Category</label>
                    <select wire:model="category" class="w-full rounded-lg border-gray-300 text-sm">
                        <option value="general">General</option>
                        <option value="treatment">Treatment Info</option>
                        <option value="faq">FAQ</option>
                        <option value="policy">Policy</option>
                        <option value="pricing">Pricing</option>
                    </select>
                </div>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Content * <span class="text-xs text-gray-400">(what the AI should know)</span></label>
                <textarea wire:model="content" rows="4" class="w-full rounded-lg border-gray-300 text-sm" placeholder="e.g. Zapmed operates Monday to Friday 8am-6pm and Saturdays 8am-1pm. We do not offer consultations on Sundays or public holidays."></textarea>
                @error('content') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <div class="flex space-x-3">
                <button type="submit" class="px-5 py-2 bg-zapmed-600 hover:bg-zapmed-700 text-white text-sm font-medium rounded-lg">{{ $editingId ? 'Update' : 'Save Entry' }}</button>
                <button type="button" wire:click="cancelForm" class="px-5 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-lg">Cancel</button>
            </div>
        </form>
    </div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="divide-y divide-gray-100">
            @forelse($knowledgeEntries as $entry)
            <div class="p-4 flex items-center justify-between {{ !$entry->is_active ? 'opacity-50' : '' }}">
                <div class="flex-1 min-w-0 mr-4">
                    <div class="flex items-center space-x-2">
                        <p class="text-sm font-medium text-gray-900">{{ $entry->title }}</p>
                        <span class="text-xs bg-gray-100 text-gray-600 px-2 py-0.5 rounded">{{ $entry->category }}</span>
                    </div>
                    <p class="text-xs text-gray-500 mt-1 truncate">{{ $entry->content }}</p>
                </div>
                <div class="flex items-center space-x-2">
                    <button wire:click="editEntry({{ $entry->id }})" class="text-xs text-zapmed-600 hover:text-zapmed-800 font-medium">Edit</button>
                    <button wire:click="toggleEntry({{ $entry->id }})" class="text-xs {{ $entry->is_active ? 'text-amber-600' : 'text-green-600' }} font-medium">{{ $entry->is_active ? 'Disable' : 'Enable' }}</button>
                    <button wire:click="deleteEntry({{ $entry->id }})" wire:confirm="Delete this knowledge entry?" class="text-xs text-red-600 font-medium">Delete</button>
                </div>
            </div>
            @empty
            <div class="p-8 text-center text-sm text-gray-400">
                No knowledge entries yet. Add entries to teach the AI about your business — operating hours, policies, pricing details, FAQs, etc.
            </div>
            @endforelse
        </div>
    </div>
    @endif
</div>
