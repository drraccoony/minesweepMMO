<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_boards', function (Blueprint $table) {
            $table->string('name', 40)->nullable()->after('slug');
            $table->boolean('chording_enabled')->default(true)->after('mutations');
        });
    }

    public function down(): void
    {
        Schema::table('game_boards', function (Blueprint $table) {
            $table->dropColumn(['name', 'chording_enabled']);
        });
    }
};
