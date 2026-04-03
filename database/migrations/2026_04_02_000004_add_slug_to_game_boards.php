<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_boards', function (Blueprint $table) {
            $table->string('slug', 10)->nullable()->unique()->after('is_current');
            $table->unsignedBigInteger('owner_id')->nullable()->after('slug');
        });
    }

    public function down(): void
    {
        Schema::table('game_boards', function (Blueprint $table) {
            $table->dropColumn(['slug', 'owner_id']);
        });
    }
};
