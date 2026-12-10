{{-- Studio-Filter fuer die Filterleisten (classic + streaming). Erwartet $studios. --}}
@if(($studios ?? collect())->isNotEmpty())
    <div style="display:flex;flex-direction:column;gap:0.375rem;">
        <label for="filter-studio" class="text-[9px] font-black text-white/30 uppercase tracking-widest px-1">Studio</label>
        <select id="filter-studio" name="studio" class="w-full bg-white/5 border {{ request('studio') ? 'border-rose-500/50 text-white' : 'border-white/10 text-gray-400' }} rounded-xl py-2 px-3 text-xs focus:outline-none focus:border-rose-500/50 appearance-none cursor-pointer truncate">
            <option value="">Alle</option>
            @foreach($studios as $studio)
                <option value="{{ $studio }}" @selected(request('studio') === $studio) class="bg-zinc-900 text-white">{{ $studio }}</option>
            @endforeach
            {{-- Per Link (Studio-Chip) gewaehltes Studio, das nicht in der Liste steht --}}
            @if(request('studio') && ! $studios->contains(request('studio')))
                <option value="{{ request('studio') }}" selected class="bg-zinc-900 text-white">{{ request('studio') }}</option>
            @endif
        </select>
    </div>
@endif
