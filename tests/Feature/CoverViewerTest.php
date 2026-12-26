<?php

namespace Tests\Feature;

use App\Models\Movie;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CoverViewerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        app()->setLocale('de');
        $this->withSession(['locale' => 'de']);
    }

    private function movie(string $coverId): Movie
    {
        return Movie::factory()->create(['cover_id' => $coverId, 'in_collection' => true, 'collection_type' => 'Film', 'trailer_url' => 'https://youtu.be/x']);
    }

    public function test_back_cover_from_dvd_profiler()
    {
        Storage::disk('public')->put('covers/123f.jpg', 'f');
        Storage::disk('public')->put('covers/123b.jpg', 'b');
        Storage::disk('public')->put('covers/tmdb_9.jpg', 'x');
        Storage::disk('public')->put('covers/abcf.png', 'f');
        Storage::disk('public')->put('covers/abcb.png', 'b');

        $this->assertSame('/media/covers/123b.jpg', $this->movie('123')->back_cover_url);
        $this->assertSame('/media/covers/abcb.png', $this->movie('covers/abcf.png')->back_cover_url);
        $this->assertNull($this->movie('covers/tmdb_9.jpg')->back_cover_url);
        $this->assertNull($this->movie('456')->back_cover_url);
    }

    public function test_cover_opens_in_both_layouts()
    {
        Storage::disk('public')->put('covers/123f.jpg', 'f');
        Storage::disk('public')->put('covers/123b.jpg', 'b');
        $movie = $this->movie('123');
        $user = User::factory()->create();

        foreach (['classic', 'streaming'] as $layout) {
            $user->update(['layout' => $layout]);
            $this->actingAs($user)->get(route('movies.show', $movie))->assertOk()
                ->assertSee("\$dispatch('open-cover'", false)
                ->assertSee('123b.jpg', false);
        }
        $this->get(route('movies.details', $movie))->assertOk()->assertSee('open-cover', false)->assertSee('123b.jpg', false);
    }

    public function test_back_cover_is_shown_next_to_front_not_as_background()
    {
        Storage::disk('public')->put('covers/123f.jpg', 'f');
        Storage::disk('public')->put('covers/123b.jpg', 'b');
        $movie = $this->movie('123');

        $this->assertNull($movie->backdrop_url);
        $this->get(route('movies.details', $movie))->assertOk()
            ->assertSee('src="/media/covers/123b.jpg"', false)
            ->assertSee("open-cover', { index: 1 }", false);
    }

    public function test_no_viewer_without_cover()
    {
        $this->get(route('movies.details', $this->movie('nichts')))->assertOk()->assertDontSee('x-teleport', false);
    }
}
