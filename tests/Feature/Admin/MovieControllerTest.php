<?php

namespace Tests\Feature\Admin;

use App\Models\Actor;
use App\Models\Movie;
use App\Models\User;
use App\Services\TmdbService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\TestCase;

class MovieControllerTest extends TestCase
{
    use RefreshDatabase;

    protected $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    public function test_admin_can_view_movies_index()
    {
        Movie::factory()->count(5)->create(['user_id' => $this->admin->id, 'is_deleted' => false]);

        $response = $this->actingAs($this->admin)->get(route('admin.movies.index'));

        $response->assertStatus(200);
        $response->assertViewIs('admin.movies.index');
        $response->assertViewHas('movies');
    }

    public function test_missing_trailer_counts_and_lists_movies_without_tmdb_id()
    {
        $base = ['user_id' => $this->admin->id, 'is_deleted' => false, 'in_collection' => true];
        Movie::factory()->create($base + ['title' => 'Ohne TMDb', 'tmdb_id' => null, 'trailer_url' => null]);
        Movie::factory()->create($base + ['title' => 'Mit TMDb', 'tmdb_id' => 123, 'trailer_url' => '']);
        Movie::factory()->create($base + ['title' => 'Hat Trailer', 'tmdb_id' => 456, 'trailer_url' => 'https://www.youtube.com/watch?v=abc']);

        $stats = $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->viewData('stats');
        $this->assertSame(2, $stats['missingTrailerCount']);
        $this->assertSame(1, $stats['missingTrailerTmdbCount']);

        $movies = $this->get(route('admin.movies.index', ['filter' => 'missing_trailer']))->assertOk()->viewData('movies');
        $this->assertEqualsCanonicalizing(['Ohne TMDb', 'Mit TMDb'], $movies->pluck('title')->all());
    }

    public function test_missing_cover_checks_the_image_file_not_just_the_id()
    {
        Storage::fake('public');
        Storage::disk('public')->put('covers/mitbildf.jpg', 'x');

        $base = ['user_id' => $this->admin->id, 'is_deleted' => false, 'in_collection' => true];
        Movie::factory()->create($base + ['title' => 'Keine ID', 'cover_id' => null]);
        Movie::factory()->create($base + ['title' => 'ID ohne Bild', 'cover_id' => '4012345678901.5']);
        Movie::factory()->create($base + ['title' => 'Mit Bild', 'cover_id' => 'mitbild']);
        // Eine Box ohne eigenes Bild zeigt das ihres ersten Teils.
        $box = Movie::factory()->create($base + ['title' => 'Box', 'cover_id' => null]);
        Movie::factory()->create($base + ['title' => 'Teil', 'cover_id' => 'mitbild', 'boxset_parent' => $box->id]);
        // Gesperrte Filme zaehlen nicht mit.
        Movie::factory()->create(['title' => 'Gesperrt', 'cover_id' => null, 'is_deleted' => true] + $base);

        $stats = $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->viewData('stats');
        $this->assertSame(2, $stats['missingCoverCount']);

        $movies = $this->get(route('admin.movies.index', ['filter' => 'missing_cover']))->assertOk()->viewData('movies');
        $this->assertEqualsCanonicalizing(['Keine ID', 'ID ohne Bild'], $movies->pluck('title')->all());
    }

    public function test_admin_can_filter_movies_missing_tmdb()
    {
        Movie::factory()->create(['user_id' => $this->admin->id, 'tmdb_id' => null, 'title' => 'No TMDB']);
        Movie::factory()->create(['user_id' => $this->admin->id, 'tmdb_id' => 123, 'title' => 'With TMDB']);

        $response = $this->actingAs($this->admin)->get(route('admin.movies.index', ['filter' => 'missing_tmdb']));

        $response->assertSee('No TMDB');
        $response->assertDontSee('With TMDB');
    }

    public function test_admin_can_update_movie_and_sync_actors()
    {
        Storage::fake('public');
        Http::fake([
            'https://image.tmdb.org/t/p/*' => Http::response('fake-image-content', 200),
        ]);

        $movie = Movie::factory()->create(['user_id' => $this->admin->id, 'tmdb_id' => null]);
        
        $this->mock(TmdbService::class, function (MockInterface $mock) {
            $mock->shouldReceive('getMovieDetails')->andReturn([
                'credits' => [
                    'cast' => [
                        ['id' => 1, 'name' => 'Actor One', 'character' => 'Role One', 'order' => 0, 'profile_path' => '/path1.jpg'],
                        ['id' => 2, 'name' => 'Actor Two', 'character' => 'Role Two', 'order' => 1, 'profile_path' => '/path2.jpg'],
                    ]
                ]
            ]);
        });

        $updateData = [
            'title' => 'Updated Movie',
            'year' => 2024,
            'collection_type' => 'Film',
            'tmdb_id' => 999,
            'cover_id' => '/new_cover.jpg',
        ];

        $response = $this->actingAs($this->admin)->put(route('admin.movies.update', $movie), $updateData);

        $response->assertRedirect();
        $this->assertDatabaseHas('movies', ['id' => $movie->id, 'title' => 'Updated Movie', 'tmdb_id' => 999]);
        
        $movie->refresh();
        $this->assertCount(2, $movie->actors);
        $this->assertDatabaseHas('actors', ['first_name' => 'Actor', 'last_name' => 'One']);
        
        Storage::disk('public')->assertExists('covers/tmdb_new_cover.jpg');
    }

