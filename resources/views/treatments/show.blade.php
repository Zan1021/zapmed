<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $treatment['name'] }} | Zapmed</title>
    <meta name="description" content="{{ $treatment['description'] ?? $treatment['category_description'] }}">

    <link rel="stylesheet" href="/zapmed-v3/fonts.css">
    <link rel="stylesheet" href="/zapmed-v3/category-v2.css?v=6">
    @include('partials.analytics')
    @include('partials.pwa-meta')
</head>
<body class="cat-v2">

@php
    $startUrl = treatment_start_url($slug, $treatment['category_slug']);
    $categoryConfig = config('treatments.' . $treatment['category_slug'], []);
    $siblingTreatments = $categoryConfig['treatments'] ?? [];
    $categoryRoute = '/' . $treatment['category_slug'];

    $slugHeroMap = [
        'menopause-management' => '/zapmed-v3/womens-health/menopause-hero-bg-v2.webp',
        'other-womens-health'  => '/zapmed-v3/womens-health/menopause-hero-bg-v2.webp',
        'hair-loss-treatment'  => '/zapmed-v3/hair-loss/hl-hero-bg-v2.webp',
        'health-coach-support' => '/zapmed-v3/weight-loss/book4/wl-hero-bg-v4.webp',
    ];
    $categoryHeroMap = [
        'weight-loss'    => '/zapmed-v3/weight-loss/book4/wl-hero-bg-v4.webp',
        'skincare'       => '/zapmed-v3/skincare/sk-hero-bg-v2.webp',
        'womens-health'  => '/zapmed-v3/womens-health/wh-hero-bg-v2.webp',
        'mens-health'    => '/zapmed-v3/mens-health/mh-hero-bg-v2.webp',
        'sexual-health'  => '/zapmed-v3/sexual-health/sh-hero-bg-v2.webp',
        'general-health' => '/zapmed-v3/general-health/gh-hero-bg-v2.webp',
    ];
    $heroBg = $slugHeroMap[$slug] ?? ($categoryHeroMap[$treatment['category_slug']] ?? '/zapmed-v3/general-health/gh-hero-bg-v2.webp');
@endphp

<header class="v2-header">
    <a href="/" class="header-logo" aria-label="Zapmed home"><img src="/images/zapmed-logo.png" alt="zapmed"></a>
    <nav aria-label="Page sections">
        <a href="/">Home</a>
        @include('partials.treatments-mega', ['part' => 'trigger'])
        <a href="{{ $categoryRoute }}">{{ $treatment['category'] }}</a>
        <a href="#journey">How it works</a>
        <a href="#plans">Care options</a>
        <a href="#questions">FAQs</a>
    </nav>
    <a class="pill" href="{{ $startUrl }}">Get started</a>
</header>

