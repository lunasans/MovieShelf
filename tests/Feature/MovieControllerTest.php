<?php

namespace Tests\Feature;

use App\Models\Movie;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MovieControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_index_shows_dashboard_and_movies()
    {
        Movie::forceCreate([
            'id' => 1,
            'title' => 'Inception',
            'year' => 2010,
            'collection_type' => 'Blu-ray',
            'user_id' => $this->user->id,
            'is_deleted' => false,
        ]);
        
        Movie::forceCreate([
            'id' => 2,
            'title' => 'Avatar',
            'year' => 2009,
            'collection_type' => 'DVD',
            'user_id' => $this->user->id,
            'is_deleted' => false,
        ]);

        $response = $this->actingAs($this->user)->get(route('dashboard'));
        
        $response->assertStatus(200);
        $response->assertViewHas('movies');
        $response->assertSee('Inception');
        $response->assertSee('Avatar');

        // Test search
        $responseSearch = $this->actingAs($this->user)->get(route('dashboard', ['q' => 'Inception']));
        $responseSearch->assertViewHas('movies', function ($collection) {
            return $collection->contains('title', 'Inception') && !$collection->contains('title', 'Avatar');
        });

        // Test type filter
        $responseType = $this->actingAs($this->user)->get(route('dashboard', ['type' => 'DVD']));
        $responseType->assertViewHas('movies', function ($collection) {
            return $collection->contains('title', 'Avatar') && !$collection->contains('title', 'Inception');
        });
    }

    public function test_index_ajax_request_returns_partial()
    {
        $response = $this->actingAs($this->user)->get(route('dashboard'), ['HTTP_X-Requested-With' => 'XMLHttpRequest']);
        $response->assertStatus(200);
        // It returns a rendered string, so we just check it is OK.
    }

    public function test_show_displays_single_movie()
    {
        $movie = Movie::forceCreate([
            'id' => 1,
            'title' => 'The Matrix',
            'year' => 1999,
            'user_id' => $this->user->id,
            'is_deleted' => false,
        ]);

        $response = $this->actingAs($this->user)->get(route('movies.show', $movie));
        
        $response->assertStatus(200);
        $response->assertViewHas('movie');
        $response->assertSee('The Matrix');
    }

    public function test_details_returns_partial_with_similar_movies()
    {
        $movie1 = Movie::forceCreate(['id' => 1, 'title' => 'SciFi 1', 'genre' => 'Sci-Fi', 'user_id' => $this->user->id, 'is_deleted' => false]);
        $movie2 = Movie::forceCreate(['id' => 2, 'title' => 'SciFi 2', 'genre' => 'Sci-Fi', 'user_id' => $this->user->id, 'is_deleted' => false]);

        $response = $this->actingAs($this->user)->get(route('movies.details', $movie1));
        
        $response->assertStatus(200);
        $response->assertViewIs('tenant.movies.partials.details');
        $response->assertSee('SciFi 1');
    }

    public function test_random_returns_random_movie_json()
    {
        $movie = Movie::forceCreate([
            'id' => 10,
            'title' => 'Interstellar',
            'backdrop_id' => '/backdrop.jpg',
            'user_id' => $this->user->id,
            'is_deleted' => false,
        ]);

        $response = $this->actingAs($this->user)->get(route('movies.random'));
        
        $response->assertStatus(200);
        // Rohe TMDb-Pfade werden nicht gehotlinkt; ohne lokales Bild bleibt die
        // URL leer und das Frontend zeigt seinen Platzhalter.
        $response->assertJson(['id' => 10, 'backdrop_url' => null]);
    }

    public function test_random_returns_404_if_no_movies()
    {
        $response = $this->actingAs($this->user)->get(route('movies.random'));
        $response->assertStatus(404);
    }

    public function test_boxset_returns_children_sorted_by_year()
    {
        $parent = Movie::forceCreate(['id' => 1, 'title' => 'Trilogy', 'user_id' => $this->user->id, 'is_deleted' => false]);
        
        Movie::forceCreate(['id' => 2, 'title' => 'Part 2', 'year' => 2010, 'boxset_parent' => 1, 'user_id' => $this->user->id, 'is_deleted' => false]);
        Movie::forceCreate(['id' => 3, 'title' => 'Part 1', 'year' => 2005, 'boxset_parent' => 1, 'user_id' => $this->user->id, 'is_deleted' => false]);
        Movie::forceCreate(['id' => 4, 'title' => 'Part 3', 'year' => 2015, 'boxset_parent' => 1, 'user_id' => $this->user->id, 'is_deleted' => false]);

        $response = $this->actingAs($this->user)->get(route('movies.boxset', $parent));
        
        $response->assertStatus(200);
        $data = $response->json('children');
        
        $this->assertCount(3, $data);
        $this->assertEquals('Part 1', $data[0]['title']);
        $this->assertEquals('Part 2', $data[1]['title']);
        $this->assertEquals('Part 3', $data[2]['title']);
    }

    public function test_details_show_physical_collection_data_in_both_layouts()
    {
        $movie = Movie::forceCreate([
            'title' => 'Event Horizon',
            'year' => 1997,
            'collection_type' => 'Film',
            'user_id' => $this->user->id,
            'is_deleted' => false,
            'in_collection' => true,
            'edition' => 'Limited Steelbook Edition',
            'disc_location' => 'Regal 3 / 12',
            'purchase_date' => '2023-12-24',
            'purchase_price' => 24.99,
            'purchase_currency' => 'USD',
            'purchase_place' => 'Amazon',
        ]);

        foreach (['classic', 'streaming'] as $layout) {
            $this->user->update(['layout' => $layout]);

            $this->actingAs($this->user)->get(route('movies.show', $movie))
                ->assertOk()
                ->assertSee('Limited Steelbook Edition')
                ->assertSee('Regal 3 / 12')
                ->assertSee('24.12.2023')
                ->assertSee('24,99 $')
                ->assertSee('Amazon');
        }
    }

    public function test_gift_is_shown_only_to_logged_in_users()
    {
        $movie = Movie::forceCreate([
            'title' => 'Event Horizon',
            'year' => 1997,
            'collection_type' => 'Film',
            'user_id' => $this->user->id,
            'is_deleted' => false,
            'in_collection' => true,
            'received_as_gift' => true,
            'gift_from' => 'Erika Musterfrau',
        ]);

        foreach (['classic', 'streaming'] as $layout) {
            $this->user->update(['layout' => $layout]);
            $this->actingAs($this->user)->get(route('movies.show', $movie))
                ->assertOk()
                ->assertSeeInOrder(['Geschenk von', 'Erika Musterfrau']);

            Setting::set('default_guest_layout', $layout);
            auth()->logout();
            $this->get(route('movies.show', $movie))
                ->assertOk()
                ->assertDontSee('Erika Musterfrau');
        }
    }

    public function test_details_show_all_profiler_details_and_hide_private_ones_from_guests()
    {
        $movie = Movie::forceCreate([
            'title' => 'Event Horizon',
            'year' => 1997,
            'collection_type' => 'Film',
            'user_id' => $this->user->id,
            'is_deleted' => false,
            'in_collection' => true,
            'original_title' => 'Event Horizon - Am Rande des Universums',
            'countries' => 'United States, United Kingdom',
            'release_date' => '2008-11-04',
            'notes' => 'Geheime Notiz',
            'profiler_details' => [
                'video' => ['aspect_ratio' => '2.35', 'standard' => 'PAL', 'anamorphic' => true, 'colors' => ['color'], 'dimensions' => ['2d']],
                'audio' => [['content' => 'German', 'format' => 'DTS', 'channels' => '5.1']],
                'subtitles' => ['English', 'Turkish'],
                'features' => ['list' => ['DeletedScenes', 'MakingOf'], 'other' => 'Poster'],
                'discs' => [['description' => 'Main Feature', 'dual_layered' => true], ['description' => 'Bonus Materials']],
                'review' => ['film' => 8, 'audio' => 9],
                'tags' => ['Sammlung/Favorit'],
                'easter_eggs' => 'Links druecken',
                'links' => [['url' => 'https://example.org/film', 'description' => 'Offizielle Seite']],
                'loan' => ['loaned' => true, 'to' => 'Anna Beispiel', 'due' => '2021-02-01'],
                'events' => [['type' => 'Watched', 'date' => '2020-03-12', 'with' => 'Bert Beispiel']],
                'crew' => [
                    ['name' => 'Paul W.S. Anderson', 'type' => 'Direction', 'job' => 'Director', 'credited_as' => 'Paul Anderson'],
                    ['name' => 'Michael Kamen', 'type' => 'Music', 'job' => 'Composer'],
                    ['name' => 'Amber Sibley', 'type' => 'Art', 'job' => 'Make-up Artist', 'group' => 'Animated Extras'],
                ],
            ],
        ]);

        $public = [
            'Event Horizon - Am Rande des Universums', 'USA, Großbritannien', '04.11.2008',
            '2,35:1 · 16:9 anamorph · PAL · Farbe', 'Deutsch – DTS 5.1', 'Englisch, Türkisch',
            'Entfallene Szenen', 'Making-of', 'Poster', 'Disc 1: Main Feature (Dual Layer)', 'Disc 2: Bonus Materials',
            'Film 8 · Ton 9 (von 10)', 'Sammlung/Favorit', 'Links druecken', 'Offizielle Seite', 'https://example.org/film',
            'Crew', 'Paul W.S. Anderson', '(als Paul Anderson)', 'Michael Kamen', 'Animated Extras', 'Maske',
        ];
        $private = ['Geheime Notiz', 'an Anna Beispiel, zurück bis 01.02.2021', 'Gesehen am 12.03.2020 mit Bert Beispiel'];

        foreach (['classic', 'streaming'] as $layout) {
            $this->user->update(['layout' => $layout]);
            $response = $this->actingAs($this->user)->get(route('movies.show', $movie))->assertOk();
            foreach (array_merge($public, $private) as $text) {
                $response->assertSee($text);
            }
            // 2D allein wird nicht erwaehnt
            $response->assertDontSee('· 2D');

            Setting::set('default_guest_layout', $layout);
            auth()->logout();
            $response = $this->get(route('movies.show', $movie))->assertOk();
            foreach ($public as $text) {
                $response->assertSee($text);
            }
            foreach (['Geheime Notiz', 'Anna Beispiel', 'Bert Beispiel'] as $text) {
                $response->assertDontSee($text);
            }
        }
    }

    public function test_details_show_srp_case_upc_and_shop_link_but_not_count_as()
    {
        $movie = Movie::forceCreate([
            'title' => 'Event Horizon',
            'year' => 1997,
            'collection_type' => 'Film',
            'user_id' => $this->user->id,
            'is_deleted' => false,
            'in_collection' => true,
            'purchase_place' => 'Amazon',
            'purchase_place_url' => 'https://amazon.de',
            'srp' => 24.99,
            'srp_currency' => 'EUR',
            'case_type' => 'Steelbook',
            'upc' => '4-012345-678901',
            'count_as' => 2,
        ]);

        foreach (['classic', 'streaming'] as $layout) {
            $this->user->update(['layout' => $layout]);

            $this->actingAs($this->user)->get(route('movies.show', $movie))
                ->assertOk()
                ->assertSee('UVP 24,99 €')
                ->assertSee('Steelbook')
                ->assertSee('4-012345-678901')
                ->assertDontSee('Zählt als')
                ->assertSee('href="https://amazon.de"', false);
        }
    }

    public function test_list_shows_wish_priority_badge()
    {
        $list = \App\Models\MovieList::create(['user_id' => $this->user->id, 'name' => 'Wunschliste']);
        $wish = \App\Models\ExternalMovie::create(['user_id' => $this->user->id, 'title' => 'Wunschfilm', 'wish_priority' => 1]);
        $list->externalMovies()->attach($wish->id, ['added_at' => now()]);

        $this->actingAs($this->user)->get(route('lists.show', $list))
            ->assertOk()
            ->assertSee('Priorität 1 von 5');
    }
}
