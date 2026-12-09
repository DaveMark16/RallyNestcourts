<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->string('customer_name', 100);
            $table->string('customer_mobile', 20)->nullable();
            $table->string('customer_email', 150)->nullable();
            $table->foreignId('court_id')->constrained('courts')->restrictOnDelete();
            $table->date('booking_date');
            $table->unsignedSmallInteger('start_hour');
            $table->unsignedSmallInteger('hours')->default(1);
            $table->string('source', 10)->default('online');
            $table->string('status', 20)->default('pending');
            $table->decimal('amount', 10, 2)->default(0);
            $table->string('payment_method', 20)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('hold_expires_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['booking_date', 'court_id']);
            $table->index('status');
            $table->index('customer_mobile');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_source_check CHECK (source IN ('online', 'walkin'))");
            DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_status_check CHECK (status IN ('pending', 'paid', 'completed', 'cancelled', 'no_show'))");
            DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_hours_check CHECK (hours >= 1 AND hours <= 12)");
            DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_start_hour_check CHECK (start_hour >= 0 AND start_hour <= 23)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
