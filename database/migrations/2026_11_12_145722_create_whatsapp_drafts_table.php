<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('whatsapp_drafts', function (Blueprint $table) {
            $table->id();
            $table->string('customer_name');
            $table->string('customer_phone');
            $table->text('notes')->nullable();
            $table->timestamp('date');
            $table->integer('total');
            $table->enum('status', [
                'accepted',
                'rejected',
                'expired',
                'pending'
            ])->default('pending');
            $table->string('client_token', 64)->unique()->nullable();
            $table->uuid('tracking_token')->unique()->nullable();
            $table->timestamps();
        });

        // orders table exists by now — attach the FK here to respect migration order
        Schema::table('orders', function (Blueprint $table) {
            $table->foreign('whatsapp_draft_id')->references('id')->on('whatsapp_drafts')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['whatsapp_draft_id']);
        });

        Schema::dropIfExists('whatsapp_drafts');
    }
};
