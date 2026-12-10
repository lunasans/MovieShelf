<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BarcodeScannerTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_fields_offer_the_scanner()
    {
        $this->get(route('dashboard'))->assertOk()->assertSee('data-barcode-scan=', false);

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get(route('admin.movies.index'))->assertOk()->assertSee('data-barcode-scan=', false);
    }

    public function test_camera_is_allowed_for_the_site_itself_only()
    {
        $policy = $this->get(route('impressum'))->headers->get('Permissions-Policy');

        $this->assertStringContainsString('camera=(self)', $policy);
        $this->assertStringContainsString('microphone=()', $policy);
    }
}
