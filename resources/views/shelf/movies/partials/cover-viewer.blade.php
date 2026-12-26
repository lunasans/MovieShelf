{{--
    Cover in voller Groesse, mit Rueckseite. Oeffnet sich ueber das Ereignis
    "open-cover" ({ index: 0 } Vorderseite, 1 Rueckseite). Erwartet $movie.
    Antippen zoomt, Wischen oder Pfeiltasten wechseln die Seite.
--}}
@php
    $coverImages = collect([
        $movie->cover_url ? ['src' => $movie->cover_url, 'label' => __('Front cover')] : null,
        $movie->back_cover_url ? ['src' => $movie->back_cover_url, 'label' => __('Back cover')] : null,
    ])->filter()->values();
@endphp
@if($coverImages->isNotEmpty())
<div x-data="{
        open: false, index: 0, zoom: false, startX: null,
        images: @js($coverImages),
        show(index) { this.index = Math.min(Math.max(index, 0), this.images.length - 1); this.zoom = false; this.open = true; },
        step(delta) { if (this.images.length > 1) { this.index = (this.index + delta + this.images.length) % this.images.length; this.zoom = false; } },
        swipe(endX) { if (this.zoom || this.startX === null) return; const d = endX - this.startX; this.startX = null; if (Math.abs(d) > 50) this.step(d < 0 ? 1 : -1); }
     }"
     @open-cover.window="show($event.detail?.index ?? 0)"
     @keydown.escape.window="open = false"
     @keydown.arrow-right.window="open && step(1)"
     @keydown.arrow-left.window="open && step(-1)">
    <template x-teleport="body">
        <div x-show="open" x-cloak x-transition.opacity role="dialog" aria-modal="true" :aria-label="images[index].label"
             {{-- Inline: das helle Design hellt bg-black auf --}}
             class="fixed inset-0 z-[300] flex flex-col" style="background: rgba(0, 0, 0, 0.95)"
             @touchstart.passive="startX = $event.touches.length === 1 ? $event.touches[0].clientX : null"
             @touchend.passive="swipe($event.changedTouches[0].clientX)">
            <div class="flex items-center justify-between gap-3 p-3 shrink-0" style="padding-top: max(0.75rem, env(safe-area-inset-top))">
                <div class="flex gap-2">
                    <template x-for="(image, i) in images" :key="i">
                        <button type="button" @click="index = i; zoom = false" x-text="image.label"
                                class="px-3 py-2 rounded-xl text-xs font-black uppercase tracking-widest transition-colors"
                                style="color: #fff !important"
                                :class="index === i ? 'bg-rose-600' : 'bg-white/10 hover:bg-white/20'"></button>
                    </template>
                </div>
                <button type="button" @click="open = false" aria-label="{{ __('Close') }}" style="color: #fff !important"
                        class="w-11 h-11 rounded-full bg-white/10 hover:bg-white/20 flex items-center justify-center shrink-0">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
            <div class="relative flex-1 min-h-0 overflow-auto" :class="zoom ? '' : 'flex items-center justify-center p-3'" @click.self="open = false">
                <img :src="images[index].src" :alt="images[index].label" @click="zoom = !zoom"
                     :class="zoom ? 'max-w-none w-[200%] lg:w-auto cursor-zoom-out' : 'max-w-full max-h-full object-contain rounded-xl cursor-zoom-in'">
            </div>
            <template x-if="images.length > 1">
                <div class="hidden sm:flex absolute inset-y-0 inset-x-3 items-center justify-between pointer-events-none">
                    <button type="button" @click="step(-1)" aria-label="{{ __('Previous') }}" style="color: #fff !important" class="pointer-events-auto w-12 h-12 rounded-full bg-white/10 hover:bg-white/20 flex items-center justify-center"><i class="bi bi-chevron-left"></i></button>
                    <button type="button" @click="step(1)" aria-label="{{ __('Next') }}" style="color: #fff !important" class="pointer-events-auto w-12 h-12 rounded-full bg-white/10 hover:bg-white/20 flex items-center justify-center"><i class="bi bi-chevron-right"></i></button>
                </div>
            </template>
        </div>
    </template>
</div>
@endif
