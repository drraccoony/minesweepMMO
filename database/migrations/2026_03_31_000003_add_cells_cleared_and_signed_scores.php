<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('players', function (Blueprint $table) {
            // Allow negative scores (mine penalties)
            $table->bigInteger('score')->default(0)->change();
            $table->bigInteger('lifetime_score')->default(0)->change();
            // Track raw cells cleared for milestone calculation (resets each game)
            $table->unsignedBigInteger('cells_cleared')->default(0)->after('lifetime_score');
        });
    }

    public function down(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->unsignedBigInteger('score')->default(0)->change();
            $table->unsignedBigInteger('lifetime_score')->default(0)->change();
            $table->dropColumn('cells_cleared');
        });
    }
};