<main id="top">
    <!-- Hero (V2 Full-Bleed Deep Dark-Teal Editorial) -->
    <section class="cat-hero" style="--hero-bg: url('{{ $heroBg }}');">
        <div class="cat-hero-grid">
            <div class="cat-hero-copy">
                <p class="eyebrow">{{ strtoupper($treatment['category']) }}</p>
                <h1>{{ $treatment['name'] }} <em>guided by a doctor.</em></h1>
                @if(isset($treatment['tagline']))
                    <p class="hero-lead"><strong>{{ $treatment['tagline'] }}</strong></p>
                @endif
                <p class="hero-lead">{{ $treatment['description'] ?? $treatment['category_description'] }}</p>

                <div class="cat-hero-actions">
                    <a class="pill light" href="{{ $startUrl }}">GET STARTED</a>
                    <a class="pill ghost-light" href="#journey">How it works</a>
                </div>
            </div>
        </div>

        <!-- Bottom 5-block sibling category cards matching Men's Health V2 format -->
        <div class="cat-hero-bottom">
            <p class="hero-topics-intro"><b>Questions you can bring to us.</b><br>These are exactly what we’re here for.</p>
            <div class="topic-row" aria-label="{{ $treatment['category'] }} topics">
                @foreach($siblingTreatments as $sibSlug => $sib)
                    <a class="topic-card" href="/{{ $sibSlug }}" @if($sibSlug === $slug) style="border-color: rgba(255,255,255,.55); background: rgba(255,255,255,.16);" @endif>
                        <small>{{ strtoupper($sib['name']) }}</small>
                        <strong>{{ $sib['name'] }}<br>care starts here.</strong>
                        <span class="topic-link">Explore {{ strtolower($sib['name']) }}</span>
                    </a>
                @endforeach
                <a class="topic-card topic-card-accent" href="{{ $startUrl }}">
                    <small>NOT SURE</small>
                    <strong>Not sure where to start?</strong>
                    <span class="topic-link">Get started</span>
                </a>
            </div>
        </div>
    </section>

    <!-- Service Strip -->
    <div class="service-strip" aria-label="Service highlights">
        <div class="service-grid">
            <span>
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="5" width="14" height="14" rx="3"/><path d="m16 10 6-4v12l-6-4"/></svg>
                Online doctor consultations
            </span>
            <span>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16v12H9l-5 4Z"/></svg>
                Care team messaging
            </span>
            <span>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 5h12v12H2zM14 10h4l4 4v3h-8"/><circle cx="6" cy="18" r="2"/><circle cx="18" cy="18" r="2"/></svg>
                Discreet medication delivery
            </span>
            <span>
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="3" width="16" height="18" rx="3"/><path d="M9 9h6m-3-3v6m-4 4h8"/></svg>
                Repeat prescription support
            </span>
        </div>
    </div>

    <!-- Treatment-Specific Clinical Overview (if partial exists) -->
    @if(View::exists('treatments.content.' . ($contentSlug ?? $slug)))
    <section class="section section-paper" id="overview">
        <p class="eyebrow">ABOUT THIS TREATMENT</p>
        <h2>Understanding <em>{{ strtolower($treatment['name']) }}.</em></h2>
        <div class="v2-prose-card v2-prose">
            @include('treatments.content.' . ($contentSlug ?? $slug))
        </div>
    </section>
    @endif

    <!-- Support Pillars -->
    <section class="section section-white" id="support">
        <div class="support-card">
            <div class="support-top no-photo">
                <div class="support-copy">
                    <p class="eyebrow">A MORE SUPPORTIVE WAY</p>
                    <h2>Personalised {{ strtolower($treatment['name']) }} care, <em>without the guesswork.</em></h2>
                    <p>Looking after your health shouldn&#x27;t mean waiting rooms, awkward conversations or figuring out your options alone. At ZapMed, registered South African doctors review your assessment and guide you towards safe, clinically appropriate care.</p>
                </div>
            </div>
            <div class="pillar-tiles">
                <article class="pillar-tile">
                    <span class="tile-num">01</span>
                    <h3>Doctor-guided care</h3>
                    <p>A licensed South African doctor reviews your health history and recommends treatment only where clinically suitable.</p>
                </article>
                <article class="pillar-tile">
                    <span class="tile-num">02</span>
                    <h3>Private and judgement-free</h3>
                    <p>Complete your assessment from home with confidential clinical guidance and discreet packaging.</p>
                </article>
                <article class="pillar-tile">
                    <span class="tile-num">03</span>
                    <h3>Discreet pharmacy delivery</h3>
                    <p>Eligible prescribed medication is dispensed by a licensed South African pharmacy and delivered to your door.</p>
                </article>
                <article class="pillar-tile">
                    <span class="tile-num">04</span>
                    <h3>Support beyond your visit</h3>
                    <p>Message your care team with questions and manage repeat prescriptions without the pharmacy queue.</p>
                </article>
            </div>
        </div>
    </section>

    <!-- How It Works -->
    <section class="section section-paper" id="journey">
        <div class="journey-layout">
            <div class="journey-intro">
                <p class="eyebrow">HOW IT WORKS</p>
                <h2>Getting the care you need can be <em>simpler than you think.</em></h2>
                <p class="section-lead">You don&#x27;t need to have everything figured out before getting started. Tell us what&#x27;s going on, and we&#x27;ll guide you through the next steps.</p>
                <a class="pill primary" href="{{ $startUrl }}">Start your assessment</a>
            </div>
            <div class="steps-list">
                <details class="step-card" open>
                    <summary><span class="step-num">01</span><h3>Complete your online assessment</h3><b class="step-toggle" aria-hidden="true"></b></summary>
                    <p>Answer a short, confidential set of medical questions about your symptoms, health history and goals. No account needed to begin.</p>
                </details>
                <details class="step-card">
                    <summary><span class="step-num">02</span><h3>Connect with a registered doctor</h3><b class="step-toggle" aria-hidden="true"></b></summary>
                    <p>A South African doctor reviews your answers, discusses suitable treatment options and walks you through costs before anything is dispensed.</p>
                </details>
                <details class="step-card">
                    <summary><span class="step-num">03</span><h3>Get care and ongoing support</h3><b class="step-toggle" aria-hidden="true"></b></summary>
                    <p>If prescribed, your medication is delivered discreetly from a licensed pharmacy — with ongoing care team support whenever you need it.</p>
                </details>
            </div>
        </div>
    </section>

    <!-- Care Options / Pricing -->
    <section class="section section-white" id="plans">
        <div class="plans-head">
            <p class="eyebrow">CARE OPTIONS</p>
            <h2>Ongoing healthcare <em>and support.</em></h2>
            <p class="section-lead">Choose ongoing membership support or a once-off consultation. Medication is charged separately.</p>
        </div>

        <div class="plans-grid">
            <article class="plan-card plan-featured">
                <span class="plan-badge">EVERYDAY SUBSCRIPTIONS</span>
                <h3>Everyday subscriptions</h3>
                <p class="plan-price">{{ $treatment['price_monthly'] ? currency($treatment['price_monthly']) : 'R220' }} <small>/ month</small></p>
                <ul class="plan-list">
                    <li><b>Support, any time.</b><span>Message us whenever you need help.</span></li>
                    <li><b>Monthly delivery included.</b><span>Fast, discreet and private.</span></li>
                    <li><b>Repeat prescription fee included.</b><span>One less thing to arrange.</span></li>
                    <li><b>Skip the pharmacy queue.</b><span>Save time and get medication delivered.</span></li>
                </ul>
                <div class="plan-foot">
                    <p>Cancel anytime.</p>
                    <a class="pill light full" href="{{ $startUrl }}">Get started</a>
                </div>
            </article>

            <article class="plan-card">
                <span class="plan-badge">FLEXI</span>
                <h3>Once-off consultation</h3>
                <p class="plan-price">{{ $treatment['price_once_off'] ? currency($treatment['price_once_off']) : 'R799' }} <small>once-off</small></p>
                <p class="plan-tagline">Care, without a commitment.</p>
                <p class="plan-desc"><em>Get the care you need without signing up for a membership</em></p>
                <ul class="plan-list">
                    <li><b>1 doctor consultation</b><span>Private online appointment ({{ $treatment['duration'] ?? 15 }} min).</span></li>
                    <li><b>1 medication script</b><span>Where clinically appropriate, valid for 6 months.</span></li>
                </ul>
                <div class="plan-foot">
                    <p>No membership. No monthly fee.</p>
                    <a class="pill outline full" href="{{ $startUrl }}">Get started</a>
                </div>
            </article>
        </div>
        <p class="clinical-note">Medication is charged separately. Consultations, prescriptions and treatment remain subject to clinical assessment, suitability and applicable membership terms.</p>
    </section>

    <!-- FAQ Section -->
    <section class="section section-paper faq-section" id="questions">
        <div class="faq-intro">
            <p class="eyebrow">BEFORE YOUR VISIT</p>
            <h2>Frequently asked <em>questions</em></h2>
        </div>
        <div class="faq-panel">
            @if(View::exists('treatments.content.' . ($contentSlug ?? $slug) . '-faq'))
                <div class="v2-prose">
                    @include('treatments.content.' . ($contentSlug ?? $slug) . '-faq')
                </div>
            @else
                <details><summary>Do I need an account before starting?</summary><p>No. You can begin your confidential assessment straight away and create your account when booking your consultation.</p></details>
                <details><summary>Will a registered doctor review my assessment?</summary><p>Yes. Every assessment is reviewed by a licensed South African doctor who determines what care or treatment is clinically appropriate for you.</p></details>
                <details><summary>Does the consultation include medication?</summary><p>Medication is billed separately. Your doctor will explain your options and costs before anything is dispensed.</p></details>
                <details><summary>Is delivery discreet?</summary><p>Yes. Eligible prescribed medication is dispatched from a licensed South African pharmacy in plain, discreet packaging straight to your door.</p></details>
            @endif
        </div>
    </section>

    <!-- Closing -->
    <section class="section closing-section no-photo" id="closing">
        <div class="closing-copy">
            <h2>Ready to take the <em>next step?</em></h2>
            <p>Complete your short assessment online — a licensed South African doctor will review your information and help you find the right plan for your health.</p>
            <a class="pill primary" href="{{ $startUrl }}">Start your assessment</a>
        </div>
    </section>

    <!-- Newsletter -->
    <section id="newsletter" class="section section-white newsletter-section" aria-labelledby="newsletter-heading">
        <div class="newsletter-card">
            <div class="newsletter-copy">
                <p class="eyebrow">STAY IN THE LOOP</p>
                <h2 id="newsletter-heading">Subscribe to our <em>newsletter.</em></h2>
                <p>Doctor-backed health insights, practical wellbeing tips, and ZapMed updates delivered straight to your inbox.</p>
            </div>
            <div class="newsletter-form-wrap">
                <form id="cat-newsletter-form" class="newsletter-form">
                    <input id="cat-newsletter-email" name="email" type="email" placeholder="Enter your email address" required autocomplete="email">
                    <button type="submit">Subscribe</button>
                </form>
                <p id="cat-newsletter-status" class="newsletter-note" role="status">Unsubscribe any time. We respect your privacy.</p>
            </div>
        </div>
    </section>
