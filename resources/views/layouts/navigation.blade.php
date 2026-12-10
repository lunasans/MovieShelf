@php
    $siteTitle = \App\Models\Setting::get('site_title', 'MovieShelf');
    $homeLink = Route::has('dashboard') ? route('dashboard') : '/';

    // Serien-Menüpunkt nur zeigen, wenn Serien in der Sammlung sind (5 Min. gecacht)
    $hasSeries = false;
    if (Route::has('dashboard')) {
        $hasSeries = \Illuminate\Support\Facades\Cache::remember('nav_has_series', now()->addMinutes(5), function () {
            return \App\Models\Movie::where('in_collection', true)->where('tmdb_type', 'tv')->exists();
        });
    }
@endphp
<nav x-data="{ 
    open: false, 
    scrolled: window.pageYOffset > 20,
    layoutMode: '{{ optional(auth()->user())->layout ?? \App\Models\Setting::get("default_guest_layout", "classic") }}',
    activeMovieTitle: '',
    activeMovieCover: '',
    showMovieTitle: false,
    marqueeRunning: false,
    titleOverflows: false,
    checkTitleOverflow() {
        const box = this.$refs.navTitle;
        this.titleOverflows = !!box && box.scrollWidth - box.clientWidth > 4;
    },
    marqueeTimer: null,
    {{-- Lange Filmtitel im Header: nur mobil einmal durchlaufen lassen, dann wieder
         am Anfang stehen bleiben (rechts weich ausgeblendet); Antippen startet erneut. Respektiert "Bewegung reduzieren". --}}
    runMarquee() {
        const mobile = window.matchMedia('(max-width: 1023px)').matches;
        const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (!mobile || calm || this.marqueeRunning || !this.showMovieTitle) return;
        const box = this.$refs.navTitle;
        const dist = box.scrollWidth - box.clientWidth;
        if (dist <= 4) return;
        const secs = Math.max(2, dist / 50);
        this.marqueeRunning = true;
        this.$nextTick(() => {
            const text = this.$refs.navTitleText;
            text.style.transition = 'none';
            text.style.transform = 'translateX(0)';
            requestAnimationFrame(() => requestAnimationFrame(() => {
                text.style.transition = `transform ${secs}s linear`;
                text.style.transform = `translateX(-${dist}px)`;
            }));
            this.marqueeTimer = setTimeout(() => this.stopMarquee(), (secs + 1.5) * 1000);
        });
    },
    stopMarquee() {
        clearTimeout(this.marqueeTimer);
        const text = this.$refs.navTitleText;
        if (text) { text.style.transition = 'none'; text.style.transform = ''; }
        this.marqueeRunning = false;
    },
}"
x-init="window.addEventListener('scroll', () => { scrolled = window.pageYOffset > 20 });
        $watch('showMovieTitle', v => { if (v) { $nextTick(() => checkTitleOverflow()); setTimeout(() => runMarquee(), 1500); } else { stopMarquee(); } });
        window.addEventListener('resize', () => checkTitleOverflow());
        $watch('activeMovieTitle', () => { stopMarquee(); $nextTick(() => checkTitleOverflow()); })"
