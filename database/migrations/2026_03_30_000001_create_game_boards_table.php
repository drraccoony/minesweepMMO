<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_boards', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('width')->default(200);
            $table->unsignedSmallInteger('height')->default(100);
            $table->unsignedInteger('mine_count')->default(3600);
            $table->json('mines');          // list of mine indices          [idx, ...]
            $table->json('revealed');       // list of [idx, count] pairs   [[idx, count], ...]
            $table->json('flagged');        // list of flagged indices       [idx, ...]
            $table->string('status', 20)->default('new'); // new|playing|won|lost
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_boards');
    }
};