</main>

<footer class="v2-footer">
    <div>
        <a class="footer-logo" href="/"><img src="/images/zapmed-logo.png" alt="Zapmed"></a>
        <p>Online care for your everyday wellbeing.<br>Prescribed by licensed SA clinicians.*</p>
        <div class="footer-social" aria-label="Zapmed social media">
            <a href="https://www.instagram.com/zapmed.sa" target="_blank" rel="noopener" aria-label="Instagram"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".9" fill="currentColor" stroke="none"/></svg></a>
            <a href="https://www.facebook.com/zapmedsa" target="_blank" rel="noopener" aria-label="Facebook"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h-2.5A4.5 4.5 0 0 0 8 7.5V10H5v4h3v7h4v-7h3l1-4h-4V7.5A1.5 1.5 0 0 1 13.5 6H15V3Z"/></svg></a>
            <a href="https://www.linkedin.com/company/zapmed" target="_blank" rel="noopener" aria-label="LinkedIn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="3"/><path d="M8 11v6M8 8v.01M12 17v-6m0 2a3 3 0 0 1 6 0v4"/></svg></a>
            <a href="https://x.com/zapmedsa" target="_blank" rel="noopener" aria-label="X"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4l16 16M20 4 4 20"/></svg></a>
        </div>
    </div>
    <div>
        <b>Services</b>
        <a href="/weight-loss">Weight Loss</a>
        <a href="/womens-health">Women’s Health</a>
        <a href="/mens-health">Men’s Health</a>
        <a href="/sexual-health">Sexual Health</a>
        <a href="/hair-loss">Hair Loss</a>
        <a href="/skincare">Skincare</a>
        <a href="/general-health">General Health</a>
    </div>
    <div>
        <b>Company</b>
        <a href="#questions">FAQ / Help Centre</a>
        <a href="/doctors/apply">Join as a Doctor</a>
        <a href="#plans">Membership</a>
    </div>
    <div>
        <b>Legal</b>
        <a href="/terms">Terms of Service</a>
        <a href="/privacy-policy">Privacy Policy</a>
        <a href="/cookie-policy">Cookie Policy</a>
    </div>
</footer>

<script>
document.getElementById('cat-newsletter-form')?.addEventListener('submit', e => {
    e.preventDefault();
    const inp = document.getElementById('cat-newsletter-email');
    const st = document.getElementById('cat-newsletter-status');
    if (st && inp) st.textContent = 'Thanks — ' + inp.value.trim() + ' has been noted for our newsletter.';
    if (inp) inp.value = '';
});
document.querySelectorAll('.faq-panel .v2-prose button').forEach(btn => {
    btn.setAttribute('aria-expanded', 'false');
    btn.addEventListener('click', () => {
        const panel = btn.parentElement?.querySelector('[x-show]');
        if (!panel) return;
        const open = panel.classList.toggle('is-open');
        btn.setAttribute('aria-expanded', String(open));
    });
});
</script>
@include('partials.treatments-mega', ['part' => 'panel'])
</body>
</html>
