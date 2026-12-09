<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->decimal('court_rate', 10, 2)->default(300);
            $table->decimal('reschedule_fee', 10, 2)->default(100);
            $table->decimal('open_play_fee', 10, 2)->default(150);
            $table->unsignedSmallInteger('open_hour')->default(5);
            $table->unsignedSmallInteger('close_hour')->default(24);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
