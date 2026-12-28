<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Tests\TestCase;

class CsrfMiddlewareTest extends TestCase
{
    /**
     * Benennt Laravel seine CSRF-Middleware um, greift das "replace" in
     * bootstrap/app.php ohne Fehlermeldung nicht mehr.
     */
    public function test_eigene_csrf_pruefung_ersetzt_die_von_laravel(): void
    {
        $web = $this->app->make(Kernel::class)->getMiddlewareGroups()['web'];

        $this->assertContains(VerifyCsrfToken::class, $web);
        $this->assertNotContains(PreventRequestForgery::class, $web);
    }
}
