<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Waehrung des Kaufpreises als ISO-4217-Code (EUR, USD, ...).
 * DVD Profiler exportiert sie als PurchaseInfo/PurchasePrice@DenominationType.
 * NULL heisst Euro - so bleiben bestehende Preise gueltig.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('movies') || Schema::hasColumn('movies', 'purchase_currency')) {
            return;
        }

        Schema::table('movies', function (Blueprint $table) {
            $table->string('purchase_currency', 3)->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('movies') && Schema::hasColumn('movies', 'purchase_currency')) {
            Schema::table('movies', function (Blueprint $table) {
                $table->dropColumn('purchase_currency');
            });
        }
    }
};
