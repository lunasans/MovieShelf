@foreach ($movies as $movie)
    @include('shelf.movies.partials.streaming-grid-item', ['movie' => $movie])
@endforeach
