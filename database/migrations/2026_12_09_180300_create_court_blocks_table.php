<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('court_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('court_id')->constrained('courts')->cascadeOnDelete();
            $table->date('block_date');
            $table->unsignedSmallInteger('start_hour');
            $table->unsignedSmallInteger('hours')->default(1);
            $table->string('reason', 150)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['block_date', 'court_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('court_blocks');
    }
};
