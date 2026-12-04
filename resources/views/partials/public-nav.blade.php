<!-- Navigation -->
<nav class="fixed top-0 left-0 right-0 z-50 bg-white/80 backdrop-blur-lg border-b border-gray-100" x-data="{ megaOpen: false, mobileOpen: false }">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between h-16">
            <div class="flex items-center">
                <a href="/" class="flex items-center">
                    <img src="/images/zapmed-logo.png" alt="Zapmed - Online Doctor-Guided Medical Treatments South Africa" class="h-8 w-auto">
                </a>
            </div>
            <div class="hidden md:flex items-center space-x-8">
                <a href="/" class="relative text-sm font-medium text-gray-600 hover:text-gray-900 transition-colors pb-1 group">Home<span class="absolute bottom-0 left-0 w-0 h-0.5 bg-zapmed-600 group-hover:w-full transition-all duration-300"></span></a>
                <!-- All Treatments Mega Menu Trigger -->
                <button
                    @mouseenter="megaOpen = true"
                    @click="megaOpen = !megaOpen"
                    @keydown.escape.window="megaOpen = false"
                    :aria-expanded="megaOpen.toString()"
                    class="relative text-sm font-medium text-gray-600 hover:text-gray-900 transition-colors flex items-center gap-1 pb-1 group">
                    Treatments
                    <svg class="w-4 h-4 transition-transform" :class="megaOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    <span class="absolute bottom-0 left-0 w-0 h-0.5 bg-zapmed-600 group-hover:w-full transition-all duration-300"></span>
                </button>
                <a href="/#how-it-works" class="relative text-sm font-medium text-gray-600 hover:text-gray-900 transition-colors pb-1 group">How It Works<span class="absolute bottom-0 left-0 w-0 h-0.5 bg-zapmed-600 group-hover:w-full transition-all duration-300"></span></a>
                <a href="/#membership" class="relative text-sm font-medium text-gray-600 hover:text-gray-900 transition-colors pb-1 group">Pricing<span class="absolute bottom-0 left-0 w-0 h-0.5 bg-zapmed-600 group-hover:w-full transition-all duration-300"></span></a>
                <a href="/#care-team" class="relative text-sm font-medium text-gray-600 hover:text-gray-900 transition-colors pb-1 group">Our Doctors<span class="absolute bottom-0 left-0 w-0 h-0.5 bg-zapmed-600 group-hover:w-full transition-all duration-300"></span></a>
                <a href="{{ route('help') }}" class="relative text-sm font-medium text-gray-600 hover:text-gray-900 transition-colors pb-1 group">FAQ<span class="absolute bottom-0 left-0 w-0 h-0.5 bg-zapmed-600 group-hover:w-full transition-all duration-300"></span></a>
                <a href="{{ route('blog') }}" class="relative text-sm font-medium text-gray-600 hover:text-gray-900 transition-colors pb-1 group">Blog<span class="absolute bottom-0 left-0 w-0 h-0.5 bg-zapmed-600 group-hover:w-full transition-all duration-300"></span></a>
            </div>
            <div class="flex items-center space-x-4">
                @auth
                    <!-- Authenticated User Avatar Dropdown -->
                    <div class="relative" x-data="{ userMenuOpen: false }">
                        <button @click="userMenuOpen = !userMenuOpen" class="flex items-center space-x-2 focus:outline-none">
                            @if(auth()->user()->avatar_url)
                                <img src="{{ auth()->user()->avatar_url }}" alt="{{ auth()->user()->name }}" class="w-9 h-9 rounded-full object-cover border-2 border-gray-200 hover:border-zapmed-500 transition-colors">
                            @else
                                <div class="w-9 h-9 rounded-full bg-zapmed-600 flex items-center justify-center text-white text-sm font-semibold shadow-sm hover:bg-zapmed-700 transition-colors">
                                    {{ auth()->user()->initials }}
                                </div>
                            @endif
                            <span class="hidden md:block text-sm font-medium text-gray-700">{{ auth()->user()->first_name ?? auth()->user()->name }}</span>
                            <svg class="hidden md:block w-4 h-4 text-gray-400 transition-transform" :class="userMenuOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                        </button>

                        <!-- Dropdown Menu -->
                        <div x-show="userMenuOpen"
                             x-transition:enter="transition ease-out duration-150"
                             x-transition:enter-start="opacity-0 scale-95"
                             x-transition:enter-end="opacity-100 scale-100"
                             x-transition:leave="transition ease-in duration-100"
                             x-transition:leave-start="opacity-100 scale-100"
                             x-transition:leave-end="opacity-0 scale-95"
                             @click.outside="userMenuOpen = false"
                             x-cloak
                             class="absolute right-0 mt-2 w-56 bg-white rounded-xl shadow-lg border border-gray-100 py-2 z-50">

                            <!-- User info header -->
                            <div class="px-4 py-2 border-b border-gray-100">
                                <p class="text-sm font-semibold text-gray-900">{{ auth()->user()->first_name ?? auth()->user()->name }} {{ auth()->user()->last_name ?? '' }}</p>
                                <p class="text-xs text-gray-500">{{ auth()->user()->email }}</p>
                            </div>

                            <!-- Role-based menu items -->
                            <div class="py-1">
                                @if(auth()->user()->role === 'admin')
                                    <a href="{{ route('admin.dashboard') }}" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 hover:text-zapmed-600 transition-colors">
                                        <svg class="w-4 h-4 mr-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                                        Dashboard
                                    </a>
                                    <a href="{{ route('admin.users') }}" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 hover:text-zapmed-600 transition-colors">
                                        <svg class="w-4 h-4 mr-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                                        User Management
                                    </a>
                                    <a href="{{ route('admin.appointments') }}" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 hover:text-zapmed-600 transition-colors">
                                        <svg class="w-4 h-4 mr-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                        Appointments
                                    </a>
                                    <a href="{{ route('admin.analytics') }}" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 hover:text-zapmed-600 transition-colors">
                                        <svg class="w-4 h-4 mr-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                                        Analytics
                                    </a>
                                @elseif(auth()->user()->role === 'doctor')
                                    <a href="{{ route('doctor.dashboard') }}" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 hover:text-zapmed-600 transition-colors">
                                        <svg class="w-4 h-4 mr-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                                        Dashboard
                                    </a>
                                    <a href="{{ route('doctor.patients') }}" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 hover:text-zapmed-600 transition-colors">
                                        <svg class="w-4 h-4 mr-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                                        My Patients
                                    </a>
                                    <a href="{{ route('doctor.prescriptions') }}" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 hover:text-zapmed-600 transition-colors">
                                        <svg class="w-4 h-4 mr-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                        Prescriptions
                                    </a>
                                    <a href="{{ route('doctor.messages') }}" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 hover:text-zapmed-600 transition-colors">
                                        <svg class="w-4 h-4 mr-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/></svg>
                                        Messages
                                    </a>
                                @else
                                    <a href="{{ route('dashboard') }}" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 hover:text-zapmed-600 transition-colors">
                                        <svg class="w-4 h-4 mr-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                                        Dashboard
                                    </a>
                                    <a href="{{ route('patient.appointments') }}" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 hover:text-zapmed-600 transition-colors">
                                        <svg class="w-4 h-4 mr-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                        My Appointments
                                    </a>
                                    <a href="{{ route('patient.prescriptions') }}" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 hover:text-zapmed-600 transition-colors">
                                        <svg class="w-4 h-4 mr-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                        My Prescriptions
                                    </a>
                                    <a href="{{ route('patient.subscription') }}" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 hover:text-zapmed-600 transition-colors">
                                        <svg class="w-4 h-4 mr-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                                        My Subscription
                                    </a>
                                    <a href="{{ route('patient.progress') }}" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 hover:text-zapmed-600 transition-colors">
                                        <svg class="w-4 h-4 mr-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
                                        My Progress
                                    </a>
                                @endif
                            </div>

                            <!-- Profile & Logout -->
                            <div class="border-t border-gray-100 py-1">
                                <a href="{{ route('profile') }}" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 hover:text-zapmed-600 transition-colors">
                                    <svg class="w-4 h-4 mr-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                    My Profile
                                </a>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="flex items-center w-full px-4 py-2 text-sm text-red-600 hover:bg-red-50 transition-colors">
                                        <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                                        Log Out
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                @else
                    <a href="{{ route('login') }}" class="hidden sm:inline-block text-sm font-medium text-gray-600 hover:text-zapmed-700 border border-zapmed-600 px-4 py-2 rounded-lg transition-colors">Log in</a>
                    <a href="{{ route('register') }}" class="bg-brand hover:bg-brand-hover text-white px-4 py-2 rounded-lg text-sm font-semibold transition-colors shadow-sm">
                        Start Assessment
                    </a>
                @endauth
                <!-- Mobile menu button -->
                <button @click="mobileOpen = !mobileOpen" class="md:hidden inline-flex items-center justify-center p-2 rounded-md text-gray-600 hover:text-gray-900 hover:bg-gray-100">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path x-show="!mobileOpen" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                        <path x-show="mobileOpen" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Editorial V2 Mega Menu Dropdown (Desktop) -->
    @php
        $megaCategories = [
            [
                'name' => 'Weight loss',
                'desc' => 'Doctor-guided medical weight loss',
                'href' => '/weight-loss',
                'img'  => '/images/mega-menu/weight-loss.webp',
                'accent' => '#2E767F',
            ],
            [
                'name' => "Women's health",
                'desc' => 'Birth control, menopause & intimate care',
                'href' => '/womens-health',
                'img'  => '/images/mega-menu/womens-health.webp',
                'accent' => '#6F998E',
            ],
            [
                'name' => "Men's health",
                'desc' => 'Confidence, vitality & discreet support',
                'href' => '/mens-health',
                'img'  => '/images/mega-menu/mens-health.webp',
                'accent' => '#617D8D',
            ],
            [
                'name' => 'Sexual health',
                'desc' => 'Private STI & intimate care',
                'href' => '/sexual-health',
                'img'  => '/images/mega-menu/sexual-health.webp',
                'accent' => '#2E767F',
            ],
            [
                'name' => 'Skincare',
                'desc' => 'Prescription skincare, tailored to you',
                'href' => '/skincare',
                'img'  => '/images/mega-menu/skincare.webp',
                'accent' => '#6F998E',
            ],
            [
                'name' => 'Hair loss',
                'desc' => 'Clinically proven regrowth plans',
                'href' => '/hair-loss',
                'img'  => '/images/mega-menu/hair-loss.webp',
                'accent' => '#617D8D',
            ],
            [
                'name' => 'General health',
                'desc' => 'Everyday online GP consultations',
                'href' => '/general-health',
                'img'  => '/images/mega-menu/general-health.webp',
                'accent' => '#2E767F',
            ],
        ];
    @endphp
    <style>
        .zm-mega-panel {
            background: #FFFFFF;
            border-top: 1px solid rgba(32, 62, 62, 0.07);
            border-bottom: 1px solid rgba(32, 62, 62, 0.09);
            box-shadow: 0 24px 54px rgba(32, 62, 62, 0.10);
            font-family: 'Manrope', -apple-system, BlinkMacSystemFont, sans-serif;
        }
        .zm-mega-inner {
            max-width: 1240px;
            margin: 0 auto;
            padding: 28px 32px 32px;
            display: grid;
            grid-template-columns: minmax(0, 1.85fr) minmax(270px, 0.85fr);
            gap: 28px;
            align-items: stretch;
        }
        .zm-mega-eyebrow {
            font-size: 10.5px;
            font-weight: 700;
            letter-spacing: 0.16em;
            text-transform: uppercase;
            color: #2E767F;
            margin: 0 0 14px;
        }
        .zm-mega-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }
        .zm-mega-tile {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 11px 14px;
            border-radius: 16px;
            background: #FFFFFF;
            border: 1px solid rgba(32, 62, 62, 0.09);
            text-decoration: none;
            transition: background-color 0.18s ease, border-color 0.18s ease;
        }
        .zm-mega-tile:hover {
            background: #F4F0E7;
            border-color: rgba(46, 118, 127, 0.34);
        }
        .zm-mega-thumb {
            position: relative;
            width: 48px;
            height: 48px;
            border-radius: 12px;
            overflow: hidden;
            flex-shrink: 0;
            border-bottom: 3px solid var(--zm-accent, #2E767F);
            background: #F4F0E7;
        }
        .zm-mega-thumb img {
            width: 48px;
            height: 48px;
            object-fit: cover;
            display: block;
        }
        .zm-mega-text {
            min-width: 0;
            flex: 1;
        }
        .zm-mega-title {
            display: block;
            font-size: 14.5px;
            font-weight: 600;
            color: #203E3E;
            line-height: 1.25;
            margin-bottom: 2px;
        }
        .zm-mega-desc {
            display: block;
            font-size: 12.5px;
            color: #526E60;
            line-height: 1.35;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .zm-mega-arrow {
            width: 26px;
            height: 26px;
            border-radius: 50%;
            background: #F4F0E7;
            color: #203E3E;
            display: grid;
            place-items: center;
            font-size: 12px;
            flex-shrink: 0;
            transition: background-color 0.18s ease, color 0.18s ease;
        }
        .zm-mega-tile:hover .zm-mega-arrow {
            background: #203E3E;
            color: #FFFFFF;
        }
        .zm-mega-tile-accent {
            background: #203E3E;
            border-color: #203E3E;
        }
        .zm-mega-tile-accent:hover {
            background: #2E767F;
            border-color: #2E767F;
        }
        .zm-mega-tile-accent .zm-mega-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.12);
            color: #F4F0E7;
            display: grid;
            place-items: center;
            flex-shrink: 0;
        }
        .zm-mega-tile-accent .zm-mega-title { color: #FFFFFF; }
        .zm-mega-tile-accent .zm-mega-desc { color: rgba(244, 240, 231, 0.78); }
        .zm-mega-tile-accent .zm-mega-arrow {
            background: rgba(255, 255, 255, 0.16);
            color: #FFFFFF;
        }
        .zm-mega-tile-accent:hover .zm-mega-arrow {
            background: #FFFFFF;
            color: #203E3E;
        }
        .zm-mega-aside {
            background: #F4F0E7;
            border-radius: 20px;
            padding: 22px 24px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            border: 1px solid rgba(32, 62, 62, 0.06);
        }
        .zm-mega-aside h3 {
            font-size: 21px;
            font-weight: 500;
            line-height: 1.22;
            letter-spacing: -0.025em;
            color: #203E3E;
            margin: 0 0 14px;
        }
        .zm-mega-aside h3 em {
            font-family: 'Prata', Georgia, serif;
            font-style: normal;
            font-weight: 400;
            font-size: 0.88em;
            color: #2E767F;
        }
        .zm-mega-points {
            list-style: none;
            padding: 0;
            margin: 0 0 18px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .zm-mega-points li {
            display: flex;
            align-items: flex-start;
            gap: 9px;
            font-size: 12.5px;
            line-height: 1.45;
            color: #526E60;
        }
        .zm-mega-points li strong {
            display: block;
            color: #203E3E;
            font-weight: 600;
        }
        .zm-mega-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #2E767F;
            margin-top: 6px;
            flex-shrink: 0;
        }
        .zm-mega-aside-actions {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding-top: 14px;
            border-top: 1px solid rgba(32, 62, 62, 0.10);
        }
        .zm-mega-cta {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 9px 16px;
            border-radius: 999px;
            background: #203E3E;
            color: #FFFFFF;
            font-size: 12.5px;
            font-weight: 600;
            text-decoration: none;
            transition: background-color 0.18s ease;
        }
        .zm-mega-cta:hover { background: #2E767F; }
        .zm-mega-sublink {
            font-size: 12.5px;
            font-weight: 600;
            color: #2E767F;
            text-decoration: none;
        }
        .zm-mega-sublink:hover { color: #203E3E; text-decoration: underline; }
    </style>
    <div
        x-show="megaOpen"
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        @mouseleave="megaOpen = false"
        @click.outside="megaOpen = false"
        x-cloak
        class="hidden md:block absolute top-full left-0 right-0 zm-mega-panel"
    >
        <div class="zm-mega-inner">
            <div>
                <p class="zm-mega-eyebrow">Explore Care</p>
                <div class="zm-mega-grid">
                    @foreach($megaCategories as $cat)
                        <a href="{{ $cat['href'] }}" class="zm-mega-tile" style="--zm-accent: {{ $cat['accent'] }};">
                            <span class="zm-mega-thumb">
                                <img src="{{ $cat['img'] }}" alt="{{ $cat['name'] }}" width="48" height="48" decoding="async">
                            </span>
                            <span class="zm-mega-text">
                                <span class="zm-mega-title">{{ $cat['name'] }}</span>
                                <span class="zm-mega-desc">{{ $cat['desc'] }}</span>
                            </span>
                            <span class="zm-mega-arrow" aria-hidden="true">&rarr;</span>
                        </a>
                    @endforeach
                    <a href="/start/gp-consult" class="zm-mega-tile zm-mega-tile-accent">
                        <span class="zm-mega-icon" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 0 1 5 0c0 1.5-2.5 2-2.5 3.5"/><circle cx="12" cy="17" r=".6" fill="currentColor"/></svg>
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
                        <li>
                            <span class="zm-mega-dot" aria-hidden="true"></span>
                            <span><strong>HPCSA-registered SA doctors</strong>Private online consultations, no waiting rooms.</span>
                        </li>
                        <li>
                            <span class="zm-mega-dot" aria-hidden="true"></span>
                            <span><strong>Discreet nationwide delivery</strong>Plain packaging delivered straight to your door.</span>
                        </li>
                        <li>
                            <span class="zm-mega-dot" aria-hidden="true"></span>
                            <span><strong>Care plans from R349/mo</strong>Or book a once-off consultation with no lock-in.</span>
                        </li>
                    </ul>
                </div>
                <div class="zm-mega-aside-actions">
                    <a href="/#membership" class="zm-mega-cta">View care plans &rarr;</a>
                    <a href="/#care-team" class="zm-mega-sublink">Meet our doctors</a>
                </div>
            </aside>
        </div>
    </div>

    <!-- Mobile Menu -->
    <div x-show="mobileOpen" x-transition x-cloak class="md:hidden bg-white border-b border-gray-200 shadow-lg max-h-[80vh] overflow-y-auto">
        <div class="px-4 py-4 space-y-4">
            <a href="/" class="block text-sm font-medium text-gray-600 hover:text-gray-900">Home</a>
            <a href="/#how-it-works" class="block text-sm font-medium text-gray-600 hover:text-gray-900">How It Works</a>
            <a href="/#membership" class="block text-sm font-medium text-gray-600 hover:text-gray-900">Pricing</a>
            <a href="/#care-team" class="block text-sm font-medium text-gray-600 hover:text-gray-900">Our Doctors</a>
            <a href="{{ route('faq') }}" class="block text-sm font-medium text-gray-600 hover:text-gray-900">FAQ</a>
            <a href="{{ route('blog') }}" class="block text-sm font-medium text-gray-600 hover:text-gray-900">Blog</a>
            <div class="border-t border-gray-100 pt-4">
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-3">Treatments</p>
                <div class="space-y-1.5">
                    @foreach($megaCategories as $cat)
                        <a href="{{ $cat['href'] }}" class="flex items-center gap-3 py-1.5 text-sm font-medium text-gray-800 hover:text-zapmed-600">
                            <img src="{{ $cat['img'] }}" alt="{{ $cat['name'] }}" width="32" height="32" class="w-8 h-8 rounded-lg object-cover flex-shrink-0" decoding="async">
                            <span>{{ $cat['name'] }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</nav>
