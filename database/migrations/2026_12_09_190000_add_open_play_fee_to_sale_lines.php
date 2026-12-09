<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE sale_lines DROP CONSTRAINT IF EXISTS sale_lines_kind_check');
            DB::statement("ALTER TABLE sale_lines ADD CONSTRAINT sale_lines_kind_check CHECK (kind IN ('court_fee', 'item', 'reschedule_fee', 'open_play_fee'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE sale_lines DROP CONSTRAINT IF EXISTS sale_lines_kind_check');
            DB::statement("ALTER TABLE sale_lines ADD CONSTRAINT sale_lines_kind_check CHECK (kind IN ('court_fee', 'item', 'reschedule_fee'))");
        }
    }
};
