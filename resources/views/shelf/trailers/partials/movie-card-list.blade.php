@foreach($movies as $movie)
    @include('shelf.trailers.partials.movie-card', ['movie' => $movie])
@endforeach
