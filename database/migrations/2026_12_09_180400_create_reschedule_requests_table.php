<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reschedule_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('court_id')->constrained('courts')->restrictOnDelete();
            $table->date('requested_date');
            $table->unsignedSmallInteger('requested_start_hour');
            $table->unsignedSmallInteger('requested_hours')->default(1);
            $table->string('reason', 30)->default('other');
            $table->string('status', 20)->default('pending');
            $table->text('staff_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE reschedule_requests ADD CONSTRAINT reschedule_requests_status_check CHECK (status IN ('pending', 'approved', 'declined'))");
            DB::statement("ALTER TABLE reschedule_requests ADD CONSTRAINT reschedule_requests_reason_check CHECK (reason IN ('rain', 'schedule_conflict', 'other'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reschedule_requests');
    }
};
