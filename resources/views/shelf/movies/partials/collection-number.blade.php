{{-- Sammlungsnummer, mit der man die Disc im Regal findet. Erwartet $movie und $class (Grundaussehen). --}}
@if($movie->collection_no)
    <span class="{{ $class }}" title="{{ __('Collection number') }}">#{{ $movie->collection_no }}</span>
@else
    <span class="{{ $class }} opacity-50" title="{{ __('Collection number') }}">{{ __('No number') }}</span>
@endif
