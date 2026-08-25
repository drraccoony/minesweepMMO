<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_bans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('board_id');
            $table->unsignedBigInteger('player_id');
            $table->timestamps();
            $table->unique(['board_id', 'player_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_bans');
    }
};
