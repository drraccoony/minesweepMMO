<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_boards', function (Blueprint $table) {
            $table->boolean('is_current')->default(false)->after('status');
        });

        // Mark the existing board (if any) as current
        DB::table('game_boards')->update(['is_current' => false]);
        $latest = DB::table('game_boards')->orderByDesc('id')->first();
        if ($latest) {
            DB::table('game_boards')->where('id', $latest->id)->update(['is_current' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('game_boards', function (Blueprint $table) {
            $table->dropColumn('is_current');
        });
    }
};
