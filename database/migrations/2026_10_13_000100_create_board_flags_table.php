<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per flag, so placing, removing and checking a flag touches only
     * that cell instead of rewriting the board's `flagged` JSON blob. Boards
     * created before this migration keep their JSON flags (`flags_table` is
     * false for them).
     *
     * `is_mine` is denormalised so the "every mine is flagged" win check is a
     * single indexed count rather than a scan over the board's mines.
     */
    public function up(): void
    {
        Schema::create('board_flags', function (Blueprint $table) {
            $table->unsignedBigInteger('board_id');
            $table->unsignedInteger('idx');
            $table->unsignedBigInteger('player_id');
            $table->unsignedBigInteger('placed_at');
            $table->boolean('detonated')->default(false);
            $table->boolean('is_mine')->default(false);

            $table->primary(['board_id', 'idx']);
            $table->index(['board_id', 'player_id']);
            $table->index(['board_id', 'is_mine']);
        });

        Schema::table('game_boards', function (Blueprint $table) {
            $table->boolean('flags_table')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('game_boards', function (Blueprint $table) {
            $table->dropColumn('flags_table');
        });

        Schema::dropIfExists('board_flags');
    }
};
