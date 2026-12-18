<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Players who join open play online pay a 50% non-refundable down payment.
     * The reference is their receipt; the hold frees the place if they never pay.
     */
    public function up(): void
    {
        Schema::table('open_play_players', function (Blueprint $table) {
            $table->string('reference', 20)->nullable()->unique();
            $table->decimal('down_payment', 10, 2)->nullable();
            $table->timestamp('hold_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('open_play_players', function (Blueprint $table) {
            $table->dropUnique(['reference']);
            $table->dropColumn(['reference', 'down_payment', 'hold_expires_at']);
        });
    }
};
