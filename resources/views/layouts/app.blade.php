@php
    $isAuthPage = request()->routeIs('login', 'two-factor.login');
    $isStreaming = $isAuthPage || ((request()->routeIs('dashboard', 'movies.show', 'actors.show', 'actors.index', 'movies.trailers', 'profile.edit', 'statistics', 'impressum', 'lists.*')) && (optional(auth()->user())->layout ?? \App\Models\Setting::get('default_guest_layout', 'classic')) === 'streaming');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" 
      class="{{ $isStreaming ? 'dark' : '' }}"
      data-theme="{{ $isStreaming ? 'dark' : session('theme', \App\Models\Setting::get('theme', 'light')) }}" 
      style="background-color: var(--ms-base);">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="referrer" content="no-referrer-when-downgrade">
        <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
        <link rel="icon" type="image/png" href="{{ asset('img/logo/logo_small.png') }}">

        <title>{{ \App\Models\Setting::get('site_title', config('app.name', 'MovieShelf')) }}</title>

        <!-- Assets: Fonts, Icons, Chart.js selbst gehostet (kein CDN, DSGVO) -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])

        <style>
            [x-cloak] { display: none !important; }
        </style>
    </head>
    <body class="font-sans antialiased text-white min-h-screen relative" 
          style="background: var(--gradient-bg); background-attachment: fixed;"
          x-data="{
            bg1: '',
            bg2: '',
            activeBg: 1,
            init() {
                window.addEventListener('change-background', (e) => {
                    const url = e.detail;
                    if (this.activeBg === 1) {
                        this.bg2 = url;
                        this.activeBg = 2;
                    } else {
                        this.bg1 = url;
                        this.activeBg = 1;
                    }
                });
            }
          }">
        
        <!-- Dynamic Background Layers -->
        <div class="fixed inset-0 z-0 overflow-hidden pointer-events-none" x-show="bg1 || bg2" x-transition.opacity.duration.1000ms>
            <!-- Layer 1 -->
            <div class="absolute inset-0 transition-opacity duration-1000 ease-in-out" 
                 :class="activeBg === 1 ? 'opacity-40' : 'opacity-0'" 
                 :style="'background-image: url(' + bg1 + '); background-size: cover; background-position: center;'">
            </div>
            <!-- Layer 2 -->
            <div class="absolute inset-0 transition-opacity duration-1000 ease-in-out" 
                 :class="activeBg === 2 ? 'opacity-40' : 'opacity-0'" 
                 :style="'background-image: url(' + bg2 + '); background-size: cover; background-position: center;'">
            </div>
            
            <!-- Glassmorphism Overlay -->
            <div class="absolute inset-0 bg-gray-950/40 backdrop-blur-[100px]"></div>
            
            <!-- Dark Vignette -->
            <div class="absolute inset-0 bg-gradient-to-t from-(--ms-base) via-transparent to-(--ms-base)/50"></div>
        </div>

        <div class="{{ $isStreaming ? 'relative z-10' : 'px-4 pb-12 sm:px-6 lg:px-8 relative z-10' }}">
            @include('layouts.navigation')

            <!-- Page Content -->
            @php
                $hasHero = request()->routeIs('dashboard', 'movies.show', 'actors.show');
                $mainClasses = $isStreaming 
                    ? ($hasHero ? 'mt-0' : 'pt-32') 
                    : 'mt-8';
            @endphp
            <main class="{{ $mainClasses }}">
                {{ $slot }}
            </main>

            <x-footer :is-streaming="$isStreaming" />
        </div>

        @if(!$isStreaming)
            <x-theme-switcher />
        @endif

        {{-- Akzent-Helfer (folgen der Theme-Farbe --accent-primary), u.a. für den Serien-Fortschritt --}}
        <style>
            .accent-fill { background-color: var(--accent-primary) !important; }
            .accent-text { color: var(--accent-primary) !important; }
            .accent-border { border-color: var(--accent-primary) !important; }
            .accent-soft-bg { background-color: color-mix(in srgb, var(--accent-primary) 18%, transparent) !important; }
            .accent-soft-border { border-color: color-mix(in srgb, var(--accent-primary) 45%, transparent) !important; }
        </style>

        {{-- Episoden-Tracking (Serien): global registriert, damit auch AJAX-eingefügte Detailansichten funktionieren --}}
        <script>
            document.addEventListener('alpine:init', () => {
                Alpine.data('episodeTracker', (watched, order, nextId, canTrack) => ({
                    activeSeason: null,
                    watched: watched || [],
                    order: order || [],
                    nextId: nextId,
                    canTrack: canTrack,
                    isWatched(id) { return this.watched.includes(id); },
                    isNext(id) { return id === this.nextId; },
                    seasonWatched(ids) { return ids.filter(i => this.watched.includes(i)).length; },
                    recomputeNext() { this.nextId = this.order.find(i => !this.watched.includes(i)) ?? null; },
                    async toggleEp(id) {
                        if (!this.canTrack) { window.location.href = '{{ route('login') }}'; return; }
                        try {
                            const r = await fetch(`/episodes/${id}/watched`, { method: 'POST', headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' } });
                            const d = await r.json();
                            if (d.watched) { if (!this.watched.includes(id)) this.watched.push(id); }
                            else { this.watched = this.watched.filter(i => i !== id); }
                            this.recomputeNext();
                        } catch (e) { console.error('toggle episode failed', e); }
                    },
                    async toggleSeason(sid, ids) {
                        if (!this.canTrack) { window.location.href = '{{ route('login') }}'; return; }
                        const allWatched = ids.every(i => this.watched.includes(i));
                        try {
                            const r = await fetch(`/seasons/${sid}/watched`, { method: 'POST', headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify({ watched: !allWatched }) });
                            const d = await r.json();
                            if (d.watched) { ids.forEach(i => { if (!this.watched.includes(i)) this.watched.push(i); }); }
                            else { this.watched = this.watched.filter(i => !ids.includes(i)); }
                            this.recomputeNext();
                        } catch (e) { console.error('toggle season failed', e); }
                    }
                }));
            });
        </script>

        @stack('scripts')

        @if(\App\Models\Setting::get('cookie_banner_enabled', '1') == '1')
            @include('tenant.partials.cookie-banner')
        @endif
        @stack('modals')
    </body>
</html>