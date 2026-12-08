{{--
    "Find your care" welcome step for the booking journey (Craig's weight-loss onboarding, 4 Dec 2026), in the
    ZapMed green / white / cream look. Shown before question 1 when the slug is in config('onboarding.care_intro_slugs').
    Prices come from config/treatments.php so the page can never disagree with what is charged.
--}}
@php
    $careData = collect(config('treatments', []))->pluck('treatments')->collapse()->get($slug, []);
    $firstRand = 'R' . number_format(((int) ($careData['price_once_off'] ?? $feeCents)) / 100, 0, '.', ' ');
    $monthlyRand = ! empty($careData['price_monthly']) ? 'R' . number_format(((int) $careData['price_monthly']) / 100, 0, '.', ' ') : null;
    $careMinutes = (int) ($careData['duration'] ?? 30);
    $showMedicines = (bool) config('onboarding.show_medicine_prices', false) && ! empty(config('onboarding.medicine_cards'));
@endphp

<div class="zcare">
    <div class="zcare-hero">
        <div class="eyebrow">Weight management</div>
        <h2>Book your online doctor appointment <em>in about 3 minutes</em></h2>
        <p>Answer a few health questions, pick a time that suits you and meet your doctor online.</p>

        <div class="zcare-cta">
            <button type="button" class="btn" wire:click="startAssessment">Start now</button>
            <a class="btn secondary" href="/{{ $slug === 'weight-loss' ? 'weight-loss' : '' }}">Back</a>
            <span class="zcare-time">Takes about 3 minutes</span>
        </div>
    </div>

    <div class="zcare-grid">
        <ol class="zcare-steps">
            <li><b aria-hidden="true">1</b><span>Complete the health questionnaire<small>Private and only seen by your doctor</small></span></li>
            <li><b aria-hidden="true">2</b><span>See convenient available times<small>Video or phone, whichever you prefer</small></span></li>
            <li><b aria-hidden="true">3</b><span>Book and pay<small>Secure payment to confirm your slot</small></span></li>
            <li><b aria-hidden="true">4</b><span>Discuss treatment options with your doctor online<small>Your plan is personal to you</small></span></li>
        </ol>

        <section class="zcare-card" aria-label="What your care costs and includes">
            @if($this->hasPlanChoice())
                <div class="zcare-plans" role="group" aria-label="Choose your plan">
                    @foreach($this->planOptions() as $key => $opt)
                        <button type="button" wire:key="plan-{{ $key }}" class="zcare-plan {{ $plan === $key ? 'active' : '' }}" aria-pressed="{{ $plan === $key ? 'true' : 'false' }}" wire:click="selectPlan('{{ $key }}')">
                            {{ $opt['label'] }}<small>R{{ number_format($opt['fee_cents'] / 100, 0, '.', ' ') }}</small>
                        </button>
                    @endforeach
                </div>
                @php $planOpts = $this->planOptions(); $chosen = $planOpts[$plan] ?? reset($planOpts); @endphp
                <div class="zcare-prices">
                    <div>
                        <span class="zcare-amount">R{{ number_format($chosen['fee_cents'] / 100, 0, '.', ' ') }}</span>
                        <span class="zcare-label">{{ $chosen['tag'] }}<br>{{ $chosen['blurb'] }}</span>
                    </div>
                </div>
                <div class="zcare-includes-title">Additional costs</div>
                <ul class="zcare-fees">
                    @foreach($chosen['extras'] as [$feeName, $feeAmount])
                        <li><span>{{ $feeName }}</span><b>{{ $feeAmount }}</b></li>
                    @endforeach
                </ul>
                @if($plan === 'subscription')
                    <div class="zcare-includes-title">Membership includes</div>
                    <ul class="zcare-includes">
                        <li>Movement guides</li><li>Tracking tools</li><li>Practitioner support</li><li>Health coaching</li><li>Community</li><li>Meal plans</li><li>Partner benefits</li>
                    </ul>
                @endif
            @else
                <div class="zcare-prices">
                    <div>
                        <span class="zcare-amount">{{ $firstRand }}</span>
                        <span class="zcare-label">Starting consultation<br>{{ $careMinutes }} minutes with a doctor</span>
                    </div>
                    @if($monthlyRand)
                        <div>
                            <span class="zcare-amount">{{ $monthlyRand }}<small>/ month</small></span>
                            <span class="zcare-label">Membership, after your first consultation</span>
                        </div>
                    @endif
                </div>
                <div class="zcare-includes-title">Membership includes</div>
                <ul class="zcare-includes">
                    <li>Movement guides</li><li>Tracking tools</li><li>Practitioner support</li><li>Health coaching</li><li>Community</li><li>Meal plans</li><li>Partner benefits</li>
                </ul>
            @endif
            <p class="zcare-note">Medication is charged separately. A prescription is only issued if your doctor decides it is right for you.</p>
        </section>
    </div>

    @if($showMedicines)
        <section class="zcare-extra" aria-label="What could treatment cost per month" x-data="{ open: null }">
            <h3>What could treatment cost <em>per month?</em></h3>
            <div class="zcare-meds">
                @foreach(config('onboarding.medicine_cards') as $med)
                    @php $medPrice = (int) $med['price_cents'] / 100; @endphp
                    <article>
                        <div class="zcare-medhead">
                            <h4>{{ $med['name'] }}</h4>
                            <button type="button" class="zcare-link" @click="open = '{{ $med['name'] }}'">More info</button>
                        </div>
                        <p>{{ $med['pack'] }}</p>
                        <strong>Starting from <span>R{{ number_format($medPrice, 0, '.', ' ') }}</span></strong>
                        @if($monthlyRand)
                            <p class="zcare-note">With membership from month 2: <b>R{{ number_format($medPrice + ((int) ($careData['price_monthly'] ?? 0)) / 100, 0, '.', ' ') }}</b> a month</p>
                        @endif

                        <div class="zcare-dialog" x-show="open === '{{ $med['name'] }}'" x-cloak @keydown.escape.window="open = null" role="dialog" aria-modal="true" aria-label="{{ $med['name'] }} information">
                            <div class="zcare-dialog-box" @click.outside="open = null">
                                <p class="eyebrow">{{ $med['maker'] }} &middot; Product information</p>
                                <h3>{{ $med['name'] }}</h3>
                                <h4>About the medicine</h4>
                                <p>{{ $med['intro'] }}</p>
                                <h4>Effectiveness</h4>
                                <p>{{ $med['results'] }}</p>
                                <p>Prescription only. Benefits, side effects and suitability should be discussed with your doctor. Read the full product information before use.</p>
                                <p><a href="{{ $med['url'] }}" target="_blank" rel="noopener">Read the manufacturer's information</a></p>
                                <button type="button" class="btn secondary" @click="open = null">Close</button>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
            <p class="zcare-note">This is an indication based on a standard dose. It may change after your doctor's appointment and your personalised plan.</p>
        </section>
    @endif
</div>
