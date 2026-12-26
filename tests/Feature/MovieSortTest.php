<?php

namespace Tests\Feature;

use App\Models\Movie;
use App\Models\Setting;
use App\Models\User;
use App\Support\MovieSort;
use App\Support\SortTitle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MovieSortTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();

        $this->movie('Der Pate', ['sort_title' => 'Pate, Der', 'collection_no' => 10, 'year' => 1972, 'purchase_price' => 5, 'purchase_date' => '2020-01-01', 'runtime' => 175, 'rating' => 9, 'created_at' => '2024-01-03']);
        $this->movie('Alien', ['collection_no' => 2, 'year' => 1979, 'purchase_price' => 20, 'purchase_date' => '2024-01-01', 'runtime' => 117, 'rating' => 8, 'created_at' => '2024-01-01']);
        $this->movie('Zombieland', ['collection_no' => null, 'year' => 2009, 'purchase_price' => null, 'purchase_date' => null, 'runtime' => 88, 'rating' => 7, 'created_at' => '2024-01-02']);
    }

    private function movie(string $title, array $attributes = []): Movie
    {
        return Movie::factory()->create(['title' => $title, 'user_id' => $this->user->id, 'in_collection' => true, 'collection_type' => 'Film', ...$attributes]);
    }

    private function titles($response): array
    {
        return $response->viewData('movies')->pluck('title')->all();
    }

    public static function orders(): array
    {
        return [
            ['title', ['Alien', 'Der Pate', 'Zombieland']],
            ['title_desc', ['Zombieland', 'Der Pate', 'Alien']],
            ['added_desc', ['Der Pate', 'Zombieland', 'Alien']],
            ['purchased_desc', ['Alien', 'Der Pate', 'Zombieland']],
            ['purchased', ['Der Pate', 'Alien', 'Zombieland']],
            ['number', ['Alien', 'Der Pate', 'Zombieland']],
            ['number_desc', ['Der Pate', 'Alien', 'Zombieland']],
            ['year_desc', ['Zombieland', 'Alien', 'Der Pate']],
            ['year', ['Der Pate', 'Alien', 'Zombieland']],
            ['rating_desc', ['Der Pate', 'Alien', 'Zombieland']],
            ['price_desc', ['Alien', 'Der Pate', 'Zombieland']],
            ['price', ['Der Pate', 'Alien', 'Zombieland']],
            ['runtime_desc', ['Der Pate', 'Alien', 'Zombieland']],
            ['runtime', ['Zombieland', 'Alien', 'Der Pate']],
        ];
    }

    #[DataProvider('orders')]
    public function test_order(string $key, array $expected)
    {
        $this->assertSame($expected, MovieSort::apply(Movie::query(), $key)->pluck('title')->all());
    }

    public function test_imported_titles_count_from_their_purchase_date()
    {
        // Der Pate: gekauft 2020, Alien: 2024-01-01, Zombieland ohne Kaufdatum: Import 2024-01-02
        Movie::query()->update(['dvdprofiler_id' => DB::raw('id')]);
        $this->movie('Von Hand', ['created_at' => '2023-06-01', 'purchase_date' => '2010-01-01']);

        $this->assertSame(['Zombieland', 'Alien', 'Von Hand', 'Der Pate'], MovieSort::apply(Movie::query(), 'added_desc')->pluck('title')->all());
        $this->assertSame(['Zombieland', 'Alien', 'Von Hand', 'Der Pate'], $this->actingAs($this->user)->get(route('dashboard'))->viewData('latestMovies')->pluck('title')->all());
    }

    public function test_every_option_is_covered()
    {
        $this->assertSame(MovieSort::keys(), array_column(self::orders(), 0));
    }

    public function test_sort_title_decides_the_position()
    {
        $this->movie('Nemesis');

        // "Der Pate" steht unter P, nicht unter D
        $this->assertSame(['Alien', 'Nemesis', 'Der Pate', 'Zombieland'], MovieSort::apply(Movie::query(), 'title')->pluck('title')->all());
    }

    public function test_choice_is_saved_per_user()
    {
        $other = User::factory()->create();

        $this->actingAs($this->user)->from(route('dashboard', ['q' => 'a']))
            ->post(route('movies.sort'), ['sort' => 'year'])
            ->assertRedirect(route('dashboard', ['q' => 'a']).'#filmliste');

        $this->assertSame('year', $this->user->fresh()->movie_sort);
        $this->assertSame(['Der Pate', 'Alien', 'Zombieland'], $this->titles($this->get(route('dashboard'))));
        $this->assertSame(['Alien', 'Der Pate', 'Zombieland'], $this->titles($this->actingAs($other)->get(route('dashboard'))));
    }

    public function test_guest_choice_lasts_for_the_session()
    {
        $this->post(route('movies.sort'), ['sort' => 'year']);

        $this->assertSame(['Der Pate', 'Alien', 'Zombieland'], $this->titles($this->get(route('dashboard'))));
    }

    public function test_unknown_sort_is_rejected()
    {
        $this->actingAs($this->user)->post(route('movies.sort'), ['sort' => 'title; drop'])->assertSessionHasErrors('sort');
        $this->assertNull($this->user->fresh()->movie_sort);
    }

    public function test_admin_default_applies_until_the_user_chooses()
    {
        Setting::set(MovieSort::SETTING_KEY, 'title_desc');

        $this->actingAs($this->user);
        $this->assertSame(['Zombieland', 'Der Pate', 'Alien'], $this->titles($this->get(route('dashboard'))));

        $this->post(route('movies.sort'), ['sort' => 'title']);
        $this->assertSame(['Alien', 'Der Pate', 'Zombieland'], $this->titles($this->get(route('dashboard'))));
    }

    public function test_admin_list_uses_the_sort()
    {
        $admin = User::factory()->admin()->create(['movie_sort' => 'year']);

        $this->assertSame(
            ['Der Pate', 'Alien', 'Zombieland'],
            $this->titles($this->actingAs($admin)->get(route('admin.movies.index')))
        );
    }

    public function test_sort_title_is_derived_from_the_title()
    {
        foreach (['Der Pate' => 'Pate, Der', 'Die Welle' => 'Welle, Die', 'Das Boot' => 'Boot, Das', 'The Matrix' => 'Matrix, The',
            'Die Hard' => null, 'Derrick' => null, 'Alien' => null, 'Das' => null] as $title => $expected) {
            $this->assertSame($expected, SortTitle::derive($title), $title);
        }

        $movie = $this->movie('Das Boot');
        $this->assertSame('Boot, Das', $movie->fresh()->sort_title);

        // Umbenannt: der abgeleitete zieht mit, ein gepflegter bleibt
        $movie->update(['title' => 'Der Bus']);
        $this->assertSame('Bus, Der', $movie->fresh()->sort_title);

        $movie->update(['sort_title' => 'Mein Titel']);
        $movie->update(['title' => 'Die Bahn']);
        $this->assertSame('Mein Titel', $movie->fresh()->sort_title);
    }

    public function test_backfill_only_fills_missing_sort_titles()
    {
        $old = $this->movie('Das Boot');
        $own = $this->movie('Die Welle', ['sort_title' => 'Eigener']);
        Movie::whereKey($old->id)->toBase()->update(['sort_title' => null]);

        $this->assertSame(1, SortTitle::backfill());
        $this->assertSame('Boot, Das', $old->fresh()->sort_title);
        $this->assertSame('Eigener', $own->fresh()->sort_title);
    }

    public function test_import_replaces_a_derived_sort_title_on_tmdb_movies()
    {
        Storage::fake('local');
        $movie = $this->movie('Das Boot', ['dvdprofiler_id' => '113', 'tmdb_id' => 387]);
        $xml = '<?xml version="1.0" encoding="UTF-8"?><Collection><DVD><ID>113</ID><CollectionNumber>60</CollectionNumber><Title>Das Boot</Title><SortTitle>Boot</SortTitle></DVD></Collection>';

        $this->actingAs(User::factory()->admin()->create())
            ->post('/admin/import', ['xml_file' => UploadedFile::fake()->createWithContent('c.xml', $xml)]);

        $this->assertSame('Boot', $movie->fresh()->sort_title);
    }

    public function test_import_takes_the_sort_title()
    {
        Storage::fake('local');
        $xml = '<?xml version="1.0" encoding="UTF-8"?><Collection>'
            .'<DVD><ID>111</ID><CollectionNumber>50</CollectionNumber><Title>Der Super Mario Bros. Film</Title><SortTitle>Super Mario Bros. Film</SortTitle></DVD>'
            .'<DVD><ID>112</ID><CollectionNumber>51</CollectionNumber><Title>Tenet</Title><SortTitle>Tenet</SortTitle></DVD>'
            .'</Collection>';

        $this->actingAs(User::factory()->admin()->create())
            ->post('/admin/import', ['xml_file' => UploadedFile::fake()->createWithContent('c.xml', $xml)]);

        $this->assertSame('Super Mario Bros. Film', Movie::where('dvdprofiler_id', '111')->value('sort_title'));
        $this->assertDatabaseHas('movies', ['dvdprofiler_id' => '112', 'sort_title' => null]);
    }
}
