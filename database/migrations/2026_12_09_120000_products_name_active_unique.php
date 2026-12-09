<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * MySQL has no partial unique indexes. A stored generated column that is
     * NULL for soft-deleted rows lets the unique index ignore them, so a
     * deleted product's name can be reused by an active one.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['name']);
            $table->string('name_active')->nullable()
                ->storedAs('IF(deleted_at IS NULL, name, NULL)');
            $table->unique('name_active');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['name_active']);
            $table->dropColumn('name_active');
            $table->unique('name');
        });
    }
};
