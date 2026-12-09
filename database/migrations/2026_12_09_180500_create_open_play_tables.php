<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('open_play_sessions', function (Blueprint $table) {
            $table->id();
            $table->date('session_date');
            $table->unsignedSmallInteger('start_hour');
            $table->unsignedSmallInteger('hours')->default(2);
            $table->decimal('fee', 10, 2)->default(150);
            $table->unsignedSmallInteger('max_players')->default(24);
            $table->string('status', 20)->default('open');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('session_date');
        });

        Schema::create('open_play_session_courts', function (Blueprint $table) {
            $table->foreignId('open_play_session_id')->constrained('open_play_sessions')->cascadeOnDelete();
            $table->foreignId('court_id')->constrained('courts')->restrictOnDelete();
            $table->primary(['open_play_session_id', 'court_id']);
        });

        Schema::create('open_play_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('open_play_session_id')->constrained('open_play_sessions')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('mobile', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('source', 10)->default('walkin');
            $table->string('status', 20)->default('pending');
            $table->decimal('amount', 10, 2)->default(0);
            $table->string('payment_method', 20)->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->unsignedSmallInteger('queue_position')->nullable();
            $table->unsignedSmallInteger('games_played')->default(0);
            $table->timestamps();

            $table->index(['open_play_session_id', 'status']);
        });

        Schema::create('open_play_games', function (Blueprint $table) {
            $table->id();
            $table->foreignId('open_play_session_id')->constrained('open_play_sessions')->cascadeOnDelete();
            $table->foreignId('court_id')->constrained('courts')->restrictOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });

        Schema::create('open_play_game_players', function (Blueprint $table) {
            $table->foreignId('open_play_game_id')->constrained('open_play_games')->cascadeOnDelete();
            $table->foreignId('open_play_player_id')->constrained('open_play_players')->cascadeOnDelete();
            $table->unsignedTinyInteger('team')->nullable();
            $table->primary(['open_play_game_id', 'open_play_player_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE open_play_sessions ADD CONSTRAINT open_play_sessions_status_check CHECK (status IN ('open', 'closed', 'cancelled'))");
            DB::statement("ALTER TABLE open_play_players ADD CONSTRAINT open_play_players_status_check CHECK (status IN ('pending', 'paid', 'cancelled'))");
            DB::statement("ALTER TABLE open_play_players ADD CONSTRAINT open_play_players_source_check CHECK (source IN ('online', 'walkin'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('open_play_game_players');
        Schema::dropIfExists('open_play_games');
        Schema::dropIfExists('open_play_players');
        Schema::dropIfExists('open_play_session_courts');
        Schema::dropIfExists('open_play_sessions');
    }
};
