<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->unsignedInteger('games_played')->default(0)->after('win_flag_bonus');
            $table->unsignedInteger('games_won')->default(0)->after('games_played');
            $table->unsignedInteger('mines_hit')->default(0)->after('games_won');
            $table->integer('best_score')->nullable()->after('mines_hit');
            $table->unsignedBigInteger('lifetime_cells_cleared')->default(0)->after('best_score');
        });
    }

    public function down(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->dropColumn(['games_played', 'games_won', 'mines_hit', 'best_score', 'lifetime_cells_cleared']);
        });
    }
};
