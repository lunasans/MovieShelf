<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Geschenk-Angabe aus DVD Profiler (PurchaseInfo/ReceivedAsGift, GiftFrom).
 * Gespeichert wird nur der Name des Schenkenden - E-Mail und Telefon nicht.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('movies') || Schema::hasColumn('movies', 'received_as_gift')) {
            return;
        }

        Schema::table('movies', function (Blueprint $table) {
            $table->boolean('received_as_gift')->default(false);
            $table->string('gift_from', 120)->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('movies') && Schema::hasColumn('movies', 'received_as_gift')) {
            Schema::table('movies', function (Blueprint $table) {
                $table->dropColumn(['received_as_gift', 'gift_from']);
            });
        }
    }
};
