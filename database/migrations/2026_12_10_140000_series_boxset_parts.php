<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Teile von Serien-Boxen sind ebenfalls Serie. updated_at mitziehen, damit
 * der Abgleich der Apps die Aenderung sieht.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('movies') || ! Schema::hasColumn('movies', 'boxset_parent')) {
            return;
        }

        DB::table('movies')->where('collection_type', 'Serie')->orderBy('id')->pluck('id')->chunk(500)
            ->each(fn ($ids) => DB::table('movies')->whereIn('boxset_parent', $ids->values())
                ->where(fn ($q) => $q->where('collection_type', '!=', 'Serie')->orWhereNull('collection_type'))
                ->update(['collection_type' => 'Serie', 'updated_at' => now()]));
    }

    public function down(): void
    {
        // Welche Teile vorher "Film" waren, ist nicht mehr bekannt
    }
};
