{{-- Altersfreigabe: FSK als Logo, alles andere als Schild ("PG-13 · USA"). Erwartet $movie, optional $size. --}}
@if($movie->ageRatingText())
    <span class="px-3 py-1 rounded-lg border border-white/30 bg-white/5 text-white text-xs font-black tracking-wider whitespace-nowrap" title="Altersfreigabe">{{ $movie->ageRatingText() }}</span>
@elseif($movie->rating_age !== null)
    <img src="{{ asset('img/fsk/fsk-'.$movie->rating_age.'.svg') }}" alt="FSK {{ $movie->rating_age }}" class="{{ $size ?? 'h-8' }} w-auto drop-shadow-md">
@endif
