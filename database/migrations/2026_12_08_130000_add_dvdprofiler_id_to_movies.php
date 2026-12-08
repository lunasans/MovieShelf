<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DVD-Profiler-ID je Film.
 *
 * Der Import hat Filme bisher an der Sammlungsnummer wiedererkannt und sie als
 * Film-ID verwendet. Neben TMDb-Filmen geht das schief: eine belegte ID wurde
 * ueberschrieben, und derselbe Film kam doppelt. Ab jetzt erkennt der Import
 * Filme an dieser Spalte, und der Vollabgleich sperrt nur Filme, die sie haben.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('movies')) {
            return;
        }

        if (! Schema::hasColumn('movies', 'dvdprofiler_id')) {
            Schema::table('movies', function (Blueprint $table) {
                $table->string('dvdprofiler_id', 64)->nullable();
                $table->unique('dvdprofiler_id', 'uniq_movies_dvdprofiler_id');
            });
        }

        // Bisherige Importe nachtragen: der Import hat die DVD-Profiler-ID in
        // cover_id geschrieben. Die hat die Form einer UPC/EAN mit optionalem
        // Disc-Suffix ("4010232012345.4"). TMDb- und Upload-Cover sind Pfade
        // ("covers/abc.jpg") oder TMDb-Referenzen und fallen nicht darunter.
        $seen = DB::table('movies')->whereNotNull('dvdprofiler_id')->pluck('dvdprofiler_id')->flip();

        DB::table('movies')
            ->whereNull('dvdprofiler_id')
            ->whereNotNull('cover_id')
            ->orderBy('id')
            ->select('id', 'cover_id')
            ->each(function ($movie) use (&$seen) {
                $id = trim((string) $movie->cover_id);
                if (! preg_match('/^\d{8,14}(\.\d+)?$/', $id) || isset($seen[$id])) {
                    return;
                }
                $seen[$id] = true;
                DB::table('movies')->where('id', $movie->id)->update(['dvdprofiler_id' => $id]);
            });
    }

    public function down(): void
    {
        if (Schema::hasTable('movies') && Schema::hasColumn('movies', 'dvdprofiler_id')) {
            Schema::table('movies', function (Blueprint $table) {
                $table->dropUnique('uniq_movies_dvdprofiler_id');
                $table->dropColumn('dvdprofiler_id');
            });
        }
    }
};
