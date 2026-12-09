<div class="max-w-sm mx-auto">
    <div class="text-center mb-6 mt-4">
        <div class="w-16 h-16 spar-bg rounded-2xl flex items-center justify-center mx-auto mb-4 shadow-lg">
            <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"/></svg>
        </div>
        <h2 class="text-xl font-bold text-gray-900">{{ config('spar.onboarding.copy.explain_title') }}</h2>
        <p class="text-sm text-gray-500 mt-1">{{ config('spar.onboarding.copy.explain') }}</p>
        @if($mode === 'flyer' && $this->pharmacyName !== '')
            <p class="text-xs text-gray-400 mt-2">{{ $this->pharmacyName }}</p>
        @endif
    </div>

    @if(session('dev_otp'))
        <div class="bg-amber-50 border border-amber-200 rounded-lg p-3 mb-4 text-center">
            <p class="text-xs text-amber-600">DEVELOPER MODE. Your code:</p>
            <p class="text-2xl font-mono font-bold text-amber-800 mt-1">{{ session('dev_otp') }}</p>
        </div>
    @endif

    @if($error)
        <div class="bg-red-50 border border-red-200 rounded-lg p-3 mb-4">
            <p class="text-sm text-red-700">{{ $error }}</p>
        </div>
    @endif

    {{-- ===== Link expired / already used (counter QR) ===== --}}
    @if($step === 'expired')
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 text-center">
            <p class="font-semibold text-gray-900">This link has expired</p>
            <p class="text-sm text-gray-500 mt-2">Please ask at the counter and we will show you a new one.</p>
        </div>

    {{-- ===== Step 1: cell number ===== --}}
    @elseif($step === 'phone')
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
            <form wire:submit="sendOtp">
                <label class="block text-sm font-medium text-gray-700 mb-2">
                    Your cell number
                </label>
                <input type="tel" wire:model="phone" placeholder="082 123 4567" autofocus inputmode="tel" autocomplete="tel"
                       class="w-full px-4 py-3 border border-gray-200 rounded-xl text-lg text-center tracking-wider focus:ring-2 focus:ring-green-500 focus:border-green-500 placeholder:text-gray-300" />
                @error('phone') <p class="text-xs text-red-600 mt-2">{{ $message }}</p> @enderror

                <button type="submit" wire:loading.attr="disabled"
                        class="w-full mt-4 py-3 px-4 bg-green-600 text-white font-semibold rounded-xl hover:bg-green-700 transition disabled:opacity-50">
                    <span wire:loading.remove wire:target="sendOtp">Send me a code</span>
                    <span wire:loading wire:target="sendOtp">Sending...</span>
                </button>
            </form>
        </div>
        <p class="text-center text-xs text-gray-400 mt-6">We send a one-time code to this number by WhatsApp (or text message) to check it is yours. No password needed.</p>

    {{-- ===== Step 2: one-time code ===== --}}
    @elseif($step === 'verify')
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
            <p class="text-sm text-gray-600 text-center mb-4">Code sent to <span class="font-medium text-gray-900">{{ $maskedPhone }}</span></p>
            <form wire:submit="verifyOtp">
                <input type="text" wire:model="otp" maxlength="6" placeholder="000000" autofocus inputmode="numeric" pattern="[0-9]*" autocomplete="one-time-code"
                       class="w-full px-4 py-4 border border-gray-200 rounded-xl text-2xl text-center font-mono tracking-[0.5em] focus:ring-2 focus:ring-green-500 focus:border-green-500 placeholder:text-gray-200" />
                @error('otp') <p class="text-xs text-red-600 mt-2 text-center">{{ $message }}</p> @enderror

                <button type="submit" wire:loading.attr="disabled"
                        class="w-full mt-4 py-3 px-4 bg-green-600 text-white font-semibold rounded-xl hover:bg-green-700 transition disabled:opacity-50">
                    <span wire:loading.remove wire:target="verifyOtp">Verify and continue</span>
                    <span wire:loading wire:target="verifyOtp">Checking...</span>
                </button>
            </form>
            @if(session('resent'))
                <p class="text-xs text-green-700 text-center mt-3">We sent a new code.</p>
            @endif
            <p class="text-xs text-gray-500 text-center mt-3">The code comes by WhatsApp. If you do not use WhatsApp, look in your text messages.</p>
            <div class="mt-4 pt-4 border-t border-gray-100 flex items-center justify-between">
                <button type="button" wire:click="back" class="text-sm text-gray-500 hover:text-gray-700">Change number</button>
                <button type="button" wire:click="resendOtp" wire:loading.attr="disabled" class="text-sm font-medium text-green-700 hover:text-green-800">Send the code again</button>
            </div>
        </div>
        <p class="text-center text-xs text-gray-400 mt-4">No code after a few minutes? Ask us at the counter.</p>

    {{-- ===== Step 3 (flyer, number not on our list): name + consent ===== --}}
    @elseif($step === 'details')
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
            <h3 class="font-semibold text-gray-900 mb-1">Tell us who you are</h3>
            <p class="text-sm text-gray-500 mb-4">We could not find this number on our list yet. Leave your details and the pharmacy will link you to your medication at your next visit.</p>

            <form wire:submit="submitDetails" class="space-y-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">First name</label>
                    <input type="text" wire:model="firstName" autocomplete="given-name" class="w-full px-4 py-3 border border-gray-200 rounded-xl" />
                    @error('firstName') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Surname</label>
                    <input type="text" wire:model="lastName" autocomplete="family-name" class="w-full px-4 py-3 border border-gray-200 rounded-xl" />
                    @error('lastName') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Email <span class="text-gray-400 font-normal">(optional)</span></label>
                    <input type="email" wire:model="email" autocomplete="email" inputmode="email" class="w-full px-4 py-3 border border-gray-200 rounded-xl" />
                    @error('email') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>

                <label class="flex items-start gap-2 pt-1 cursor-pointer">
                    <input type="checkbox" wire:model="consent" class="mt-1 rounded border-gray-300 text-green-600" />
                    <span class="text-xs text-gray-600">
                        I agree that {{ config('spar.branding.name', 'SPAR Pharmacy') }} may keep these details and use them to contact me
                        about my medication. I can withdraw this at any time.
                    </span>
                </label>

                <button type="submit" class="w-full bg-green-600 hover:bg-green-700 text-white font-semibold rounded-xl py-3 mt-2">Send my details</button>
            </form>
        </div>

    {{-- ===== Done (request saved) ===== --}}
    @elseif($step === 'done')
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 text-center">
            <div class="w-12 h-12 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-3">
                <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
            </div>
            <p class="font-semibold text-gray-900">Thank you</p>
            <p class="text-sm text-gray-500 mt-2">The pharmacy has your details and will link you to your medication at your next visit. You do not need to do anything else.</p>
        </div>
    @endif
    @if(Route::has('spar.privacy'))
        <p class="text-center text-xs text-gray-400 mt-6"><a href="{{ route('spar.privacy') }}" target="_blank" class="underline">Privacy policy</a></p>
    @endif
</div>
