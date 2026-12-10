<?php

namespace Tests\Feature\Admin;

use App\Models\Movie;
use App\Models\Setting;
use App\Models\Studio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MovieFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();

        $box = $this->movie('Box', ['genre' => 'Television, Drama', 'tag' => 'DVD', 'year' => 2000]);
        $this->movie('Teil', ['genre' => 'Drama,Television', 'tag' => 'DVD', 'year' => 2001, 'boxset_parent' => $box->id]);
        $film = $this->movie('Film', ['genre' => 'Television Special', 'tag' => '4K', 'year' => 2010]);
        $this->movie('Serie', ['genre' => null, 'collection_type' => 'Serie', 'tag' => 'BluRay', 'year' => 2020]);
        $this->movie('Gesperrt', ['genre' => 'Geheim', 'tag' => 'VHS', 'is_deleted' => true]);
        Studio::syncFor($film, ['Paramount']);
    }

    private function movie(string $title, array $attributes): Movie
    {
        return Movie::factory()->create($attributes + ['title' => $title, 'user_id' => $this->admin->id, 'collection_type' => 'Film', 'is_deleted' => false]);
    }

    private function index(array $query)
    {
        return $this->actingAs($this->admin)->get(route('admin.movies.index', $query))->assertOk();
    }

    public static function filters(): array
    {
        return [
            'nichts' => [[], ['Box', 'Film', 'Serie', 'Teil']],
            'leere Felder' => [['type' => '', 'genre' => '', 'box' => ''], ['Box', 'Film', 'Serie', 'Teil']],
            'Typ' => [['type' => 'Serie'], ['Serie']],
            'nur genau dieses Genre' => [['genre' => 'Television'], ['Box', 'Teil']],
            'Medium' => [['medium' => '4K'], ['Film']],
            'Studio' => [['studio' => 'Paramount'], ['Film']],
            'Jahre' => [['year_from' => 2001, 'year_to' => 2010], ['Film', 'Teil']],
            'Box-Sets' => [['box' => 'sets'], ['Box']],
            'Teile' => [['box' => 'parts'], ['Teil']],
            'kombiniert mit Suche' => [['q' => 'Television', 'year_to' => 2000], ['Box']],
            'ungueltig' => [['type' => ['x'], 'box' => 'quatsch'], ['Box', 'Film', 'Serie', 'Teil']],
        ];
    }

    #[DataProvider('filters')]
    public function test_filters(array $query, array $titles)
    {
        $this->assertEqualsCanonicalizing($titles, $this->index($query)->viewData('movies')->pluck('title')->all());
    }

    public function test_all_hits_can_be_selected_and_the_filter_is_kept()
    {
        Setting::set('items_per_page', 1);

        $response = $this->index(['genre' => 'Television', 'type' => 'Film', 'q' => 'Drama']);

        $this->assertEqualsCanonicalizing(Movie::whereIn('title', ['Box', 'Teil'])->pluck('id')->all(), $response->viewData('allIds')->all());
        $response->assertSee('Alle 2 markieren')->assertSee('genre=Television&amp;type=Film', false)
            // Suchfeld und Filterleiste nehmen einander mit
            ->assertSee('<input type="hidden" name="genre" value="Television">', false)
            ->assertSee('<input type="hidden" name="q" value="Drama">', false);
    }

    public function test_options_come_from_the_list()
    {
        $options = $this->index([])->viewData('options');
        $this->assertSame(['Drama', 'Television', 'Television Special'], array_keys($options['genre']));
        $this->assertSame('4K UHD', $options['medium']['4K']);
        $this->assertArrayNotHasKey('VHS', $options['medium']);
        $this->assertSame(['Paramount'], array_keys($options['studio']));

        $this->assertSame(['Geheim'], array_keys($this->index(['filter' => 'locked'])->viewData('options')['genre']));
    }
}
