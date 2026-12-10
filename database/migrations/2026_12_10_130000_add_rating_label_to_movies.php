<?php

use App\Support\AgeRating;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Auslaendische Altersfreigaben im Original ("PG-13", Land).
 */
return new class extends Migration
{
    /** Frueher wurden US-Serienfreigaben stillschweigend in ein FSK-Alter umgerechnet. */
    private const OLD_US_AGES = ['TV-Y' => 0, 'TV-Y7' => 6, 'TV-G' => 0, 'TV-PG' => 6, 'TV-14' => 12, 'TV-MA' => 16];

    public function up(): void
    {
        if (! Schema::hasTable('movies')) {
            return;
        }

        if (! Schema::hasColumn('movies', 'rating_label')) {
            Schema::table('movies', function (Blueprint $table) {
                $table->string('rating_label', 30)->nullable();
                $table->string('rating_country', 2)->nullable();
            });
        }

        if (Schema::hasColumn('movies', 'tmdb_json')) {
            $this->backfillFromTmdb();
        }
    }

    private function backfillFromTmdb(): void
    {
        DB::table('movies')->whereNotNull('tmdb_json')->select(['id', 'tmdb_json', 'rating_age'])
            ->chunkById(200, function ($movies) {
                foreach ($movies as $movie) {
                    $details = json_decode((string) $movie->tmdb_json, true);
                    $rating = is_array($details) ? AgeRating::fromTmdb($details) : null;

                    // Deutsche Freigaben stehen schon da
                    if ($rating === null || $rating['rating_label'] === null) {
                        continue;
                    }

                    // Nur leere oder frueher umgerechnete Werte ersetzen,
                    // nichts aus DVD Profiler oder von Hand
                    $converted = self::OLD_US_AGES[$rating['rating_label']] ?? null;
                    if ($movie->rating_age === null || (int) $movie->rating_age === $converted) {
                        DB::table('movies')->where('id', $movie->id)->update($rating + ['updated_at' => now()]);
                    }
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasTable('movies') && Schema::hasColumn('movies', 'rating_label')) {
            Schema::table('movies', function (Blueprint $table) {
                $table->dropColumn(['rating_label', 'rating_country']);
            });
        }
    }
};