x-on:layout-change.window="if ($event.detail !== layoutMode) layoutMode = $event.detail"
x-on:set-active-movie.window="activeMovieTitle = $event.detail.title; activeMovieCover = $event.detail.cover"
x-on:toggle-movie-title.window="showMovieTitle = $event.detail.show"
class="z-50 px-4 py-4 sm:px-8 sm:py-6 transition-all duration-500 rounded-b-[2rem]"
:class="{
    'fixed top-0 left-0 right-0': layoutMode === 'streaming',
    'sticky top-0': layoutMode !== 'streaming',
    {{-- Eigener Hintergrund statt nur Blur: "glass-dark" gab es nie im CSS, die Leiste war
         beim Scrollen durchsichtig und der Inhalt lief sichtbar darunter durch. --}}
    'bg-(--ms-base)/95 border-b border-white/10 shadow-[0_20px_50px_-12px_rgba(0,0,0,0.5)] backdrop-blur-3xl': layoutMode !== 'streaming' || scrolled,
    'bg-gradient-to-b from-black/70 to-transparent border-transparent shadow-none': layoutMode === 'streaming' && !scrolled
}">
    {{-- Mobil Flex statt zwei gleich breiter Grid-Spalten: rechts liegen Sprache,
         Benutzer und Menue, die eine halbe Breite sprengen und sonst ueber das Logo laufen. --}}
    <div class="flex items-center justify-between gap-2 sm:gap-4 lg:grid lg:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] text-white">
        <!-- Logo Section (Left) -->
        {{-- flex-1: der Filmtitel liegt absolut darueber und braucht die freie Breite,
             sonst schneidet ihn der Kasten auf Logobreite ab. --}}
        <div class="min-w-0 flex-1 flex items-center">
            <div class="relative h-12 w-full overflow-hidden flex items-center px-2">
                <!-- Layer 1: Site Title -->
                <div class="transform transition-all duration-500 flex items-center gap-4"
                     :class="showMovieTitle ? '-translate-y-full opacity-0 scale-95' : 'translate-y-0 opacity-100 scale-100'">
                    <a href="{{ $homeLink }}" class="group flex items-center gap-4">
                        <x-application-logo class="h-10 w-auto group-hover:scale-110 transition-transform" />
                        <div>
                            <h2 class="text-xl font-black text-white uppercase tracking-tight leading-none group-hover:text-rose-400 transition-colors hidden sm:block">
                                {{ $siteTitle }}
                            </h2>
                            <p class="text-[10px] text-gray-500 uppercase font-bold tracking-[0.2em] mt-1 italic hidden sm:block">
                                {{ __('Media Library') }}
                            </p>
                        </div>
                    </a>
                </div>

                <!-- Layer 2: Movie Title -->
                <div class="absolute inset-0 flex items-center transform transition-all duration-700 delay-75"
                     :class="showMovieTitle ? 'translate-y-0 opacity-100 scale-100' : 'translate-y-full opacity-0 scale-90'"
                     x-cloak>
                    <div class="flex items-center gap-3 sm:gap-4 min-w-0">
                        <div class="w-9 h-12 rounded-lg overflow-hidden border border-white/20 shadow-2xl flex-shrink-0 bg-white/5 backdrop-blur-md">
                            <template x-if="activeMovieCover">
                                <img :src="activeMovieCover" alt="" class="w-full h-full object-cover">
                            </template>
                            <template x-if="!activeMovieCover">
                                <div class="w-full h-full flex items-center justify-center">
                                    <i class="bi bi-film text-white/20 text-xs"></i>
                                </div>
                            </template>
                        </div>
                        {{-- Zu lange Titel blenden rechts weich aus (fade-end) statt mit drei
                             Punkten - im Stand wie waehrend des Laufens, nichts springt um. --}}
                        <h2 x-ref="navTitle" @click="runMarquee()"
                            class="text-lg sm:text-xl md:text-2xl font-black text-white uppercase tracking-tight leading-none overflow-hidden whitespace-nowrap min-w-0 max-w-full italic py-1"
                            :class="titleOverflows ? 'fade-end' : ''">
                            <span x-ref="navTitleText" x-text="activeMovieTitle"
                                  class="inline-block pr-10 text-white will-change-transform"></span>
                        </h2>
                    </div>
                </div>
            </div>
        </div>

        <!-- Center Navigation (Desktop) -->
        <div class="hidden lg:flex items-center justify-center gap-2">
            @if(Route::has('dashboard'))
            <a href="{{ route('dashboard') }}"
                class="px-4 py-2 rounded-xl hover:bg-white/10 transition-colors flex items-center {{ request()->routeIs('dashboard') && request('media') !== 'tv' ? 'bg-white/10' : '' }}">
                <i class="bi bi-house-fill mr-2"></i> {{ __('Start') }}
            </a>
            @endif

            @if($hasSeries)
            <a href="{{ route('dashboard', ['media' => 'tv']) }}"
                class="px-4 py-2 rounded-xl hover:bg-white/10 transition-colors flex items-center {{ request('media') === 'tv' ? 'bg-white/10' : '' }}">
                <i class="bi bi-tv mr-2"></i> {{ __('Series') }}
            </a>
            @endif

            @if(Route::has('actors.index'))
            <a href="{{ route('actors.index') }}"
                class="px-4 py-2 rounded-xl hover:bg-white/10 transition-colors flex items-center {{ request()->routeIs('actors.index') ? 'bg-white/10' : '' }}">
                <i class="bi bi-people-fill mr-2"></i> {{ __('Actors') }}
            </a>
            @endif

            @if(Route::has('movies.trailers'))
            <a href="{{ route('movies.trailers') }}"
                class="px-4 py-2 rounded-xl hover:bg-white/10 transition-colors flex items-center {{ request()->routeIs('movies.trailers') ? 'bg-white/10' : '' }}">
                <i class="bi bi-play-circle mr-2"></i> {{ __('Trailers') }}
            </a>
            @endif

            @if(Route::has('dashboard'))
            <a href="{{ route('dashboard', ['stats' => 1]) }}"
                @click.prevent="if (window.location.pathname === '/' || window.location.pathname === '/dashboard') { $dispatch('stats-open') } else { window.location.href = $el.href }"
                class="px-4 py-2 rounded-xl hover:bg-white/10 transition-colors flex items-center {{ request()->routeIs('statistics') ? 'bg-white/10' : '' }}">
                <i class="bi bi-bar-chart-fill mr-2"></i> {{ __('Statistics') }}
            </a>
            @endif

            @auth
            @if(Route::has('lists.index'))
            <a href="{{ route('lists.index') }}"
                class="px-4 py-2 rounded-xl hover:bg-white/10 transition-colors flex items-center {{ request()->routeIs('lists.*') ? 'bg-white/10' : '' }}">
                <i class="bi bi-collection-fill mr-2"></i> {{ __('Lists') }}
            </a>
            @endif
            @endauth

        </div>

        <!-- Search & User Section (Right) -->
        <div class="flex items-center gap-4 shrink-0 lg:flex-1 justify-end">

            <div class="flex items-center gap-2 sm:gap-4">

                <!-- Language Switcher (mobil im Menue) -->
                @if(Route::has('lang.switch'))
                <div class="hidden sm:flex items-center gap-2 px-2 border-r border-white/10 mr-2">
                    <a href="{{ route('lang.switch', 'de') }}"
                       class="text-[10px] font-black transition-all {{ app()->getLocale() == 'de' ? 'text-rose-400 scale-110' : 'text-gray-500 hover:text-white' }}"
                       title="Deutsch">
                        DE
                    </a>
                    <span class="text-white/10 text-[10px]">|</span>
                    <a href="{{ route('lang.switch', 'en') }}"
                       class="text-[10px] font-black transition-all {{ app()->getLocale() == 'en' ? 'text-rose-400 scale-110' : 'text-gray-500 hover:text-white' }}"
                       title="English">
                        EN
                    </a>
                </div>
                @endif

                <!-- Auth Section -->
                @auth
                    <!-- User Dropdown (Desktop; mobil steht das Profilmenue im Burger-Menue) -->
                    @php
                        $isStreamingMode = (auth()->user()->layout ?? 'classic') === 'streaming';
                    @endphp
                    <div class="hidden lg:block">
                    <x-dropdown align="right" width="48" :content-classes="$isStreamingMode ? 'p-2 bg-gray-950/80 backdrop-blur-3xl border border-white/10 rounded-2xl shadow-2xl' : 'py-1 bg-white'">
                        <x-slot name="trigger">
                            <button class="flex items-center gap-3 px-4 py-2 bg-white/5 hover:bg-white/10 border border-white/10 rounded-2xl transition-all active:scale-95 group">
                                <div class="h-8 w-8 rounded-xl bg-rose-500/20 flex items-center justify-center group-hover:scale-110 transition-transform">
                                    <i class="bi bi-person-fill text-rose-400"></i>
                                </div>
                                <span class="text-xs font-black uppercase tracking-widest hidden sm:inline">{{ Auth::user()->name }}</span>
                                <i class="bi bi-chevron-down text-[10px] text-gray-500 group-hover:text-white transition-colors"></i>
                            </button>
                        </x-slot>

                        <x-slot name="content">
                            <div class="space-y-1">
                                @if(Route::has('profile.edit'))
                                <x-dropdown-link :href="route('profile.edit')" class="rounded-xl flex items-center gap-3">
                                    <i class="bi bi-person-badge text-sm opacity-50"></i> 
                                    <span>{{ __('Profile') }}</span>
                                </x-dropdown-link>
                                @endif

                                @if(auth()->user()?->is_admin && Route::has('admin.dashboard'))
                                <x-dropdown-link :href="route('admin.dashboard')" class="rounded-xl flex items-center gap-3">
                                    <i class="bi bi-speedometer2 text-sm opacity-50"></i>
                                    <span>{{ __('Admin Panel') }}</span>
                                </x-dropdown-link>
                                @endif

                                <div class="h-px bg-white/5 mx-2 my-1"></div>

                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <x-dropdown-link :href="route('logout')" class="rounded-xl text-red-500/70 hover:text-red-400 flex items-center gap-3"
                                            onclick="event.preventDefault(); this.closest('form').submit();">
                                        <i class="bi bi-box-arrow-right text-sm opacity-50"></i> 
                                        <span>{{ __('Log Out') }}</span>
                                    </x-dropdown-link>
                                </form>
                            </div>
                        </x-slot>
                    </x-dropdown>
                    </div>
                @else
                    <a href="{{ route('login') }}" class="flex items-center gap-2 px-6 py-2 bg-rose-600 hover:bg-rose-500 text-white rounded-xl transition-all font-bold text-sm shadow-lg shadow-rose-900/40">
                        <i class="bi bi-box-arrow-in-right"></i>
                        {{ __('Log in') }}
                    </a>
                @endauth

                <!-- Mobile Menu Toggle -->
                <button @click="open = ! open" class="lg:hidden p-2 hover:bg-white/10 rounded-xl transition-colors text-white" :aria-expanded="open" aria-label="{{ __('Menu') }}">
                    <i class="bi" :class="open ? 'bi-x-lg' : 'bi-list'"></i>
                </button>
            </div>
        </div>
    </div>

    <!-- Mobile Menu -->
    <div x-show="open" 
         x-cloak 
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 -translate-y-4"
         x-transition:enter-end="opacity-100 translate-y-0"
         class="lg:hidden mt-4 p-2 space-y-1 rounded-2xl border border-white/10 bg-(--ms-base)/95 backdrop-blur-2xl shadow-2xl max-h-[calc(100vh-6rem)] overflow-y-auto">
        
        @if(Route::has('dashboard'))
        <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard') && request('media') !== 'tv'" class="rounded-xl">
             {{ __('Start') }}
        </x-responsive-nav-link>
        @endif

        @if($hasSeries)
        <a href="{{ route('dashboard', ['media' => 'tv']) }}" class="block px-4 py-2 text-white hover:bg-white/10 rounded-xl transition-colors {{ request('media') === 'tv' ? 'bg-white/10' : '' }}">
            <i class="bi bi-tv mr-2"></i> {{ __('Series') }}
        </a>
        @endif

        @if(Route::has('actors.index'))
        <a href="{{ route('actors.index') }}" class="block px-4 py-2 text-white hover:bg-white/10 rounded-xl transition-colors {{ request()->routeIs('actors.index') ? 'bg-white/10' : '' }}">
            <i class="bi bi-people-fill mr-2"></i> {{ __('Actors') }}
        </a>
        @endif

        @if(Route::has('movies.trailers'))
        <a href="{{ route('movies.trailers') }}" class="block px-4 py-2 text-white hover:bg-white/10 rounded-xl transition-colors {{ request()->routeIs('movies.trailers') ? 'bg-white/10' : '' }}">
            <i class="bi bi-play-circle mr-2"></i> {{ __('Trailers') }}
        </a>
        @endif

        @if(Route::has('dashboard'))
        <a href="{{ route('dashboard', ['stats' => 1]) }}"
            @click.prevent="if (window.location.pathname === '/' || window.location.pathname === '/dashboard') { $dispatch('stats-open'); open = false } else { window.location.href = $el.href }"
            class="block px-4 py-2 text-white hover:bg-white/10 rounded-xl transition-colors {{ request()->routeIs('statistics') ? 'bg-white/10' : '' }}">
            <i class="bi bi-bar-chart-fill mr-2"></i> {{ __('Statistics') }}
        </a>
        @endif

        @auth
        @if(Route::has('lists.index'))
        <a href="{{ route('lists.index') }}" class="block px-4 py-2 text-white hover:bg-white/10 rounded-xl transition-colors {{ request()->routeIs('lists.*') ? 'bg-white/10' : '' }}">
            <i class="bi bi-collection-fill mr-2"></i> {{ __('Lists') }}
        </a>
        @endif

        {{-- Profilmenue: auf dem Handy hier statt als eigenes Dropdown im Header --}}
        <div class="mt-2 pt-2 border-t border-white/10 space-y-1">
            <div class="flex items-center gap-3 px-4 py-2">
                <div class="h-8 w-8 rounded-xl bg-rose-500/20 flex items-center justify-center shrink-0">
                    <i class="bi bi-person-fill text-rose-400"></i>
                </div>
                <span class="text-xs font-black uppercase tracking-widest text-white truncate">{{ Auth::user()->name }}</span>
            </div>

            @if(Route::has('profile.edit'))
            <a href="{{ route('profile.edit') }}" class="block px-4 py-2 text-white hover:bg-white/10 rounded-xl transition-colors {{ request()->routeIs('profile.*') ? 'bg-white/10' : '' }}">
                <i class="bi bi-person-badge mr-2"></i> {{ __('Profile') }}
            </a>
            @endif

            @if(auth()->user()?->is_admin && Route::has('admin.dashboard'))
            <a href="{{ route('admin.dashboard') }}" class="block px-4 py-2 text-white hover:bg-white/10 rounded-xl transition-colors">
                <i class="bi bi-speedometer2 mr-2"></i> {{ __('Admin Panel') }}
            </a>
            @endif

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="w-full text-left px-4 py-2 text-red-400 hover:bg-red-500/10 rounded-xl transition-colors">
                    <i class="bi bi-box-arrow-right mr-2"></i> {{ __('Log Out') }}
                </button>
            </form>
        </div>
        @endauth

        @if(Route::has('lang.switch'))
        <div class="sm:hidden flex items-center gap-3 px-4 py-2">
            <i class="bi bi-translate text-gray-500"></i>
            <a href="{{ route('lang.switch', 'de') }}" class="text-xs font-black {{ app()->getLocale() == 'de' ? 'text-rose-400' : 'text-gray-500' }}">DE</a>
            <span class="text-white/10 text-xs">|</span>
            <a href="{{ route('lang.switch', 'en') }}" class="text-xs font-black {{ app()->getLocale() == 'en' ? 'text-rose-400' : 'text-gray-500' }}">EN</a>
        </div>
        @endif

        <!-- Mobile Search -->
        @if(Route::has('dashboard'))
        <div class="pt-2 px-2">
            <form action="{{ $homeLink }}" method="GET" class="relative">
                <input type="text" name="q" value="{{ request('q') }}"
                    placeholder="{{ __('Search...') }}" title="{{ __('Search hint') }}"
                    class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-2 pl-10 pointer-coarse:pr-12 focus:ring-2 focus:ring-rose-500/50 text-sm transition-all text-white">
                <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-500"></i>
                @include('partials.barcode-button', ['class' => 'right-0'])
            </form>
        </div>
        @endif
    </div>
</nav>
