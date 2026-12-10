{{--
    Hinweis an einem Box-Set, wie viele seiner Teile zur Suche passen.
    Erwartet $movie und den Alpine-Stand aus boxset-toggle; $list fuer die Listenansicht.
--}}
@if($count = count($movie->boxset_hits ?? []))
@php $inline = ($list ?? false) || \App\Models\Setting::get('boxset_quick_view_style', 'inline') === 'inline'; @endphp
{{-- Das helle Design faerbt text-white dunkel, auf Indigo unlesbar --}}
<button type="button" style="color: #fff !important" class="mt-2 bg-indigo-600/90 hover:bg-indigo-500 px-2 py-1 rounded-lg text-[10px] font-bold text-white text-left leading-snug transition-colors"
    @if($inline) @click.stop="toggleParts()" :aria-expanded="partsOpen" aria-controls="boxset-parts-{{ $movie->id }}"
    @else @click.stop="$dispatch('open-boxset', { id: {{ $movie->id }}, title: '{{ addslashes($movie->title) }}' })" @endif>
    {{ trans_choice(':count match in this box set|:count matches in this box set', $count, ['count' => $count]) }}
</button>
@endif
