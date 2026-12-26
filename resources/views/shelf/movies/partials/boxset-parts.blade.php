{{--
    Ausgeklappte Teile eines Box-Sets. Steht als eigene Zeile hinter der Kachel
    (col-span-full), nie in ihr, damit die Kacheln ihre Groesse behalten.
    Erwartet $movie und den Alpine-Stand aus boxset-toggle; $list fuer die Listenansicht.
--}}
<div x-show="partsOpen" x-cloak id="boxset-parts-{{ $movie->id }}"
     class="col-span-full min-w-0 {{ ($list ?? false) ? 'ml-4 sm:ml-12 pl-3 sm:pl-4 border-l-2 border-indigo-500/40' : 'p-4 rounded-3xl bg-white/5 border border-indigo-500/30' }}">
    @unless($list ?? false)
        <div class="flex items-center justify-between gap-3 mb-3 px-2">
            <span class="min-w-0 truncate text-xs font-black text-white uppercase tracking-wider">{{ $movie->title }}</span>
            <button type="button" @click.stop="partsOpen = false" class="shrink-0 w-8 h-8 rounded-full bg-white/5 hover:bg-white/10 text-white flex items-center justify-center" aria-label="{{ __('Close') }}">
                <i class="bi bi-x-lg text-xs"></i>
            </button>
        </div>
    @endunless

    <div class="grid gap-2 {{ ($list ?? false) ? 'grid-cols-1' : 'grid-cols-1 sm:grid-cols-[repeat(auto-fill,minmax(15rem,1fr))]' }}">
        <div x-show="!parts" class="p-3 text-xs text-gray-500 font-bold">{{ __('Loading...') }}</div>
        <template x-for="part in parts ?? []" :key="part.id">
            <a :href="part.details_url" @click="if (layoutMode === 'classic') { $event.preventDefault(); fetchDetails(part.id); }"
               class="group/part flex items-center gap-3 min-w-0 p-2 rounded-2xl bg-white/5 border hover:border-indigo-500/40 hover:bg-white/10 transition-colors"
               :class="hits.includes(part.id) ? 'border-indigo-500' : 'border-white/5'">
                <span class="shrink-0 w-10 h-14 rounded-lg overflow-hidden bg-gray-900 border border-white/10 flex items-center justify-center">
                    <template x-if="part.cover_url"><img :src="part.cover_url" alt="" loading="lazy" class="w-full h-full object-cover"></template>
                    <template x-if="!part.cover_url"><i class="bi bi-film text-white/20"></i></template>
                </span>
                <span class="min-w-0 flex-1">
                    <span x-show="part.label" class="block text-[10px] font-black text-indigo-400 uppercase tracking-widest truncate" x-text="part.label"></span>
                    <span class="block text-xs font-bold text-white truncate" x-text="part.title" :title="part.title"></span>
                    <span class="block text-[10px] text-gray-500 font-bold" x-text="[part.year, part.number && ('#' + part.number)].filter(Boolean).join(' · ')"></span>
                </span>
                <i x-show="part.watched" class="bi bi-eye-fill text-rose-400 text-xs shrink-0 mr-1"></i>
            </a>
        </template>
    </div>
</div>
