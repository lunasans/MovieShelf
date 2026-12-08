{{--
    Crew aus dem DVD-Profiler-Import, nach Abteilung. Standardmaessig
    eingeklappt - bei manchen Filmen sind es ueber hundert Namen.

    Erwartet: $movie
    Optional: $wrapperClass, $columns (Grid-Spalten ab sm)
--}}
@php
    $crew = \App\Support\ProfilerLabels::crew($movie->profiler_details['crew'] ?? null);
    $count = collect($crew)->flatten(1)->count();
@endphp

@if($count > 0)
    <details class="group {{ $wrapperClass ?? '' }}">
        <summary class="flex items-center gap-3 cursor-pointer select-none list-none [&::-webkit-details-marker]:hidden">
            <h4 class="text-[10px] font-black uppercase tracking-[0.2em] text-rose-500">Crew</h4>
            <span class="text-[10px] font-bold uppercase tracking-widest text-white/40">{{ $count }} {{ $count === 1 ? 'Person' : 'Personen' }}</span>
            <i class="bi bi-chevron-down text-white/40 text-xs transition-transform group-open:rotate-180"></i>
        </summary>

        <div class="mt-4 grid grid-cols-1 {{ $columns ?? 'sm:grid-cols-2' }} gap-x-8 gap-y-6 text-left">
            @foreach($crew as $department => $people)
                <section class="min-w-0">
                    <h5 class="text-[10px] font-bold uppercase tracking-widest text-white/40 mb-2">{{ $department }}</h5>
                    <ul class="space-y-1.5 text-sm">
                        @php $group = null; @endphp
                        @foreach($people as $person)
                            @if($person['group'] !== $group)
                                @php $group = $person['group']; @endphp
                                @if($group)
                                    <li class="pt-1 text-[10px] font-bold uppercase tracking-widest text-white/30">{{ $group }}</li>
                                @endif
                            @endif
                            <li class="min-w-0 break-words">
                                <span class="font-bold text-white">{{ $person['name'] }}</span>
                                @if($person['job'] && $person['job'] !== $department)
                                    <span class="text-white/50">· {{ $person['job'] }}</span>
                                @endif
                                @if($person['credited_as'] && $person['credited_as'] !== $person['name'])
                                    <span class="text-white/40 italic">(als {{ $person['credited_as'] }})</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
    </details>
@endif
