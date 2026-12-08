<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Restliche Angaben aus dem DVD-Profiler-Export.
 * Eigene Spalten fuer das, was man suchen oder von Hand pflegen will
 * (Originaltitel, Produktionslaender, Erscheinungsdatum, Notizen); alles
 * Uebrige (Bild/Ton, Extras, Discs, Crew, Bewertung, Tags, Ereignisse,
 * Verleih, Links) als JSON in profiler_details.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('movies') && ! Schema::hasColumn('movies', 'original_title')) {
            Schema::table('movies', function (Blueprint $table) {
                $table->string('original_title', 255)->nullable();
                $table->string('countries', 190)->nullable();
                $table->date('release_date')->nullable();
                $table->text('notes')->nullable();
                $table->json('profiler_details')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('movies') && Schema::hasColumn('movies', 'original_title')) {
            Schema::table('movies', function (Blueprint $table) {
                $table->dropColumn(['original_title', 'countries', 'release_date', 'notes', 'profiler_details']);
            });
        }
    }
};
