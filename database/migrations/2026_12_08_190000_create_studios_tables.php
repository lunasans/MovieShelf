<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Studios (Produktionsfirmen) pro Titel, filterbar ueber eine eigene Tabelle,
 * dazu das Label der Disc (DVD Profiler: MediaCompanies) als reiner Text.
 *
 * Filme aus TMDb haben die Produktionsfirmen schon in tmdb_json
 * (production_companies) - die werden hier einmalig uebernommen.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('studios')) {
            Schema::create('studios', function (Blueprint $table) {
                $table->id();
                $table->string('name', 190)->unique();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('movie_studio')) {
            Schema::create('movie_studio', function (Blueprint $table) {
                $table->unsignedBigInteger('movie_id');
                $table->unsignedBigInteger('studio_id');
                $table->unsignedSmallInteger('sort_order')->default(0);

                $table->primary(['movie_id', 'studio_id']);
                $table->index('studio_id', 'idx_movie_studio_studio');
                $table->foreign('movie_id')->references('id')->on('movies')->onDelete('cascade');
                $table->foreign('studio_id')->references('id')->on('studios')->onDelete('cascade');
            });
        }

        if (Schema::hasTable('movies') && ! Schema::hasColumn('movies', 'media_company')) {
            Schema::table('movies', function (Blueprint $table) {
                $table->string('media_company', 190)->nullable();
            });
        }

        $this->backfillFromTmdb();
    }

    public function down(): void
    {
        Schema::dropIfExists('movie_studio');
        Schema::dropIfExists('studios');

        if (Schema::hasTable('movies') && Schema::hasColumn('movies', 'media_company')) {
            Schema::table('movies', function (Blueprint $table) {
                $table->dropColumn('media_company');
            });
        }
    }

    private function backfillFromTmdb(): void
    {
        if (! Schema::hasTable('movies') || ! Schema::hasColumn('movies', 'tmdb_json')) {
            return;
        }

        $ids = [];
        DB::table('movies')->whereNotNull('tmdb_json')->select(['id', 'tmdb_json'])->orderBy('id')
            ->chunk(200, function ($movies) use (&$ids) {
                foreach ($movies as $movie) {
                    $json = json_decode((string) $movie->tmdb_json, true);
                    $names = collect($json['production_companies'] ?? [])
                        ->pluck('name')->map(fn ($n) => trim((string) $n))->filter()->unique()->values();

                    if ($names->isEmpty() || DB::table('movie_studio')->where('movie_id', $movie->id)->exists()) {
                        continue;
                    }

                    foreach ($names as $i => $name) {
                        $name = mb_substr($name, 0, 190);
                        if (! isset($ids[$name])) {
                            $ids[$name] = DB::table('studios')->where('name', $name)->value('id')
                                ?? DB::table('studios')->insertGetId(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
                        }
                        DB::table('movie_studio')->insertOrIgnore([
                            'movie_id' => $movie->id, 'studio_id' => $ids[$name], 'sort_order' => $i,
                        ]);
                    }
                }
            });
    }
};
