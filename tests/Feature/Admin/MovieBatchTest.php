<?php

namespace Tests\Feature\Admin;

use App\Models\Movie;
use App\Models\Setting;
use App\Models\User;
use App\Support\BatchFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MovieBatchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    private function movies(int $count = 3, array $attributes = [])
    {
        return Movie::factory()->count($count)->create(['user_id' => $this->admin->id, 'collection_type' => 'Film', ...$attributes]);
    }

    private function batch(array $data)
    {
        return $this->actingAs($this->admin)->from(route('admin.movies.index'))->post(route('admin.movies.batch'), $data);
    }

    public static function changes(): array
    {
        return [
            ['collection_type', 'Serie'],
            ['tag', '4K'],
            ['disc_location', 'Regal 3'],
            ['condition', 'good'],
            ['edition', 'Steelbook'],
            ['case_type', 'Digipak'],
            ['media_company', 'Paramount'],
            ['purchase_place', 'Saturn'],
            ['region_code', '2'],
            ['genre', 'Horror, Komödie'],
        ];
    }

    #[DataProvider('changes')]
    public function test_sets_field_only_on_selected_movies(string $field, string $value)
    {
        [$a, $b, $other] = $this->movies()->all();
        $before = $other->fresh()->{$field};

        $this->batch(['action' => 'set', 'field' => $field, 'value' => $value, 'ids' => "{$a->id},{$b->id}"])->assertSessionHas('success');

        $this->assertSame($value, $a->fresh()->{$field});
        $this->assertSame($value, $b->fresh()->{$field});
        $this->assertSame($before, $other->fresh()->{$field});
    }

    public function test_every_batch_field_is_covered()
    {
        $this->assertEqualsCanonicalizing(array_keys(BatchFields::all()), array_column(self::changes(), 0));
    }

    public function test_empty_value_clears_the_field()
    {
        $movie = $this->movies(1, ['disc_location' => 'Regal 1'])->first();

        $this->batch(['action' => 'set', 'field' => 'disc_location', 'value' => '', 'ids' => (string) $movie->id])->assertSessionHas('success');

        $this->assertNull($movie->fresh()->disc_location);
    }

    public function test_type_cannot_be_cleared_or_invalid()
    {
        $movie = $this->movies(1)->first();

        foreach (['', 'Blu-ray'] as $value) {
            $this->batch(['action' => 'set', 'field' => 'collection_type', 'value' => $value, 'ids' => (string) $movie->id])->assertSessionHasErrors('value');
        }

        $this->assertSame('Film', $movie->fresh()->collection_type);
    }

    public function test_other_columns_cannot_be_set()
    {
        $movie = $this->movies(1, ['title' => 'Alien'])->first();

        $this->batch(['action' => 'set', 'field' => 'title', 'value' => 'X', 'ids' => (string) $movie->id])->assertSessionHasErrors('field');

        $this->assertSame('Alien', $movie->fresh()->title);
    }

    public function test_delete_and_restore_still_work()
    {
        $ids = $this->movies(2)->pluck('id');

        $this->batch(['action' => 'delete', 'ids' => $ids->join(',')]);
        $this->assertSame(2, Movie::where('is_deleted', true)->count());

        $this->batch(['action' => 'restore', 'ids' => $ids->all()]);
        $this->assertSame(0, Movie::where('is_deleted', true)->count());
    }

    public function test_more_than_a_thousand_movies()
    {
        $this->movies(1, ['tag' => null]);
        $row = (array) \DB::table('movies')->first();
        unset($row['id']);
        \DB::table('movies')->insert(array_fill(0, 600, ['collection_no' => null] + $row));
        \DB::table('movies')->insert(array_fill(0, 600, ['collection_no' => null] + $row));

        $this->batch(['action' => 'set', 'field' => 'tag', 'value' => 'DVD', 'ids' => Movie::pluck('id')->join(',')])->assertSessionHas('success');

        $this->assertSame(1201, Movie::where('tag', 'DVD')->count());
    }

    public function test_change_reaches_the_delta_sync()
    {
        $movie = $this->movies(1)->first();
        Movie::whereKey($movie->id)->toBase()->update(['updated_at' => '2020-01-01 00:00:00']);

        $this->batch(['action' => 'set', 'field' => 'tag', 'value' => 'DVD', 'ids' => (string) $movie->id]);

        $this->assertTrue($movie->fresh()->updated_at->isToday());
    }

    public function test_all_hits_of_a_search_can_be_selected()
    {
        Setting::set('items_per_page', 5);
        $hits = Movie::factory()->count(7)->sequence(fn ($s) => ['title' => "Staffel {$s->index}"])->create(['user_id' => $this->admin->id]);
        $this->movies(2, ['title' => 'Anderes']);

        $response = $this->actingAs($this->admin)->get(route('admin.movies.index', ['q' => 'Staffel']));

        $this->assertEqualsCanonicalizing($hits->pluck('id')->all(), $response->viewData('allIds')->all());
        $response->assertSee('Alle 7 markieren');
        // Beim Blaettern bleibt die Suche erhalten
        $response->assertSee('q=Staffel', false);
    }

    public function test_type_of_a_boxset_applies_to_its_parts()
    {
        $box = Movie::factory()->create(['collection_type' => 'Film']);
        $part = Movie::factory()->create(['collection_type' => 'Film', 'boxset_parent' => $box->id]);

        $this->actingAs($this->admin)->post(route('admin.movies.batch'), ['action' => 'set', 'ids' => (string) $box->id, 'field' => 'collection_type', 'value' => 'Serie'])->assertSessionHasNoErrors();

        $this->assertSame('Serie', $part->fresh()->collection_type);
    }

    public function test_non_admin_is_rejected()
    {
        $movie = $this->movies(1)->first();

        $this->actingAs(User::factory()->create())->post(route('admin.movies.batch'), ['action' => 'set', 'field' => 'tag', 'value' => 'DVD', 'ids' => (string) $movie->id]);

        $this->assertNotSame('DVD', $movie->fresh()->tag);
    }
}
