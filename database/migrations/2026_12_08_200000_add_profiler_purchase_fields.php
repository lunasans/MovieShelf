<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Weitere Kauf- und Besitzfelder aus dem DVD-Profiler-Export:
 * UPC/EAN, Huelle (CaseType), UVP (SRP) mit Waehrung, "zaehlt als" (CountAs),
 * Website des Kauforts und die Prioritaet von Wunschlisten-Eintraegen.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('movies') && ! Schema::hasColumn('movies', 'upc')) {
            Schema::table('movies', function (Blueprint $table) {
                $table->string('upc', 32)->nullable();
                $table->string('case_type', 60)->nullable();
                $table->decimal('srp', 10, 2)->nullable();
                $table->string('srp_currency', 3)->nullable();
                $table->unsignedSmallInteger('count_as')->nullable();
                $table->string('purchase_place_url', 255)->nullable();
            });
        }

        if (Schema::hasTable('external_movies') && ! Schema::hasColumn('external_movies', 'wish_priority')) {
            Schema::table('external_movies', function (Blueprint $table) {
                $table->unsignedTinyInteger('wish_priority')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('movies') && Schema::hasColumn('movies', 'upc')) {
            Schema::table('movies', function (Blueprint $table) {
                $table->dropColumn(['upc', 'case_type', 'srp', 'srp_currency', 'count_as', 'purchase_place_url']);
            });
        }

        if (Schema::hasTable('external_movies') && Schema::hasColumn('external_movies', 'wish_priority')) {
            Schema::table('external_movies', function (Blueprint $table) {
                $table->dropColumn('wish_priority');
            });
        }
    }
};
