<?php

use App\Support\TmdbFacts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Originaltitel und Laender stehen bei TMDb-Filmen schon in tmdb_json.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumns('movies', ['tmdb_json', 'original_title', 'countries'])) {
            return;
        }

        DB::table('movies')->whereNotNull('tmdb_json')
            ->select(['id', 'title', 'tmdb_json', 'original_title', 'countries'])
            ->chunkById(200, function ($movies) {
                foreach ($movies as $movie) {
                    $details = json_decode((string) $movie->tmdb_json, true);
                    $facts = is_array($details) ? TmdbFacts::missing($movie, $details) : [];

                    if ($facts !== []) {
                        // updated_at mitziehen, sonst bekommen Desktop- und
                        // Android-App beim Delta-Abgleich nichts davon mit
                        DB::table('movies')->where('id', $movie->id)->update($facts + ['updated_at' => now()]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Ergaenzte Werte bleiben stehen.
    }
};
