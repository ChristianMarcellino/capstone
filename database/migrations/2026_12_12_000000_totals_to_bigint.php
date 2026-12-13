<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * price allows up to int32 max and quantities up to 999 — int32 totals
     * overflow. bigint gives ~9.2 quintillion headroom.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->bigInteger('total')->change();
        });

        Schema::table('whatsapp_drafts', function (Blueprint $table) {
            $table->bigInteger('total')->change();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->integer('total')->change();
        });

        Schema::table('whatsapp_drafts', function (Blueprint $table) {
            $table->integer('total')->change();
        });
    }
};
