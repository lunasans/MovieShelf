<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('movies') && ! Schema::hasColumn('movies', 'sort_title')) {
            Schema::table('movies', function (Blueprint $table) {
                $table->string('sort_title')->nullable();
            });
        }

        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'movie_sort')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('movie_sort', 30)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('movies') && Schema::hasColumn('movies', 'sort_title')) {
            Schema::table('movies', function (Blueprint $table) {
                $table->dropColumn('sort_title');
            });
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'movie_sort')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('movie_sort');
            });
        }
    }
};
