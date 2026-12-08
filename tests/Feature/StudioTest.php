<?php

namespace Tests\Feature;

use App\Models\Movie;
use App\Models\Studio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudioTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    private function movie(string $title, array $studios = []): Movie
    {
        $movie = Movie::factory()->create(['title' => $title, 'user_id' => $this->admin->id, 'in_collection' => true]);
        Studio::syncFor($movie, $studios);

        return $movie;
    }

    public function test_sync_keeps_order_and_drops_duplicates_and_blanks()
    {
        $movie = $this->movie('Alien', ['  Brandywine ', '', 'Twentieth Century Fox', 'brandywine']);

        $this->assertSame(['Brandywine', 'Twentieth Century Fox'], $movie->studios()->pluck('name')->all());

        // Bekannte Studios werden wiederverwendet, nicht doppelt angelegt
        $this->movie('Aliens', ['Brandywine']);
        $this->assertSame(1, Studio::where('name', 'Brandywine')->count());
    }

    public function test_dashboard_filters_by_studio()
    {
        $this->movie('Event Horizon', ['Paramount Pictures', 'Golar Productions']);
        $this->movie('City of Ember', ['Walden Media']);

        $response = $this->actingAs($this->admin)->get(route('dashboard', ['studio' => 'Walden Media']));

        $response->assertOk();
        $this->assertSame(['City of Ember'], $response->viewData('movies')->pluck('title')->all());
        $this->assertSame(['Golar Productions', 'Paramount Pictures', 'Walden Media'], $response->viewData('studios')->all());
    }

    public function test_studio_list_ignores_movies_outside_the_collection()
    {
        $hidden = $this->movie('Geloescht', ['Verstecktes Studio']);
        $hidden->update(['is_deleted' => true]);
        $this->movie('Sichtbar', ['Sichtbares Studio']);

        $studios = $this->actingAs($this->admin)->get(route('dashboard'))->viewData('studios');

        $this->assertSame(['Sichtbares Studio'], $studios->all());
    }

    public function test_random_respects_studio_filter()
    {
        $this->movie('Event Horizon', ['Paramount Pictures']);
        $ember = $this->movie('City of Ember', ['Walden Media']);

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($this->admin)->getJson(route('movies.random', ['studio' => 'Walden Media']))
                ->assertOk()->assertJson(['id' => $ember->id]);
        }
    }

    public function test_details_show_studios_as_filter_links_and_label()
    {
        $movie = $this->movie('Event Horizon', ['Paramount Pictures']);
        $movie->update(['media_company' => 'Paramount Home Entertainment']);

        $this->actingAs($this->admin)->get(route('movies.details', $movie))
            ->assertOk()
            ->assertSee(route('dashboard', ['studio' => 'Paramount Pictures']), false)
            ->assertSee('Paramount Home Entertainment');
    }

    public function test_admin_update_syncs_studios_and_label()
    {
        $movie = $this->movie('Event Horizon', ['Alt']);

        $this->actingAs($this->admin)->put(route('admin.movies.update', $movie), [
            'title' => 'Event Horizon', 'year' => 1997, 'collection_type' => 'Film',
            'studios' => 'Paramount Pictures, Golar Productions',
            'media_company' => 'Paramount Home Entertainment',
        ])->assertRedirect();

        $movie->refresh();
        $this->assertSame(['Paramount Pictures', 'Golar Productions'], $movie->studios->pluck('name')->all());
        $this->assertSame('Paramount Home Entertainment', $movie->media_company);

        // Leeres Feld entfernt die Studios
        $this->actingAs($this->admin)->put(route('admin.movies.update', $movie), [
            'title' => 'Event Horizon', 'year' => 1997, 'collection_type' => 'Film', 'studios' => '',
        ]);
        $this->assertCount(0, $movie->fresh()->studios);
    }

    public function test_migration_backfills_studios_from_tmdb_json()
    {
        $tmdb = Movie::factory()->create(['user_id' => $this->admin->id, 'tmdb_json' => [
            'production_companies' => [['id' => 1, 'name' => 'Legendary Pictures'], ['id' => 2, 'name' => 'Syncopy']],
        ]]);
        $kept = $this->movie('Schon gepflegt', ['Eigenes Studio']);
        $kept->update(['tmdb_json' => ['production_companies' => [['name' => 'Anderes Studio']]]]);

        $migration = require database_path('migrations/2026_12_08_190000_create_studios_tables.php');
        $migration->up();

        $this->assertSame(['Legendary Pictures', 'Syncopy'], $tmdb->studios()->pluck('name')->all());
        $this->assertSame(['Eigenes Studio'], $kept->studios()->pluck('name')->all());
    }
}
