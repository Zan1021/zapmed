<!-- AI Health Assistant Floating Widget -->
<div x-data="aiChatWidget()" class="fixed bottom-6 right-6 z-50">
    <!-- Chat Panel (slides up from bottom-right) -->
    <div x-show="open" x-cloak x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 translate-y-4 scale-95"
         x-transition:enter-end="opacity-100 translate-y-0 scale-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100 translate-y-0 scale-100"
         x-transition:leave-end="opacity-0 translate-y-4 scale-95"
         class="mb-4 w-[380px] max-w-[calc(100vw-3rem)] bg-white rounded-2xl shadow-2xl border border-gray-200 overflow-hidden"
         @click.outside="open = false">

        <!-- Header -->
        <div class="bg-gradient-to-r from-zapmed-600 to-zapmed-700 p-4 flex items-center justify-between">
            <div class="flex items-center space-x-3">
                <div class="w-8 h-8 rounded-lg overflow-hidden">
                    <img src="/images/aiavatar.webp" alt="AI Doctor" class="w-8 h-8">
                </div>
                <div>
                    <p class="text-sm font-semibold text-white">AI Health Assistant</p>
                    <p class="text-xs text-zapmed-100">Ask me about treatments</p>
                </div>
            </div>
            <button @click="open = false" class="text-white/70 hover:text-white transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <!-- Messages Area -->
        <div class="h-[320px] overflow-y-auto p-4 space-y-3" id="chat-messages">
            <!-- Welcome message -->
            <div class="flex items-start space-x-2">
                <div class="w-7 h-7 rounded-full flex-shrink-0 overflow-hidden">
                    <img src="/images/aiavatar.webp" alt="AI" class="w-7 h-7">
                </div>
                <div class="bg-gray-50 rounded-xl rounded-tl-sm px-3 py-2 max-w-[85%]">
                    <p class="text-sm text-gray-700">Hi! I'm Zapmed's AI assistant. I can help you find the right treatment. What's on your mind?</p>
                </div>
            </div>

            <!-- Dynamic messages -->
            <template x-for="(msg, i) in messages" :key="i">
                <div>
                    <!-- User message -->
                    <template x-if="msg.role === 'user'">
                        <div class="flex justify-end">
                            <div class="bg-zapmed-600 text-white rounded-xl rounded-tr-sm px-3 py-2 max-w-[85%]">
                                <p class="text-sm" x-text="msg.text"></p>
                            </div>
                        </div>
                    </template>

                    <!-- AI response -->
                    <template x-if="msg.role === 'ai'">
                        <div class="flex items-start space-x-2">
                            <div class="w-7 h-7 rounded-full flex-shrink-0 overflow-hidden">
                                <img src="/images/aiavatar.webp" alt="AI" class="w-7 h-7">
                            </div>
                            <div class="max-w-[85%]">
                                <div class="bg-gray-50 rounded-xl rounded-tl-sm px-3 py-2">
                                    <p class="text-sm text-gray-700 whitespace-pre-line" x-text="msg.text"></p>
                                </div>
                                <template x-if="msg.treatmentUrl">
                                    <a :href="msg.treatmentUrl" class="mt-2 inline-flex items-center px-3 py-1.5 bg-zapmed-600 hover:bg-zapmed-700 text-white text-xs font-medium rounded-lg transition-colors">
                                        <span x-text="'View ' + msg.treatmentName"></span>&nbsp;&rarr;
                                    </a>
                                </template>

                                <!-- Was this helpful? -->
                                <template x-if="msg.conversationId">
                                    <div class="mt-2 flex items-center gap-2 text-xs text-gray-500">
                                        <span>Was this helpful?</span>
                                        <button type="button" @click="rate(msg, 1)" :disabled="msg.rated" class="px-2 py-0.5 border border-gray-200 rounded-full hover:border-zapmed-500 disabled:opacity-50">Yes</button>
                                        <button type="button" @click="rate(msg, -1)" :disabled="msg.rated" class="px-2 py-0.5 border border-gray-200 rounded-full hover:border-zapmed-500 disabled:opacity-50">No</button>
                                        <span x-show="msg.rated" x-cloak>Thank you.</span>
                                    </div>
                                </template>

                                <!-- Leave your email (only when the site could not answer) -->
                                <template x-if="msg.needsLead">
                                    <form @submit.prevent="submitLead(msg)" class="mt-3 bg-zapmed-50 border border-zapmed-100 rounded-xl p-3 space-y-2" novalidate>
                                        <template x-if="!msg.lead.done">
                                            <div class="space-y-2">
                                                <p class="text-xs font-semibold text-gray-800">Want a personal answer?</p>
                                                <p class="text-xs text-gray-600">Leave your email and our team will get back to you. Please do not include health details.</p>
                                                <input type="email" x-model="msg.lead.email" placeholder="Your email" autocomplete="email" maxlength="190" aria-label="Your email"
                                                       class="w-full rounded-lg border-gray-200 text-xs py-2">
                                                <input type="text" x-model="msg.lead.name" placeholder="Name (optional)" autocomplete="name" maxlength="100" aria-label="Your name (optional)"
                                                       class="w-full rounded-lg border-gray-200 text-xs py-2">
                                                <input type="text" x-model="msg.lead.website" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;">
                                                <label class="flex items-start gap-2 text-[11px] text-gray-600 leading-snug">
                                                    <input type="checkbox" x-model="msg.lead.consent" class="mt-0.5 rounded border-gray-300">
                                                    <span>Zapmed may email me about my question. See our <a href="/privacy-policy" target="_blank" rel="noopener" class="underline">privacy policy</a>.</span>
                                                </label>
                                                <button type="submit" :disabled="msg.lead.busy" class="px-3 py-1.5 bg-zapmed-600 hover:bg-zapmed-700 disabled:bg-gray-300 text-white text-xs font-medium rounded-lg">Send my question</button>
                                                <p class="text-xs text-red-600" x-show="msg.lead.error" x-text="msg.lead.error" role="status"></p>
                                            </div>
                                        </template>
                                        <p x-show="msg.lead.done" x-cloak class="text-xs font-medium text-gray-800" role="status">Thank you. Our team will be in touch by email.</p>
                                    </form>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </template>

            <!-- Loading -->
            <div x-show="loading" class="flex items-start space-x-2">
                <div class="w-7 h-7 rounded-full flex-shrink-0 overflow-hidden">
                    <img src="/images/aiavatar.webp" alt="AI" class="w-7 h-7">
                </div>
                <div class="bg-gray-50 rounded-xl rounded-tl-sm px-4 py-3">
                    <div class="flex space-x-1">
                        <div class="w-2 h-2 bg-gray-300 rounded-full animate-bounce" style="animation-delay: 0ms"></div>
                        <div class="w-2 h-2 bg-gray-300 rounded-full animate-bounce" style="animation-delay: 150ms"></div>
                        <div class="w-2 h-2 bg-gray-300 rounded-full animate-bounce" style="animation-delay: 300ms"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Input -->
        <form @submit.prevent="sendMessage" class="p-3 border-t border-gray-100 flex items-center space-x-2">
            <input x-model="message" type="text"
                class="flex-1 rounded-xl border-gray-200 text-sm focus:border-zapmed-500 focus:ring-zapmed-500 py-2.5"
                placeholder="Type your health question..."
                :disabled="loading" maxlength="500" x-ref="chatInput">
            <button type="submit" :disabled="loading || !message.trim()"
                class="flex-shrink-0 w-9 h-9 bg-zapmed-600 hover:bg-zapmed-700 disabled:bg-gray-300 text-white rounded-xl flex items-center justify-center transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/>
                </svg>
            </button>
        </form>

        <p class="px-4 pb-2 text-[10px] text-gray-400 text-center">Not a substitute for medical advice</p>
    </div>

    <!-- Floating Button -->
    <div class="flex items-center space-x-3">
        <span x-show="!open" x-cloak x-transition class="bg-white text-gray-700 text-sm font-medium px-4 py-2 rounded-full shadow-lg border border-gray-100 hidden sm:block">
            Chat with our AI Doctor
        </span>
        <button @click="open = !open"
            class="relative w-16 h-16 rounded-full shadow-lg hover:shadow-xl transition-all duration-300 hover:scale-105 group"
            :class="open ? '' : 'animate-bounce-subtle'">
            <!-- Pulsing ring (when closed) -->
            <span x-show="!open" class="absolute inset-0 rounded-full bg-zapmed-400 animate-ping opacity-20"></span>
            <span class="absolute inset-0 rounded-full bg-gradient-to-br from-zapmed-500 to-zapmed-700 ring-3 ring-zapmed-300 ring-offset-2 ring-offset-white"></span>
            <!-- Avatar (when closed) -->
            <img x-show="!open" x-cloak src="/images/aiavatar.webp" alt="AI Health Assistant" class="relative w-full h-full rounded-full object-cover border-2 border-white">
            <!-- Close icon (when open) -->
            <span x-show="open" x-cloak class="relative flex items-center justify-center w-full h-full">
                <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </span>
            <!-- Online indicator dot -->
            <span x-show="!open" class="absolute top-0 right-0 w-4 h-4 bg-green-400 border-2 border-white rounded-full"></span>
        </button>
    </div>
