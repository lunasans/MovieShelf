{{-- Filterleiste der Filmverwaltung. Erwartet $options und $active aus MovieFilter. --}}
@php
    $field = fn (string $name) => 'w-full bg-white/5 border '.(isset($active[$name]) ? 'border-rose-500/50 text-white' : 'border-white/10 text-gray-400').' rounded-xl py-2 px-3 text-xs focus:outline-none focus:border-rose-500/50';
    $label = 'block text-[9px] font-black text-white/30 uppercase tracking-widest px-1 mb-1.5';
@endphp
<form action="{{ route('admin.movies.index') }}" method="GET" aria-label="Filter"
      class="w-full glass border {{ $active ? 'border-rose-500/30' : 'border-white/10' }} no-spinner rounded-2xl p-4 grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4 items-end">
    @foreach(['q', 'filter'] as $name)
        @if(is_string(request($name)) && request($name) !== '')
            <input type="hidden" name="{{ $name }}" value="{{ request($name) }}">
        @endif
    @endforeach

    @foreach(['type' => 'Typ', 'genre' => 'Genre', 'medium' => 'Medium', 'studio' => 'Studio', 'box' => 'Box-Sets'] as $name => $title)
        <div class="min-w-0">
            <label for="filter-{{ $name }}" class="{{ $label }}">{{ $title }}</label>
            <select id="filter-{{ $name }}" name="{{ $name }}" class="{{ $field($name) }} cursor-pointer truncate">
                <option value="" class="bg-zinc-900 text-white">Alle</option>
                @foreach($options[$name] as $value => $text)
                    <option value="{{ $value }}" @selected(($active[$name] ?? '') === (string) $value) class="bg-zinc-900 text-white">{{ $text }}</option>
                @endforeach
            </select>
        </div>
    @endforeach

    <div class="min-w-0">
        <span class="{{ $label }}">Jahr</span>
        <div class="flex items-center gap-2">
            <input type="number" name="year_from" value="{{ $active['year_from'] ?? '' }}" placeholder="von" aria-label="Jahr von" class="{{ $field('year_from') }}">
            <span class="text-gray-600 text-xs shrink-0">–</span>
            <input type="number" name="year_to" value="{{ $active['year_to'] ?? '' }}" placeholder="bis" aria-label="Jahr bis" class="{{ $field('year_to') }}">
        </div>
    </div>

    <div>
        <button type="submit" class="px-5 py-2 bg-rose-600 hover:bg-rose-500 text-white text-xs font-black uppercase tracking-widest rounded-xl transition-all flex items-center gap-2">
            <i class="bi bi-funnel"></i> Filtern
        </button>
    </div>
</form>
