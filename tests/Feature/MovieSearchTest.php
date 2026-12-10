<?php

namespace Tests\Feature;

use App\Models\Actor;
use App\Models\Movie;
use App\Models\Studio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MovieSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();

        $movie = $this->movie([
            'title' => 'Event Horizon',
            'original_title' => 'Am Rande des Universums',
            'collection_no' => 382,
            'genre' => 'Horror',
            'director' => 'Paul Anderson',
            'edition' => 'Steelbook Edition',
            'case_type' => 'Digipak',
            'media_company' => 'Universal Home',
            'purchase_place' => 'Saturn Hamburg',
            'disc_location' => 'Regal 7',
            'upc' => '4-012345-678901',
            'gift_from' => 'Erbtante',
        ]);
        Studio::syncFor($movie, ['Golar Productions']);
        $movie->actors()->attach(Actor::factory()->create(['first_name' => 'Laurence', 'last_name' => 'Fishburne']));

        $this->movie(['title' => 'Zombieland', 'collection_no' => 3820, 'upc' => '0-12345-67890-5', 'genre' => 'Komödie', 'director' => 'Ruben Fleischer']);
    }

    private function movie(array $attributes): Movie
    {
        return Movie::factory()->create([
            'user_id' => $this->admin->id,
            'in_collection' => true,
            'overview' => null,
            'tag' => null,
            ...$attributes,
        ]);
    }

    private function found(string $term, bool $private = false): array
    {
        return Movie::query()->search($term, $private)->orderBy('title')->pluck('title')->all();
    }

    public static function terms(): array
    {
        return [
            'Titel' => ['horizon'],
            'Originaltitel' => ['Universums'],
            'Genre' => ['Horror'],
            'Regie' => ['Anderson'],
            'Edition' => ['steelbook'],
            'Verpackung' => ['Digipak'],
            'Label' => ['Universal Home'],
            'Kaufort' => ['Saturn'],
            'Lagerort' => ['Regal 7'],
            'Studio' => ['Golar'],
            'Darsteller' => ['Laurence Fishburne'],
            'Woerter ueber mehrere Felder' => ['Fishburne Steelbook Saturn'],
            'Sammlungsnummer mit Raute' => ['#382'],
            'Sammlungsnummer' => ['382'],
            'Strichcode wie gespeichert' => ['4-012345-678901'],
            'Strichcode ohne Striche' => ['4012345678901'],
            'Strichcode mit Leerzeichen' => ['4 012345 678901'],
            'Strichcode mit fuehrender Null' => ['04012345678901'],
        ];
    }

    #[DataProvider('terms')]
    public function test_search_finds_movie_by(string $term)
    {
        $this->assertSame(['Event Horizon'], $this->found($term));
    }

    public function test_every_word_must_match()
    {
        $this->assertSame([], $this->found('Horizon Fleischer'));
    }

    public function test_barcode_matches_with_and_without_leading_zero()
    {
        $this->assertSame(['Zombieland'], $this->found('012345678905'));
        $this->assertSame(['Zombieland'], $this->found('12345678905'));
    }

    public function test_column_name_is_not_a_hit()
    {
        // Frueher fragte die Suche eine Spalte ab, die es nicht gibt; SQLite
        // verglich daraufhin mit dem Spaltennamen und traf alles.
        $this->assertSame([], $this->found('actors_names'));
        $this->assertSame([], $this->found('actor'));
    }

    public function test_blank_term_does_not_filter()
    {
        $this->assertCount(2, $this->found('   '));
    }

    public function test_numeric_title_is_still_found()
    {
        $this->movie(['title' => '1917', 'collection_no' => 5]);
        $this->movie(['title' => '300', 'collection_no' => 1917]);

        $this->assertSame(['1917', '300'], $this->found('1917'));
        $this->assertSame(['300'], $this->found('#1917'));
    }

    public function test_guest_cannot_search_for_the_giver()
    {
        $this->assertSame([], $this->get(route('dashboard', ['q' => 'Erbtante']))->viewData('movies')->pluck('title')->all());

        $this->actingAs($this->admin)->get(route('movies.random', ['q' => 'Erbtante']))->assertOk();
        $this->assertSame(
            ['Event Horizon'],
            $this->get(route('dashboard', ['q' => 'Erbtante']))->viewData('movies')->pluck('title')->all()
        );
    }

    public function test_admin_list_uses_the_search()
    {
        $response = $this->actingAs($this->admin)->get(route('admin.movies.index', ['q' => '#382']));

        $response->assertOk();
        $this->assertSame(['Event Horizon'], $response->viewData('movies')->pluck('title')->all());
    }

    public function test_api_uses_the_search()
    {
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/search?q=4012345678901')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Event Horizon');
    }
}
