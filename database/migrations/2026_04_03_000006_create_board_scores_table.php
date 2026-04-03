<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('board_scores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('board_id');
            $table->unsignedBigInteger('player_id');
            $table->integer('score')->default(0);
            $table->integer('cells_cleared')->default(0);
            $table->integer('win_flag_bonus')->nullable();
            $table->timestamps();
            $table->unique(['board_id', 'player_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('board_scores');
    }
};
