@if($movie->boxset_children_count > 0)
<div class="contents" @include('shelf.movies.partials.boxset-toggle')>
@endif
<div @click="window.location.href = '{{ route('movies.show', $movie) }}'" 
     class="aspect-[2/3] relative rounded-[2rem] overflow-hidden glass-streaming border border-white/10 group cursor-pointer hover:border-rose-500/50 hover:scale-105 transition-all duration-500 shadow-2xl">
    @if($movie->cover_url)
    <img src="{{ $movie->cover_url }}" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-700">
    @else
    <div class="w-full h-full bg-gradient-to-br from-gray-900 via-gray-800 to-gray-900 flex flex-col items-center justify-center p-4 text-center">
        <i class="bi bi-film text-3xl text-white/15 mb-3"></i>
        <span class="text-[11px] font-black text-white/50 uppercase tracking-tight leading-snug line-clamp-4">{{ $movie->title }}</span>
        @if($movie->year)
            <span class="text-[9px] text-white/25 font-bold mt-2">{{ $movie->year }}</span>
        @endif
    </div>
    @endif
    {{-- Permanent subtle bottom shadow for legibility on light covers --}}
    <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-black/20 to-transparent opacity-60 transition-opacity duration-500 group-hover:opacity-0"></div>
    {{-- Hover gradient --}}
    <div class="absolute inset-0 bg-gradient-to-t from-black via-black/40 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-500"></div>
    @if($movie->boxset_children_count > 0)
    @php $inline = \App\Models\Setting::get('boxset_quick_view_style', 'inline') === 'inline'; @endphp
    <button type="button" class="absolute top-3 left-3 z-30" title="{{ __('Show parts') }}" aria-label="{{ __('Show parts') }}"
         @if($inline) @click.stop="toggleParts()" :aria-expanded="partsOpen" aria-controls="boxset-parts-{{ $movie->id }}"
         @else @click.stop="$dispatch('open-boxset', { id: {{ $movie->id }}, title: '{{ addslashes($movie->title) }}' })" @endif>
        <span class="bg-indigo-600/90 hover:bg-indigo-500 backdrop-blur-md px-2 py-1 rounded-lg border border-white/20 flex items-center gap-1 shadow-xl transition-all duration-300 transform hover:scale-110">
            <i class="bi bi-collection-play-fill text-[11px] text-white"></i>
            <span class="text-[11px] font-black text-white">{{ $movie->boxset_children_count }}</span>
            @if($inline)<i class="bi bi-chevron-down text-[10px] text-white transition-transform" :class="partsOpen && 'rotate-180'"></i>@endif
        </span>
    </button>
    @endif
    <div class="absolute top-12 left-3 right-3 z-30">
        @include('shelf.movies.partials.boxset-hits')
    </div>
    <!-- Media Tag Banderole (Top Right Corner) -->
    @if($movie->tag)
    @php
        $tagMap = [
            'DVD'       => ['label' => 'DVD',     'bg' => 'bg-orange-800/80'],
            'BluRay'    => ['label' => 'Blu-ray', 'bg' => 'bg-rose-800/80'],
            '4K'        => ['label' => '4K UHD',  'bg' => 'bg-cyan-800/80'],
            'Streaming' => ['label' => 'Stream',  'bg' => 'bg-emerald-800/80'],
            'Digital'   => ['label' => 'Digital', 'bg' => 'bg-violet-800/80'],
            'VHS'       => ['label' => 'VHS',     'bg' => 'bg-stone-600/80'],
            'Leihe'     => ['label' => 'Leihe',   'bg' => 'bg-amber-800/80'],
        ];
        $tag = $tagMap[$movie->tag] ?? ['label' => $movie->tag, 'bg' => 'bg-black/50'];
    @endphp
    <div class="absolute top-[22px] -right-[55px] z-20 w-[180px] py-[5px] {{ $tag['bg'] }} rotate-45 text-center shadow-lg pointer-events-none">
        <span class="text-[9px] font-black text-white uppercase tracking-widest drop-shadow-sm">{{ $tag['label'] }}</span>
    </div>
    @endif
    <div class="absolute bottom-0 left-0 right-0 p-5 translate-y-4 group-hover:translate-y-0 transition-transform duration-500 text-center">
         <div class="mb-1.5">
             @include('shelf.movies.partials.collection-number', ['class' => 'inline-block text-[9px] font-black text-white uppercase tracking-widest bg-black/50 px-2 py-0.5 rounded-md border border-white/10'])
         </div>
         <h4 class="text-[10px] font-black text-white uppercase tracking-wider mb-2 drop-shadow-[0_2px_4px_rgba(0,0,0,0.8)] truncate">{{ $movie->title }}</h4>
         <div class="flex items-center justify-center gap-2 opacity-0 group-hover:opacity-100 transition-opacity duration-500 delay-100">
             <span class="text-[8px] font-black text-rose-400 uppercase tracking-widest">{{ $movie->year }}</span>
             <div class="h-1 w-1 bg-white/20 rounded-full"></div>
             <span class="text-[8px] font-black text-white/40 uppercase tracking-widest">{{ $movie->collection_type }}</span>
         </div>
    </div>
</div>
@if($movie->boxset_children_count > 0)
    @include('shelf.movies.partials.boxset-parts')
</div>
@endif
