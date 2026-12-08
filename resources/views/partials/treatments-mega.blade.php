{{--
    The home page "Treatments" mega menu for the static treatment pages and show.blade.php, which do not load
    Tailwind or Alpine. Same categories (config/mega_menu.php) and same panel styles (partials/mega-menu-css) as the
    home page, driven by a few lines of plain JavaScript.

    Usage:  @include('partials.treatments-mega', ['part' => 'trigger'])   inside the page <nav>, after "Home"
            @include('partials.treatments-mega', ['part' => 'panel'])     once, just before </body>
--}}
@php $megaCategories = config('mega_menu.categories'); @endphp

@if(($part ?? 'trigger') === 'trigger')
    {{-- An <a> so each page's own "nav a" styling applies. Without JavaScript it simply goes to the home page. --}}
    <a href="/" class="zmx-trigger" data-zmx-trigger role="button" aria-haspopup="true" aria-expanded="false" aria-controls="zmx-panel">Treatments <svg class="zmx-caret" width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></a>
@else
    @include('partials.mega-menu-css')
    <style>
        .zmx-caret{display:inline-block;margin-left:4px;vertical-align:middle;transition:transform .15s ease}
        .zmx-trigger[aria-expanded="true"] .zmx-caret{transform:rotate(180deg)}
        #zmx-panel{position:fixed;left:0;right:0;top:64px;z-index:9999;max-height:calc(100vh - 80px);overflow-y:auto;opacity:0;visibility:hidden;transform:translateY(-4px);transition:opacity .15s ease,transform .15s ease,visibility .15s}
        #zmx-panel.is-open{opacity:1;visibility:visible;transform:none}
        /* page stylesheets set their own link colours and sizes; the ID keeps the menu looking like the home page */
        #zmx-panel a{text-decoration:none}
        #zmx-panel a.zm-mega-cta{color:#fff;font-size:12.5px;font-weight:600;background:#203E3E}
        #zmx-panel a.zm-mega-cta:hover{background:#2E767F}
        #zmx-panel a.zm-mega-sublink{color:#2E767F;font-size:12.5px;font-weight:600}
        #zmx-panel a.zm-mega-sublink:hover{color:#203E3E;text-decoration:underline}
        #zmx-panel .zm-mega-title{color:#203E3E}#zmx-panel .zm-mega-tile-accent .zm-mega-title{color:#fff}
        #zmx-panel .zm-mega-desc{color:#526E60}#zmx-panel .zm-mega-tile-accent .zm-mega-desc{color:rgba(244,240,231,.78)}
        @media (max-width: 860px){#zmx-panel .zm-mega-inner{grid-template-columns:1fr;padding:18px}#zmx-panel .zm-mega-grid{grid-template-columns:1fr}#zmx-panel .zm-mega-aside{display:none}}
    </style>
    <div id="zmx-panel" class="zm-mega-panel" role="region" aria-label="Treatments">
        <div class="zm-mega-inner">
            <div>
                <p class="zm-mega-eyebrow">Explore Care</p>
                <div class="zm-mega-grid">
                    @foreach($megaCategories as $cat)
                        <a href="{{ $cat['href'] }}" class="zm-mega-tile" style="--zm-accent: {{ $cat['accent'] }};">
                            <span class="zm-mega-thumb"><img src="{{ $cat['img'] }}" alt="{{ $cat['name'] }}" width="48" height="48" decoding="async" loading="lazy"></span>
                            <span class="zm-mega-text">
                                <span class="zm-mega-title">{{ $cat['name'] }}</span>
                                <span class="zm-mega-desc">{{ $cat['desc'] }}</span>
                            </span>
                            <span class="zm-mega-arrow" aria-hidden="true">&rarr;</span>
                        </a>
                    @endforeach
                    <a href="/start/gp-consult" class="zm-mega-tile zm-mega-tile-accent">
                        <span class="zm-mega-icon" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 0 1 5 0c0 1.7-2.5 2-2.5 3.5M12 17h.01"/></svg>
                        </span>
                        <span class="zm-mega-text">
                            <span class="zm-mega-title">Not sure where to start?</span>
                            <span class="zm-mega-desc">Take a quick guided assessment</span>
                        </span>
                        <span class="zm-mega-arrow" aria-hidden="true">&rarr;</span>
                    </a>
                </div>
            </div>
            <aside class="zm-mega-aside">
                <div>
                    <p class="zm-mega-eyebrow">How ZapMed Works</p>
                    <h3>Doctor-led care,<br><em>delivered discreetly.</em></h3>
                    <ul class="zm-mega-points">
                        <li><span class="zm-mega-dot" aria-hidden="true"></span><span><strong>HPCSA-registered SA doctors</strong>Private online consultations, no waiting rooms.</span></li>
                        <li><span class="zm-mega-dot" aria-hidden="true"></span><span><strong>Discreet nationwide delivery</strong>Plain packaging delivered straight to your door.</span></li>
                        <li><span class="zm-mega-dot" aria-hidden="true"></span><span><strong>Care plans from R349/mo</strong>Or book a once-off consultation with no lock-in.</span></li>
                    </ul>
                </div>
                <div class="zm-mega-aside-actions">
                    <a href="/#membership" class="zm-mega-cta">View care plans &rarr;</a>
                    <a href="/#care-team" class="zm-mega-sublink">Meet our doctors</a>
                </div>
            </aside>
        </div>
    </div>
    <script>
    (function () {
        var panel = document.getElementById('zmx-panel');
        var trigger = document.querySelector('[data-zmx-trigger]');
        if (!panel || !trigger) { return; }
        var timer = null;

        function place() {
            var header = trigger.closest('header') || document.querySelector('header');
            panel.style.top = (header ? Math.round(header.getBoundingClientRect().bottom) : 64) + 'px';
        }
        function open() {
            clearTimeout(timer);
            place();
            panel.classList.add('is-open');
            trigger.setAttribute('aria-expanded', 'true');
        }
        function close() {
            clearTimeout(timer);
            panel.classList.remove('is-open');
            trigger.setAttribute('aria-expanded', 'false');
        }
        function closeSoon() { clearTimeout(timer); timer = setTimeout(close, 160); }

        trigger.addEventListener('mouseenter', open);
        trigger.addEventListener('mouseleave', closeSoon);
        panel.addEventListener('mouseenter', function () { clearTimeout(timer); });
        panel.addEventListener('mouseleave', closeSoon);
        trigger.addEventListener('click', function (e) {
            e.preventDefault();
            panel.classList.contains('is-open') ? close() : open();
        });
        trigger.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown') { e.preventDefault(); open(); var first = panel.querySelector('a'); if (first) { first.focus(); } }
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { close(); } });
        document.addEventListener('click', function (e) { if (!panel.contains(e.target) && !trigger.contains(e.target)) { close(); } });
        window.addEventListener('scroll', function () { if (panel.classList.contains('is-open')) { place(); } }, { passive: true });
        window.addEventListener('resize', close);
    })();
    </script>
@endif
