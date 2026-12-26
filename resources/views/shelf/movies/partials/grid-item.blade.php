@if($movie->boxset_children_count > 0)
<div class="contents" @include('shelf.movies.partials.boxset-toggle')>
@endif
<div class="group cursor-pointer"
    x-data="{ isWatched: {{ $movie->isWatchedBy(Auth::user()) ? 'true' : 'false' }} }"
    @movie-watched-updated.window="if($event.detail.movieId === {{ $movie->id }}) isWatched = $event.detail.watched"
    @click="fetchDetails({{ $movie->id }}, '{{ $movie->backdrop_url }}')">
    <div class="relative aspect-[2/3] rounded-3xl overflow-hidden glass border border-white/10 shadow-2xl transition-all duration-500 group-hover:scale-[1.05] group-hover:shadow-rose-500/30 group-hover:border-rose-500/50">
        <!-- Movie Cover Placeholder -->
        <div class="absolute inset-0 bg-gray-900 flex items-center justify-center">
            @if($movie->cover_url)
                <img src="{{ $movie->cover_url }}" alt="{{ $movie->title }}" class="w-full h-full object-cover transition-transform duration-1000 group-hover:scale-110">
                <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-black/20 to-transparent opacity-60 group-hover:opacity-40 transition-opacity"></div>
            @else
                <div class="w-full h-full bg-gradient-to-br from-gray-900 via-gray-800 to-gray-900 flex flex-col items-center justify-center p-4 text-center">
                    <i class="bi bi-film text-3xl text-white/15 mb-3"></i>
                    <span class="text-[11px] font-black text-white/50 uppercase tracking-tight leading-snug line-clamp-4">{{ $movie->title }}</span>
                    @if($movie->year)
                        <span class="text-[9px] text-white/25 font-bold mt-2">{{ $movie->year }}</span>
                    @endif
                </div>
            @endif
        </div>

        <!-- Watched Indicator (Top Left) -->
        <div class="absolute top-3 left-3 z-20 transition-all duration-300" x-show="isWatched" x-cloak>
            <div class="w-8 h-8 bg-rose-500/80 backdrop-blur-md rounded-full border border-white/20 shadow-lg flex items-center justify-center">
                <i class="bi bi-eye-fill text-white text-sm leading-none m-0 p-0"></i>
            </div>
        </div>

        <!-- Boxset Badge (Top Left, below Watched) -->
        @if($movie->boxset_children_count > 0)
        @php $inline = \App\Models\Setting::get('boxset_quick_view_style', 'inline') === 'inline'; @endphp
        <button type="button" class="absolute top-[3.75rem] left-3 z-30" title="{{ __('Show parts') }}" aria-label="{{ __('Show parts') }}"
             @if($inline) @click.stop="toggleParts()" :aria-expanded="partsOpen" aria-controls="boxset-parts-{{ $movie->id }}"
             @else @click.stop="$dispatch('open-boxset', { id: {{ $movie->id }}, title: '{{ addslashes($movie->title) }}' })" @endif>
            <span class="bg-indigo-600/90 hover:bg-indigo-500 backdrop-blur-md px-2 py-1 rounded-lg border border-white/20 flex items-center gap-1 shadow-xl transition-all duration-300 transform hover:scale-110">
                <i class="bi bi-collection-play-fill text-[11px] text-white"></i>
                <span class="text-[11px] font-black text-white">{{ $movie->boxset_children_count }}</span>
                @if($inline)<i class="bi bi-chevron-down text-[10px] text-white transition-transform" :class="partsOpen && 'rotate-180'"></i>@endif
            </span>
        </button>
        @endif

        <!-- Rating & Collection Badge -->
        <div class="absolute top-3 right-3 z-20 flex flex-col gap-2 transform translate-x-4 opacity-0 group-hover:translate-x-0 group-hover:opacity-100 transition-all duration-500">
            <div class="bg-rose-600 px-2 py-1 rounded-lg border border-white/20 flex items-center gap-1 shadow-xl">
                <i class="bi bi-star-fill text-[10px] text-yellow-400"></i>
                <span class="text-[11px] font-black text-white">{{ number_format($movie->rating ?? 0, 1) }}</span>
            </div>
        </div>

        <!-- Collection Type Badge (Bottom Left) -->
        <div class="absolute bottom-3 left-3 right-3 z-20 flex flex-wrap gap-1">
            <span class="text-[9px] font-black text-white/90 uppercase tracking-widest glass px-2 py-1 rounded-lg border border-white/10 shadow-lg">
                {{ $movie->collection_type }}
            </span>
            @include('shelf.movies.partials.collection-number', ['class' => 'text-[9px] font-black text-white/90 uppercase tracking-widest glass px-2 py-1 rounded-lg border border-white/10 shadow-lg'])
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

        <!-- Hover Play Icon -->
        <div class="absolute inset-0 flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity duration-500 bg-rose-500/10">
            <div class="w-12 h-12 bg-white/20 backdrop-blur-md rounded-full flex items-center justify-center text-white border border-white/30 transform scale-75 group-hover:scale-100 transition-transform duration-500">
                <i class="bi bi-plus-lg text-2xl"></i>
            </div>
        </div>
    </div>

    <!-- Content Below -->
    <div class="mt-4 px-1">
        <h3 class="text-[13px] font-black text-white leading-tight truncate group-hover:text-rose-400 transition-colors uppercase tracking-tight">
            {{ $movie->title }}
        </h3>
        <div class="flex items-center gap-2 mt-1 opacity-60 group-hover:opacity-100 transition-opacity">
            <span class="text-[10px] text-gray-400 font-bold italic">{{ $movie->year }}</span>
            <span class="w-1 h-1 bg-rose-500 rounded-full shadow-[0_0_8px_rgba(59,130,246,0.8)]"></span>
            <span class="text-[10px] text-gray-400 font-bold uppercase tracking-tighter">{{ $movie->genre }}</span>
        </div>
        @include('shelf.movies.partials.boxset-hits')
    </div>
</div>
@if($movie->boxset_children_count > 0)
    @include('shelf.movies.partials.boxset-parts')
</div>
@endif
