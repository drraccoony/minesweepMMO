<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('board_scores', function (Blueprint $table) {
            $table->unsignedInteger('mines_hit')->default(0)->after('win_flag_bonus');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('board_scores', function (Blueprint $table) {
            $table->dropColumn('mines_hit');
        });
    }
};
