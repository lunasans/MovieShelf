{{--
    Sammlungsangaben eines Films in vier beschrifteten Gruppen:
    Ausgabe, Kauf, Im Regal, Produktion. Leere Felder und leere Gruppen
    fallen weg. Wird von beiden Detailansichten genutzt.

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

    // Jede Zeile: [Beschriftung, Text, optional Link-Ziel, optional 'external' | 'studios']
    $groups = [
        'Ausgabe' => [
            ['Edition', $movie->edition],
            ['Medium · Hülle', collect([$mediaLabels[$movie->tag] ?? $movie->tag, $movie->case_type])->filter()->join(' · ')],
            ['Region', $movie->region_code],
            ['Zählt als', $movie->count_as > 1 ? $movie->count_as.' Titel' : null],
            ['UPC / EAN', $movie->upc, null, 'mono'],
        ],
        'Kauf' => [
            ['Gekauft am', $movie->purchase_date?->format('d.m.Y')],
            ['Bei', $movie->purchase_place, $movie->purchasePlaceLink(), 'external'],
            ['Preis', $priceText],
            // Der Name gehoert einer Privatperson: nur fuer angemeldete Nutzer.
            [$movie->gift_from ? 'Geschenk von' : 'Geschenk', auth()->check() && $movie->received_as_gift ? ($movie->gift_from ?: 'Ja') : null],
        ],
        'Im Regal' => [
            ['Standort', $movie->disc_location],
            ['Zustand', $movie->condition ? ($conditionLabels[$movie->condition] ?? $movie->condition) : null],
        ],
        'Produktion' => [
            ['Studios', $movie->studios->isNotEmpty() ? $movie->studios : null, null, 'studios'],
            ['Label', $movie->media_company],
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
