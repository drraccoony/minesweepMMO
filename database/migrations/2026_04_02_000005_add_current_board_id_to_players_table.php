<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('players', function (Blueprint $table) {
            // Tracks which game board the player is currently viewing so cursors
            // are scoped per board. null = public game, non-null = private room.
            $table->unsignedBigInteger('current_board_id')->nullable()->after('cursor_y');
        });
    }

    public function down(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->dropColumn('current_board_id');
        });
    }
};
