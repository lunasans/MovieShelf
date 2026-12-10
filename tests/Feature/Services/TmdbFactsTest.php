<?php

namespace Tests\Feature\Services;

use App\Models\Movie;
use App\Models\User;
use App\Services\TmdbImportService;
use App\Services\TmdbService;
use App\Support\TmdbFacts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class TmdbFactsTest extends TestCase
{
    use RefreshDatabase;

    private MockInterface $tmdb;

    private TmdbImportService $service;

    private const MOVIE = [
        'title' => 'Der Pate', 'original_title' => 'The Godfather', 'release_date' => '1972-03-14', 'genres' => [],
        'credits' => ['cast' => []],
        'production_countries' => [['name' => 'United States of America'], ['name' => 'Italy']],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmdb = $this->mock(TmdbService::class);
        $this->service = new TmdbImportService($this->tmdb);
        $this->actingAs(User::factory()->create());
    }

    public function test_import_movie_takes_original_title_and_countries()
    {
        $this->tmdb->shouldReceive('getMovieDetails')->andReturn(self::MOVIE);

        $movie = $this->service->importMovie(238)->fresh();

        $this->assertSame('The Godfather', $movie->original_title);
        // Gleiche Schreibweise wie DVD Profiler
        $this->assertSame('United States, Italy', $movie->countries);
    }

    public function test_import_tv_takes_original_name_and_countries()
    {
        $this->tmdb->shouldReceive('getTvDetails')->andReturn([
            'name' => 'Haus des Geldes', 'original_name' => 'La casa de papel', 'genres' => [], 'seasons' => [],
            'credits' => ['cast' => []], 'production_countries' => [['name' => 'Spain']],
        ]);

        $series = $this->service->importTv(71446)->fresh();

        $this->assertSame('La casa de papel', $series->original_title);
        $this->assertSame('Spain', $series->countries);
    }

    public function test_bulk_update_fills_only_missing_values()
    {
        $this->tmdb->shouldReceive('getMovieDetails')->andReturn(self::MOVIE);
        $movie = Movie::factory()->create(['tmdb_id' => 238, 'tmdb_type' => 'movie', 'original_title' => 'Von Hand', 'countries' => null]);

        $this->service->bulkUpdate($movie);

        $this->assertSame('Von Hand', $movie->fresh()->original_title);
        $this->assertSame('United States, Italy', $movie->fresh()->countries);
    }

    public function test_same_title_and_missing_data_give_nothing()
    {
        $this->assertSame(
            ['original_title' => null, 'countries' => null],
            TmdbFacts::from(['title' => 'Alien', 'original_title' => 'ALIEN'])
        );
    }

    public function test_migration_backfills_from_stored_tmdb_data()
    {
        $empty = Movie::factory()->create(['tmdb_json' => self::MOVIE, 'original_title' => null, 'countries' => null]);
        $own = Movie::factory()->create(['tmdb_json' => self::MOVIE, 'original_title' => 'Eigener', 'countries' => 'France']);
        $none = Movie::factory()->create(['tmdb_json' => null, 'original_title' => null]);
        Movie::query()->toBase()->update(['updated_at' => '2020-01-01 00:00:00']);

        (require database_path('migrations/2026_12_10_120000_backfill_tmdb_facts.php'))->up();

        $this->assertSame(['The Godfather', 'United States, Italy'], [$empty->fresh()->original_title, $empty->fresh()->countries]);
        $this->assertTrue($empty->fresh()->updated_at->isToday());
        $this->assertSame(['Eigener', 'France'], [$own->fresh()->original_title, $own->fresh()->countries]);
        $this->assertFalse($own->fresh()->updated_at->isToday());
        $this->assertNull($none->fresh()->original_title);
    }
}
