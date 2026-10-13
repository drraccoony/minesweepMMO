<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Revealed cells get one row each, so a reveal only reads and writes the
     * cells it touches instead of rewriting a multi-MB blob on the board row.
     * Existing boards keep their packed `revealed` column (`cells_table` is
     * false for them); only boards created after this migration use the table.
     */
    public function up(): void
    {
        Schema::create('board_cells', function (Blueprint $table) {
            $table->unsignedBigInteger('board_id');
            $table->unsignedInteger('idx');
            $table->unsignedTinyInteger('count');
            $table->unsignedBigInteger('player_id')->default(0);

            $table->primary(['board_id', 'idx']);
            $table->index(['board_id', 'player_id']);
        });

        Schema::table('game_boards', function (Blueprint $table) {
            $table->boolean('cells_table')->default(false);
            $table->unsignedInteger('revealed_count')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('game_boards', function (Blueprint $table) {
            $table->dropColumn(['cells_table', 'revealed_count']);
        });

        Schema::dropIfExists('board_cells');
    }
};
