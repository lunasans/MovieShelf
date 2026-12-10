<?php

namespace Tests\Feature;

use App\Models\Movie;
use App\Models\User;
use App\Services\TmdbImportService;
use App\Services\TmdbService;
use App\Support\AgeRating;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AgeRatingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    private function profiler(string $locality, string $rating, string $age): array
    {
        return array_values(AgeRating::fromProfiler(simplexml_load_string(
            "<DVD><ID_LocalityDesc>{$locality}</ID_LocalityDesc><Rating>{$rating}</Rating><RatingAge>{$age}</RatingAge></DVD>"
        )));
    }

    private function tmdb(array $movie, array $tv = []): ?array
    {
        $rating = AgeRating::fromTmdb([
            'release_dates' => ['results' => collect($movie)->map(fn ($c, $iso) => ['iso_3166_1' => $iso, 'release_dates' => [['certification' => ''], ['certification' => $c]]])->values()->all()],
            'content_ratings' => ['results' => collect($tv)->map(fn ($c, $iso) => ['iso_3166_1' => $iso, 'rating' => $c])->values()->all()],
        ]);

        return $rating === null ? null : array_values($rating);
    }

    private function import(string $inner): Movie
    {
        Storage::fake('local');
        $xml = '<?xml version="1.0" encoding="UTF-8"?><Collection><DVD><ID>123.1</ID><CollectionNumber>1</CollectionNumber><Title>Alien</Title>'.$inner.'</DVD></Collection>';
        $this->actingAs($this->admin)->post('/admin/import', ['xml_file' => UploadedFile::fake()->createWithContent('c.xml', $xml)]);

        return Movie::where('dvdprofiler_id', '123.1')->firstOrFail();
    }

    private function rating(Movie $movie): array
    {
        $movie = $movie->fresh();

        return [$movie->rating_age, $movie->rating_label, $movie->rating_country];
    }

    public function test_profiler_ratings()
    {
        $this->assertSame([16, null, null], $this->profiler('Germany', 'FSK-16', '16'));
        $this->assertSame([12, null, null], $this->profiler('Austria', 'FSK-12', '12'));
        $this->assertSame([13, 'PG-13', 'US'], $this->profiler('United States', 'PG-13', '13'));
        $this->assertSame([15, '15', 'GB'], $this->profiler('United Kingdom', '15', '15'));
        $this->assertSame([null, null, null], $this->profiler('United States', 'NR', '0'));
        $this->assertSame([null, 'X', null], $this->profiler('Atlantis', 'X', '-1'));
        // Aeltere Exporte ohne Bezeichnung
        $this->assertSame([16, null, null], $this->profiler('', '', '16'));
    }

    public function test_tmdb_prefers_german_then_neighbours()
    {
        $this->assertSame([16, null, null], $this->tmdb(['US' => 'R', 'DE' => '16']));
        $this->assertSame([14, '14+', 'AT'], $this->tmdb(['US' => 'R', 'AT' => '14+']));
        $this->assertSame([17, 'R', 'US'], $this->tmdb(['GB' => '18', 'US' => 'R']));
        $this->assertSame([12, '12A', 'GB'], $this->tmdb(['GB' => '12A', 'US' => 'NR']));
        $this->assertSame([17, 'TV-MA', 'US'], $this->tmdb([], ['US' => 'TV-MA']));
        $this->assertSame([18, null, null], $this->tmdb(['DE' => 'Keine Jugendfreigabe']));
        $this->assertSame([0, null, null], $this->tmdb(['DE' => 'o.Al.']));
        $this->assertNull($this->tmdb(['FR' => 'TP']));
    }

    public function test_import_keeps_the_original_rating()
    {
        $movie = $this->import('<ID_LocalityDesc>United States</ID_LocalityDesc><Rating>PG-13</Rating><RatingAge>13</RatingAge>');

        $this->assertSame([13, 'PG-13', 'US'], $this->rating($movie));

        foreach (['classic', 'streaming'] as $layout) {
            $this->admin->update(['layout' => $layout]);
            $this->get(route('movies.show', $movie))->assertOk()->assertSee('PG-13 · USA')->assertDontSee('img/fsk/');
        }
    }

    public function test_import_does_not_mix_ratings_on_tmdb_movies()
    {
        $movie = Movie::factory()->create(['dvdprofiler_id' => '123.1', 'tmdb_id' => 348, 'rating_age' => 16]);

        $this->import('<ID_LocalityDesc>United States</ID_LocalityDesc><Rating>R</Rating><RatingAge>17</RatingAge>');

        $this->assertSame([16, null, null], $this->rating($movie));
    }

    public function test_fsk_shows_the_logo()
    {
        $movie = Movie::factory()->create(['rating_age' => 16, 'in_collection' => true]);

        $this->actingAs($this->admin)->get(route('movies.show', $movie))->assertSee('img/fsk/fsk-16.svg');
    }

    public function test_tmdb_update_without_rating_keeps_the_stored_one()
    {
        $tmdb = $this->mock(TmdbService::class);
        $tmdb->shouldReceive('getMovieDetails')->andReturn(['title' => 'Alien', 'genres' => [], 'credits' => ['cast' => []]]);
        $movie = Movie::factory()->create(['tmdb_id' => 348, 'tmdb_type' => 'movie', 'rating_age' => 15, 'rating_label' => '15', 'rating_country' => 'GB']);

        (new TmdbImportService($tmdb))->bulkUpdate($movie);

        $this->assertSame([15, '15', 'GB'], $this->rating($movie));
    }

    public function test_statistics_count_fsk_and_foreign_ratings()
    {
        foreach ([[16, null, null], [13, 'PG-13', 'US'], [18, '18', 'GB']] as [$age, $label, $country]) {
            Movie::factory()->create(['rating_age' => $age, 'rating_label' => $label, 'rating_country' => $country, 'in_collection' => true, 'is_deleted' => false, 'collection_type' => 'Film']);
        }

        Sanctum::actingAs($this->admin);
        $api = $this->getJson('/api/stats')->assertOk();
        $this->assertSame([16], collect($api->json('ratings'))->pluck('rating_age')->all());
        $this->assertSame([['rating' => '18 · Großbritannien', 'count' => 1], ['rating' => 'PG-13 · USA', 'count' => 1]], $api->json('foreign_ratings'));

        $web = $this->actingAs($this->admin)->get(route('statistics'))->assertOk();
        $this->assertSame(['FSK 16' => 1, '18 · Großbritannien' => 1, 'PG-13 · USA' => 1], $web->viewData('ratings')->all());
    }

    public function test_api_distinguishes_unrated_from_zero()
    {
        Sanctum::actingAs($this->admin);
        $unrated = Movie::factory()->create(['rating_age' => null]);
        $zero = Movie::factory()->create(['rating_age' => 0]);

        $this->assertNull($this->getJson("/api/movies/{$unrated->id}")->assertOk()->json('data.rating_age'));
        $this->assertSame(0, $this->getJson("/api/movies/{$zero->id}")->json('data.rating_age'));
    }

    public function test_edit_form_offers_the_stored_age_and_saves_the_rating()
    {
        $form = ['title' => 'Alien', 'year' => 1979, 'collection_type' => 'Film', 'rating_age' => 13];
        $movie = Movie::factory()->create($form);
        $this->actingAs($this->admin);

        $this->get(route('admin.movies.edit', $movie))->assertOk()->assertSee('Ab 13 Jahren');

        $this->put(route('admin.movies.update', $movie), $form + ['rating_label' => 'PG-13', 'rating_country' => 'US'])->assertSessionHasNoErrors();
        $this->assertSame([13, 'PG-13', 'US'], $this->rating($movie));

        $this->put(route('admin.movies.update', $movie), $form + ['rating_label' => '', 'rating_country' => 'US'])->assertSessionHasNoErrors();
        $this->assertSame([13, null, null], $this->rating($movie));
    }

    public function test_migration_restores_converted_us_ratings()
    {
        $json = ['content_ratings' => ['results' => [['iso_3166_1' => 'US', 'rating' => 'TV-MA']]]];
        $converted = Movie::factory()->create(['tmdb_json' => $json, 'rating_age' => 16]);
        $empty = Movie::factory()->create(['tmdb_json' => $json, 'rating_age' => null]);
        $own = Movie::factory()->create(['tmdb_json' => $json, 'rating_age' => 12]);

        (require database_path('migrations/2026_12_10_130000_add_rating_label_to_movies.php'))->up();

        $this->assertSame([17, 'TV-MA', 'US'], $this->rating($converted));
        $this->assertSame([17, 'TV-MA', 'US'], $this->rating($empty));
        $this->assertSame([12, null, null], $this->rating($own));
    }
}
