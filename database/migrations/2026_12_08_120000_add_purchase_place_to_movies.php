<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kaufort (z.B. "Amazon", "Saturn") als Ergaenzung zu Kaufdatum und -preis.
 * DVD Profiler exportiert ihn als PurchaseInfo/PurchasePlace.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('movies') || Schema::hasColumn('movies', 'purchase_place')) {
            return;
        }

        Schema::table('movies', function (Blueprint $table) {
            $table->string('purchase_place', 120)->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('movies') && Schema::hasColumn('movies', 'purchase_place')) {
            Schema::table('movies', function (Blueprint $table) {
                $table->dropColumn('purchase_place');
            });
        }
    }
};
