{{--
    Sammlungsangaben eines Films in beschrifteten Gruppen: Film, Ausgabe,
    Bild & Ton, Extras, Kauf, Im Regal, Produktion, Persönlich. Leere Felder
    und leere Gruppen fallen weg. Wird von beiden Detailansichten genutzt.
    Die Crew steht im eigenen Partial crew.

    Erwartet: $movie (mit geladenen studios)
    Optional: $wrapperClass (Abstand/Trennlinie, nur wenn es etwas zu zeigen gibt),
              $columns (Grid-Spalten ab sm)
--}}
@php
    $conditionLabels = ['new' => 'Neu', 'like_new' => 'Wie neu', 'good' => 'Gut', 'acceptable' => 'Akzeptabel', 'damaged' => 'Beschädigt'];
    $mediaLabels = ['DVD' => 'DVD', 'BluRay' => 'Blu-ray', '4K' => '4K UHD', 'HD-DVD' => 'HD DVD'];

    $price = $movie->formattedPurchasePrice();
    $srp = $movie->formattedSrp();
    $priceText = $price && $srp ? $price.' (UVP '.$srp.')' : ($price ?: ($srp ? 'UVP '.$srp : null));

    $d = $movie->profiler_details ?? [];
    // Namen von Privatpersonen (Geschenk, Verleih, Ereignisse) und die
    // eigenen Notizen nur fuer angemeldete Nutzer.
    $private = auth()->check();

    // Jede Zeile: [Beschriftung, Wert, optional Link-Ziel, optional Art]
    // Art: 'external' (Link), 'studios', 'mono', 'lines' (Liste, je Zeile),
    //      'text' (mehrzeilig), 'tags', 'links'
    $groups = [
        'Film' => [
            ['Originaltitel', $movie->original_title],
            ['Produktionsländer', \App\Support\ProfilerLabels::countries($movie->countries)],
        ],
        'Ausgabe' => [
            ['Edition', $movie->edition],
            ['Medium · Hülle', collect([$mediaLabels[$movie->tag] ?? $movie->tag, $movie->case_type])->filter()->join(' · ')],
            ['Region', $movie->region_code],
            ['Erschienen', $movie->release_date?->format('d.m.Y')],
            ['Discs', \App\Support\ProfilerLabels::discs($d['discs'] ?? null), null, 'lines'],
            ['UPC / EAN', $movie->upc, null, 'mono'],
        ],
        'Bild & Ton' => [
            ['Bild', \App\Support\ProfilerLabels::video($d['video'] ?? null)],
            ['Ton', \App\Support\ProfilerLabels::audio($d['audio'] ?? null), null, 'lines'],
            ['Untertitel', \App\Support\ProfilerLabels::subtitles($d['subtitles'] ?? null)],
        ],
        'Extras' => [
            ['Bonusmaterial', \App\Support\ProfilerLabels::features($d['features'] ?? null), null, 'lines'],
            ['Easter Eggs', $d['easter_eggs'] ?? null, null, 'text'],
        ],
        'Kauf' => [
            ['Gekauft am', $movie->purchase_date?->format('d.m.Y')],
            ['Bei', $movie->purchase_place, $movie->purchasePlaceLink(), 'external'],
            ['Preis', $priceText],
            [$movie->gift_from ? 'Geschenk von' : 'Geschenk', $private && $movie->received_as_gift ? ($movie->gift_from ?: 'Ja') : null],
        ],
        'Im Regal' => [
            ['Standort', $movie->disc_location],
            ['Zustand', $movie->condition ? ($conditionLabels[$movie->condition] ?? $movie->condition) : null],
            ['Verliehen', $private ? \App\Support\ProfilerLabels::loan($d['loan'] ?? null) : null],
        ],
        'Produktion' => [
            ['Studios', $movie->studios->isNotEmpty() ? $movie->studios : null, null, 'studios'],
            ['Label', $movie->media_company],
        ],
        'Persönlich' => [
            ['Bewertung', \App\Support\ProfilerLabels::review($d['review'] ?? null)],
            ['Tags', $d['tags'] ?? null, null, 'tags'],
            ['Notizen', $private ? $movie->notes : null, null, 'text'],
            ['Verlauf', $private ? \App\Support\ProfilerLabels::events($d['events'] ?? null) : null, null, 'lines'],
            ['Links', $d['links'] ?? null, null, 'links'],
        ],
    ];

    $groups = collect($groups)
        ->map(fn ($rows) => array_values(array_filter($rows, fn ($row) => filled($row[1]))))
        ->filter();
@endphp

@if($groups->isNotEmpty())
    <div class="{{ $wrapperClass ?? '' }}">
    <div class="collection-facts grid grid-cols-1 {{ $columns ?? 'sm:grid-cols-2' }} gap-x-8 gap-y-6 text-left">
        @foreach($groups as $heading => $rows)
            <section>
                <h4 class="text-[10px] font-black uppercase tracking-[0.2em] text-rose-500 mb-3">{{ $heading }}</h4>
                <dl class="space-y-2.5">
                    @foreach($rows as $row)
                        @php
                            [$label, $value, $href, $kind] = $row + [null, null, null, null];
                        @endphp
                        <div class="min-w-0">
                            <dt class="text-[10px] font-bold uppercase tracking-widest text-white/40">{{ $label }}</dt>
                            <dd class="text-sm font-bold text-white break-words {{ $kind === 'mono' ? 'font-mono' : '' }}">
                                @if($kind === 'studios')
                                    {{-- Klick filtert die Sammlung nach diesem Studio --}}
                                    @foreach($value as $studio)
                                        <a href="{{ route('dashboard', ['studio' => $studio->name]) }}" @click.stop
                                           class="hover:text-rose-400 underline decoration-white/20 underline-offset-4 transition-colors">{{ $studio->name }}</a>@if(! $loop->last)<span class="text-white/40">, </span>@endif
                                    @endforeach
                                @elseif($kind === 'lines')
                                    @foreach($value as $line)
                                        <span class="block">{{ $line }}</span>
                                    @endforeach
                                @elseif($kind === 'text')
                                    <span class="block whitespace-pre-line font-medium text-white/80">{{ $value }}</span>
                                @elseif($kind === 'tags')
                                    <span class="flex flex-wrap gap-1.5 pt-0.5">
                                        @foreach($value as $tag)
                                            <span class="px-2 py-0.5 rounded-md bg-white/5 border border-white/10 text-xs">{{ $tag }}</span>
                                        @endforeach
                                    </span>
                                @elseif($kind === 'links')
                                    @foreach($value as $link)
                                        <a href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer nofollow" @click.stop
                                           class="block hover:text-rose-400 transition-colors">{{ $link['description'] ?? parse_url($link['url'], PHP_URL_HOST) }} <i class="bi bi-box-arrow-up-right text-white/40 text-xs"></i></a>
                                    @endforeach
                                @elseif($href)
                                    <a href="{{ $href }}" target="_blank" rel="noopener noreferrer nofollow" @click.stop
                                       class="hover:text-rose-400 transition-colors">{{ $value }} <i class="bi bi-box-arrow-up-right text-white/40 text-xs"></i></a>
                                @else
                                    {{ $value }}
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endforeach
    </div>
    </div>
@endif