    /**
     * Loeschen sperrt den Film, statt die Zeile zu entfernen: der Delta-Export
     * muss die Loeschung noch an die Clients melden koennen. Endgueltig
     * entfernt sie erst movies:purge nach Ablauf der Frist.
     */
    public function test_admin_can_delete_movie()
    {
        $movie = Movie::factory()->create(['user_id' => $this->admin->id]);

        $response = $this->actingAs($this->admin)->delete(route('admin.movies.destroy', $movie));

        $response->assertRedirect();
        $this->assertDatabaseHas('movies', ['id' => $movie->id, 'is_deleted' => true]);
        $this->assertNotNull($movie->fresh()->deleted_at);

        $this->assertDatabaseHas('activity_log', [
            'action' => 'MOVIE_DELETE',
            'user_id' => $this->admin->id,
        ]);
    }

    public function test_update_clears_gift_name_when_gift_is_unchecked()
    {
        $movie = Movie::factory()->create(['received_as_gift' => true, 'gift_from' => 'Erika Musterfrau']);

        $this->actingAs($this->admin)->put(route('admin.movies.update', $movie), [
            'title' => $movie->title,
            'year' => 2000,
            'collection_type' => 'Film',
            'received_as_gift' => '0',
            'gift_from' => 'Erika Musterfrau',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('movies', ['id' => $movie->id, 'received_as_gift' => false, 'gift_from' => null]);

        $this->actingAs($this->admin)->put(route('admin.movies.update', $movie), [
            'title' => $movie->title,
            'year' => 2000,
            'collection_type' => 'Film',
            'received_as_gift' => '1',
            'gift_from' => 'Max Mustermann',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('movies', ['id' => $movie->id, 'received_as_gift' => true, 'gift_from' => 'Max Mustermann']);
    }

    public function test_update_saves_purchase_and_ownership_fields_and_rejects_bad_url()
    {
        $movie = Movie::factory()->create();
        $base = ['title' => $movie->title, 'year' => 2000, 'collection_type' => 'Film'];

        $this->actingAs($this->admin)->put(route('admin.movies.update', $movie), $base + [
            'srp' => '19.99', 'srp_currency' => 'USD', 'case_type' => 'Digipak',
            'upc' => '012345678905', 'count_as' => '3', 'purchase_place_url' => 'https://shop.example',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('movies', [
            'id' => $movie->id, 'srp_currency' => 'USD', 'case_type' => 'Digipak',
            'upc' => '012345678905', 'count_as' => 3, 'purchase_place_url' => 'https://shop.example',
        ]);
        $this->assertSame('19,99 $', $movie->fresh()->formattedSrp());

        $this->actingAs($this->admin)->put(route('admin.movies.update', $movie), $base + [
            'purchase_place_url' => 'javascript:alert(1)',
        ])->assertSessionHasErrors('purchase_place_url');
    }

    public function test_update_saves_original_title_countries_release_date_and_notes()
    {
        $movie = Movie::factory()->create();

        $this->actingAs($this->admin)->get(route('admin.movies.edit', $movie))
            ->assertOk()->assertSee('name="original_title"', false)->assertSee('name="notes"', false);

        $this->actingAs($this->admin)->put(route('admin.movies.update', $movie), [
            'title' => $movie->title, 'year' => 2000, 'collection_type' => 'Film',
            'original_title' => 'Original', 'countries' => 'Germany, France',
            'release_date' => '2008-11-04', 'notes' => "Zeile 1\nZeile 2",
        ])->assertSessionHasNoErrors();

        $fresh = $movie->fresh();
        $this->assertSame('Original', $fresh->original_title);
        $this->assertSame('Germany, France', $fresh->countries);
        $this->assertSame('2008-11-04', $fresh->release_date->format('Y-m-d'));
        $this->assertSame("Zeile 1\nZeile 2", $fresh->notes);
    }
}
