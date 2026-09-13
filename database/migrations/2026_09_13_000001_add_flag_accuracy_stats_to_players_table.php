<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->unsignedInteger('correct_flags')->default(0)->after('lifetime_cells_cleared');
            $table->unsignedInteger('incorrect_flags')->default(0)->after('correct_flags');
        });
    }

    public function down(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->dropColumn(['correct_flags', 'incorrect_flags']);
        });
    }
};
