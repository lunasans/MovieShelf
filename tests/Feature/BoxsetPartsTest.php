<?php

namespace Tests\Feature;

use App\Models\Movie;
use App\Models\Setting;
use App\Models\User;
use App\Support\BoxsetParts;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $this->assertSame(['Teil 1 von 2', 'Teil 2 von 2'], $this->labels(['Alien', 'Aliens']));
        // Nach Nummer sortiert, nicht nach Titel
        $this->assertSame(['Staffel 2', 'Staffel 10'], $this->labels(['Friends - Staffel 10', 'Friends - 2. Staffel']));
        $this->assertSame(['Disc 1 von 2', 'Disc 2 von 2'], $this->labels(['Bonus: Disc 2', 'Film: Disc 1']));
        $this->assertSame(['Staffel 1 · Disc 1', 'Staffel 1 · Disc 2'], $this->labels(['24: Staffel 1 Disc 2', '24: Staffel 1 Disc 1']));
        // Jahreszahlen sind keine Nummern
        $this->assertSame(['Teil 1 von 1'], $this->labels(['Season 2003']));
    }

    public function test_label_needs_a_visible_box()
    {
        $box = $this->box(['Alien']);
        $part = $box->boxsetChildren->first();

        $this->assertSame('Teil 1 von 1', BoxsetParts::label($part));

        $box->update(['is_deleted' => true]);
        $this->assertNull(BoxsetParts::label($part->fresh()));
        $this->assertNull(BoxsetParts::label($this->movie('Solo')));
    }

    public function test_endpoint_returns_labels()
    {
        $box = $this->box(['Alien', 'Aliens']);
        $this->user->watchedMovies()->attach($box->boxsetChildren->last());

        $children = $this->actingAs($this->user)->getJson(route('movies.boxset', $box))->assertOk()->json('children');

        $this->assertSame(['Teil 1 von 2', 'Teil 2 von 2'], array_column($children, 'label'));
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

    public function test_parts_name_their_box_in_search_and_details()
    {
        $part = $this->box(['Alien', 'Aliens'])->boxsetChildren->last();
        $this->actingAs($this->user);

        $this->get(route('dashboard', ['q' => 'Aliens']))->assertOk()->assertSee('Teil 2 von 2 · Die Box');

        foreach (['classic', 'streaming'] as $layout) {
            $this->user->update(['layout' => $layout]);
            $this->get(route('movies.show', $part))->assertOk()->assertSee('Teil 2 von 2')->assertSee('Die Box');
            $this->get(route('movies.show', $part->boxset_parent))->assertOk()->assertSee('Teile dieses Box-Sets')->assertSee('Teil 1 von 2');
        }
    }
}
