<?php

namespace Tests\Feature;

use App\Models\Movie;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CollectionNumberTest extends TestCase
{
    use RefreshDatabase;

    public function test_collection_number_is_shown_everywhere()
    {
        app()->setLocale('de');
        $this->withSession(['locale' => 'de']);
        $user = User::factory()->create();
        $box = Movie::factory()->create(['title' => 'Die Box', 'collection_no' => 382, 'in_collection' => true, 'collection_type' => 'Film']);
        $part = Movie::factory()->create(['title' => 'Teil', 'collection_no' => 7, 'boxset_parent' => $box->id, 'in_collection' => true, 'collection_type' => 'Film']);
        $loose = Movie::factory()->create(['title' => 'Ohne', 'collection_no' => null, 'in_collection' => true, 'collection_type' => 'Film']);

        foreach (['classic', 'streaming'] as $layout) {
            $user->update(['layout' => $layout]);
            $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('#382')->assertSee('Ohne Nr.');
            $this->get(route('movies.show', $box))->assertOk()->assertSee('#382');
            $this->get(route('movies.show', $loose))->assertOk()->assertSee('Ohne Nr.');
        }

        $this->get(route('movies.details', $box))->assertOk()->assertSee('#382');
        $this->getJson(route('movies.boxset', $box))->assertJsonPath('children.0.number', 7);
    }
}
