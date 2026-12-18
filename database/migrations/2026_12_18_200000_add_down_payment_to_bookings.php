<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Online bookings pay a 50% non-refundable down payment. The rest is paid
     * at the counter; balance_paid_at records when.
     * Null down_payment means the booking was paid in full (older bookings).
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->decimal('down_payment', 10, 2)->nullable();
            $table->timestamp('balance_paid_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['down_payment', 'balance_paid_at']);
        });
    }
};
