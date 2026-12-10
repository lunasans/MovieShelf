<?php

namespace Tests\Feature;

use App\Models\Movie;
use App\Models\Setting;
use App\Models\User;
use App\Support\BoxsetParts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BoxsetPartsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['layout' => 'classic']);
        app()->setLocale('de');
        $this->withSession(['locale' => 'de']);
    }

    private function movie(string $title, array $attributes = []): Movie
    {
        return Movie::factory()->create($attributes + [
            'title' => $title, 'year' => 2000, 'collection_type' => 'Film', 'in_collection' => true, 'is_deleted' => false,
        ]);
    }

    private function box(array $titles, array $attributes = []): Movie
    {
        $box = $this->movie('Die Box', $attributes);
        foreach ($titles as $i => $title) {
            $this->movie($title, ['boxset_parent' => $box->id, 'year' => 2000 + $i]);
        }

        return $box;
    }

    private function labels(array $titles): array
    {
        return BoxsetParts::of($this->box($titles))->pluck('label')->all();
    }

    public function test_labels_of_the_parts()
    {
        $this->assertSame([null, null], $this->labels(['Alien', 'Aliens']));
        // Nach Nummer sortiert, nicht nach Titel
        $this->assertSame(['Staffel 2', 'Staffel 10'], $this->labels(['Friends - Staffel 10', 'Friends - 2. Staffel']));
        $this->assertSame(['Disc 1 von 2', 'Disc 2 von 2'], $this->labels(['Bonus: Disc 2', 'Film: Disc 1']));
        $this->assertSame(['Staffel 1 · Disc 1', 'Staffel 1 · Disc 2'], $this->labels(['24: Staffel 1 Disc 2', '24: Staffel 1 Disc 1']));
        // Jahreszahlen sind keine Nummern
        $this->assertSame([null], $this->labels(['Season 2003']));
    }

    public function test_label_needs_a_visible_box()
    {
        $box = $this->box(['Alien Disc 1']);
        $part = $box->boxsetChildren->first();

        $this->assertSame('Disc 1 von 1', BoxsetParts::label($part));

        $box->update(['is_deleted' => true]);
        $this->assertNull(BoxsetParts::label($part->fresh()));
        $this->assertNull(BoxsetParts::label($this->movie('Solo')));
    }

    public function test_endpoint_returns_labels()
    {
        $box = $this->box(['Alien', 'Aliens: Staffel 2']);
        $this->user->watchedMovies()->attach($box->boxsetChildren->last());

        $children = $this->actingAs($this->user)->getJson(route('movies.boxset', $box))->assertOk()->json('children');

        $this->assertSame([null, 'Staffel 2'], array_column($children, 'label'));
        $this->assertSame([false, true], array_column($children, 'watched'));
    }

    public function test_boxes_can_be_expanded_in_every_view()
    {
        $box = $this->box(['Alien', 'Aliens']);
        $solo = $this->movie('Solo');

        foreach (['classic', 'streaming'] as $layout) {
            $this->user->update(['layout' => $layout]);
            $this->actingAs($this->user)->get(route('dashboard'))->assertOk()
                ->assertSee('toggleParts()', false)
                ->assertSee('grid-flow-row-dense', false)
                ->assertSee("id=\"boxset-parts-{$box->id}\"", false)
                ->assertDontSee("id=\"boxset-parts-{$solo->id}\"", false);
        }
    }

    public function test_the_popup_can_still_be_chosen()
    {
        $this->box(['Alien']);
        Setting::set('boxset_quick_view_style', 'island');
        $this->user->update(['layout' => 'streaming']);

        $this->actingAs($this->user)->get(route('dashboard'))->assertOk()->assertSee("dispatch('open-boxset'", false);
    }

    public function test_parts_name_their_box_in_details()
    {
        $part = $this->box(['Alien Disc 1', 'Aliens Disc 2'])->boxsetChildren->last();
        $this->actingAs($this->user);

        foreach (['classic', 'streaming'] as $layout) {
            $this->user->update(['layout' => $layout]);
            $this->get(route('movies.show', $part))->assertOk()->assertSee('Disc 2 von 2')->assertSee('Die Box');
            $this->get(route('movies.show', $part->boxset_parent))->assertOk()->assertSee('Teile dieses Box-Sets')->assertSee('Disc 1 von 2');
        }
    }

    public function test_parts_without_a_label_are_not_called_film()
    {
        $part = $this->box(['Alien', 'Aliens'])->boxsetChildren->last();

        $this->assertSame('Box-Set', BoxsetParts::badge($part));
        $this->assertNull(BoxsetParts::badge($this->movie('Solo')));
    }

    public function test_type_of_the_box_applies_to_its_parts()
    {
        $box = $this->box(['Friends Staffel 1', 'Friends Staffel 2']);
        $other = $this->movie('Solo');

        $box->update(['collection_type' => 'Serie']);
        $this->assertSame(['Serie', 'Serie'], $box->boxsetChildren()->pluck('collection_type')->all());
        $this->assertSame('Film', $other->fresh()->collection_type);

        $box->update(['collection_type' => 'Film']);
        $this->assertSame(['Film', 'Film'], $box->boxsetChildren()->pluck('collection_type')->all());
    }

    public function test_other_changes_keep_the_type_of_the_parts()
    {
        $box = $this->box(['Alien', 'Die Serie']);
        $box->boxsetChildren->last()->update(['collection_type' => 'Serie']);

        $box->update(['title' => 'Neu']);

        $this->assertSame(['Film', 'Serie'], $box->boxsetChildren()->pluck('collection_type')->all());
    }

    public function test_statistics_count_a_series_box_once_and_a_film_box_by_its_films()
    {
        $this->box(['Friends Staffel 1', 'Friends Staffel 2'])->update(['collection_type' => 'Serie']);
        $this->box(['Alien', 'Aliens', 'Alien 3']);
        $this->movie('Solo');
        $this->movie('Einzelne Serie', ['collection_type' => 'Serie']);

        $web = $this->actingAs($this->user)->get(route('statistics'))->assertOk();
        $this->assertSame(4, $web->viewData('totalFilms'));
        $this->assertSame(2, $web->viewData('totalSeries'));
        $this->assertEquals(['Film' => 4, 'Serie' => 2], $web->viewData('collections')->pluck('count', 'collection_type')->all());

        $web->assertSee('2 Serien')->assertDontSee('2 Filme');

        Sanctum::actingAs($this->user);
        $this->assertEquals(['Film' => 4, 'Serie' => 2], collect($this->getJson('/api/stats')->json('collections'))->pluck('count', 'collection_type')->all());
    }

    public function test_migration_marks_parts_of_existing_series_boxes()
    {
        $box = $this->box(['Friends Staffel 1']);
        Movie::whereKey($box->id)->update(['collection_type' => 'Serie']);
        $films = $this->box(['Alien']);

        (require database_path('migrations/2026_12_10_140000_series_boxset_parts.php'))->up();

        $this->assertSame('Serie', $box->boxsetChildren()->value('collection_type'));
        $this->assertSame('Film', $films->boxsetChildren()->value('collection_type'));
    }

    public function test_import_adds_new_parts_to_a_series_box_as_series()
    {
        Storage::fake('local');
        $this->movie('Friends', ['dvdprofiler_id' => '1.1', 'collection_type' => 'Serie']);
        $dvd = fn ($id, $title, $inner = '') => "<DVD><ID>{$id}</ID><CollectionNumber>1</CollectionNumber><Title>{$title}</Title>{$inner}</DVD>";
        $xml = '<?xml version="1.0" encoding="UTF-8"?><Collection>'
            .$dvd('1.1', 'Friends', '<BoxSet><Contents><Content>1.2</Content></Contents></BoxSet>')
            .$dvd('1.2', 'Friends Staffel 1').'</Collection>';

        $this->actingAs(User::factory()->admin()->create())
            ->post('/admin/import', ['xml_file' => UploadedFile::fake()->createWithContent('c.xml', $xml)]);

        $part = Movie::where('dvdprofiler_id', '1.2')->firstOrFail();
        $this->assertSame('Friends', $part->parentBoxset?->title);
        $this->assertSame('Serie', $part->collection_type);
    }

    public function test_start_page_counts_the_films_in_the_boxes()
    {
        $this->box(['Alien', 'Aliens', 'Alien 3']);
        $this->movie('Solo');
        $this->actingAs($this->user);

        $start = $this->get(route('dashboard'))->assertOk();
        $this->assertSame(2, $start->viewData('movies')->total());
        $this->assertSame(4, $start->viewData('filmTotal'));
        $this->assertSame(4, $this->get(route('statistics'))->viewData('totalFilms'));

        // Bei einer Suche die Eintraege der Liste
        $this->assertSame(1, $this->get(route('dashboard', ['q' => 'Alien']))->viewData('filmTotal'));
    }

    public function test_empty_filter_fields_do_not_list_the_parts()
    {
        $this->box(['Teil Eins']);

        foreach (['classic', 'streaming'] as $layout) {
            $this->user->update(['layout' => $layout]);
            $titles = fn (string $query) => $this->actingAs($this->user)->get('/?'.$query)
                ->assertOk()->viewData('movies')->pluck('title')->all();

            $this->assertSame(['Die Box'], $titles('q=&type=&genre=&studio=&year_from=&year_to=&rating_min=&runtime_max='));
        }
    }

    public function test_matching_parts_are_grouped_under_their_box()
    {
        $box = $this->box(['Alien', 'Aliens', 'Predator']);
        $this->movie('Alien Solo');
        // Ein Teil, dessen Box nicht sichtbar ist, bleibt einzeln stehen
        $hidden = $this->movie('Verkauft', ['in_collection' => false]);
        $this->movie('Alien Rest', ['boxset_parent' => $hidden->id]);
        $aliens = Movie::whereIn('title', ['Alien', 'Aliens'])->pluck('id')->all();

        foreach (['classic', 'streaming'] as $layout) {
            $this->user->update(['layout' => $layout]);
            $response = $this->actingAs($this->user)->get(route('dashboard', ['q' => 'Alien']))->assertOk()
                ->assertSee('2 Treffer in diesem Box-Set')
                ->assertSee("id=\"boxset-parts-{$box->id}\"", false);
            $movies = $response->viewData('movies')->keyBy('title');
            $this->assertEqualsCanonicalizing(['Die Box', 'Alien Solo', 'Alien Rest'], $movies->keys()->all());
            $this->assertEqualsCanonicalizing($aliens, $movies['Die Box']->boxset_hits);

            // Nur die Box selbst passt: kein Hinweis
            $this->get(route('dashboard', ['q' => 'Die Box']))->assertOk()
                ->assertSee('Die Box')->assertDontSee('Treffer in diesem Box-Set');
            // Nachladen beim Scrollen
            $this->get(route('dashboard', ['q' => 'Predator']), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
                ->assertSee('1 Treffer in diesem Box-Set');
        }

        // Auch als Filter, und passend gewaehlte Popup-Ansicht
        Setting::set('boxset_quick_view_style', 'island');
        $this->get(route('dashboard', ['year_from' => 2001]))->assertOk()
            ->assertSee('2 Treffer in diesem Box-Set')->assertSee("dispatch('open-boxset'", false);
    }

    public function test_import_takes_owned_parts_without_a_number()
    {
        Storage::fake('local');
        $dvd = fn ($id, $title, $no, $type, $inner = '') => "<DVD><ID>{$id}</ID><CollectionNumber>{$no}</CollectionNumber>{$type}<Title>{$title}</Title>{$inner}</DVD>";
        $owned = '<CollectionType IsPartOfOwnedCollection="true">Owned</CollectionType>';
        $own = '<CollectionType IsPartOfOwnedCollection="true">Keller</CollectionType>';
        $wish = '<CollectionType IsPartOfOwnedCollection="false">Wish List</CollectionType>';
        $import = fn () => $this->actingAs(User::factory()->admin()->create())->post('/admin/import', [
            'xml_file' => UploadedFile::fake()->createWithContent('c.xml', '<?xml version="1.0" encoding="UTF-8"?><Collection>'
                .$dvd('B', 'Eberhofer Box', 715, $owned, '<BoxSet><Contents><Content>P1</Content><Content>P2</Content><Content>P3</Content></Contents></BoxSet>')
                .$dvd('P1', 'Sauerkrautkoma', '', $owned).$dvd('P2', 'Kaiserschmarrndrama', '', $own).$dvd('P3', 'Wunschfilm', '', $wish)
                .'</Collection>'),
        ]);

        $import();
        $box = Movie::where('dvdprofiler_id', 'B')->sole();
        $this->assertEquals(715, $box->collection_no);
        $parts = $box->boxsetChildren()->orderBy('title')->get();
        $this->assertSame(['Kaiserschmarrndrama', 'Sauerkrautkoma'], $parts->pluck('title')->all());
        $this->assertSame([null, null], $parts->pluck('collection_no')->all());
        $this->assertFalse(Movie::where('title', 'Wunschfilm')->exists());

        // Von Hand vergebene Nummer ueberlebt den erneuten Import
        $parts[1]->update(['collection_no' => 99]);
        $import();
        $this->assertEquals(99, $parts[1]->fresh()->collection_no);
        $this->assertSame(3, Movie::count());
    }
}