</div>

<script>
function aiChatWidget() {
    return {
        open: false,
        message: '',
        messages: [],
        loading: false,

        async sendMessage() {
            if (!this.message.trim() || this.loading) return;

            const userMsg = this.message.trim();
            this.messages.push({ role: 'user', text: userMsg });
            this.message = '';
            this.loading = true;

            this.$nextTick(() => this.scrollToBottom());

            try {
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
                const res = await fetch('/api/ai-assistant', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken || '',
                    },
                    body: JSON.stringify({ message: userMsg, page: location.pathname }),
                });

                const data = await res.json();
                this.messages.push({
                    role: 'ai',
                    text: data.response,
                    treatmentUrl: data.page_url || data.treatment_url || null,
                    treatmentName: data.page_title || data.treatment_name || '',
                    needsLead: !!data.needs_lead_offer,
                    conversationId: data.conversation_id || null,
                    questionId: data.question_id || null,
                    rated: false,
                    lead: { email: '', name: '', website: '', consent: false, busy: false, done: false, error: '' },
                });
            } catch (err) {
                this.messages.push({
                    role: 'ai',
                    text: 'Sorry, something went wrong. Please try again.',
                    treatmentUrl: null,
                    treatmentName: '',
                });
            } finally {
                this.loading = false;
                this.$nextTick(() => {
                    this.scrollToBottom();
                    this.$refs.chatInput?.focus();
                });
            }
        },

        async postJson(url, body) {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
            const res = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken || '' },
                body: JSON.stringify(body),
            });
            let data = null;
            try { data = await res.json(); } catch (e) { /* not json */ }
            return { ok: res.ok, data };
        },

        async rate(msg, value) {
            if (msg.rated || !msg.conversationId) return;
            msg.rated = true;
            try { await this.postJson('/api/ai-assistant/feedback', { conversation_id: msg.conversationId, value }); } catch (e) { /* ignore */ }
        },

        async submitLead(msg) {
            const lead = msg.lead;
            lead.error = '';
            if (!/^\S+@\S+\.\S+$/.test((lead.email || '').trim())) { lead.error = 'Please enter a valid email address.'; return; }
            if (!lead.consent) { lead.error = 'Please tick the box so we can email you.'; return; }

            lead.busy = true;
            try {
                const res = await this.postJson('/api/ai-assistant/lead', {
                    email: lead.email.trim(),
                    name: lead.name || null,
                    consent: true,
                    website: lead.website || '',
                    conversation_id: msg.conversationId,
                    question_id: msg.questionId,
                    page: location.pathname,
                });
                if (res.ok) { lead.done = true; }
                else { lead.error = res.data?.message || 'Sorry, that did not go through. Please check your email and try again.'; }
            } catch (e) {
                lead.error = 'Sorry, that did not go through. Please try again.';
            } finally {
                lead.busy = false;
                this.$nextTick(() => this.scrollToBottom());
            }
        },
        scrollToBottom() {
            const el = document.getElementById('chat-messages');
            if (el) el.scrollTop = el.scrollHeight;
        }
    };
}
</script>

<style>
[x-cloak] { display: none !important; }
@keyframes bounce-subtle {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-4px); }
}
.animate-bounce-subtle {
    animation: bounce-subtle 2s ease-in-out infinite;
}
</style>
