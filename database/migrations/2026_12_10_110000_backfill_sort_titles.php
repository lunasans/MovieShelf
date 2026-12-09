<?php

use App\Support\SortTitle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('movies', 'sort_title')) {
            SortTitle::backfill();
        }
    }

    public function down(): void
    {
        // Die Spalte selbst entfernt add_movie_sorting.
    }
};
