<?php

use App\Casts\PackedRevealedCast;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Convert `revealed` from a JSON array (which grows — and gets slower to
     * encode/decode — for the life of a board) to a fixed-size packed buffer
     * (hex-encoded text; see PackedRevealedCast) sized by board area. Only a
     * handful of rows ever exist (the current public board, private rooms,
     * and history), so this runs as a normal migration rather than a
     * maintenance-window job. A 500x500 board's buffer is ~2.4MB of hex text,
     * comfortably under mediumText's 16MB cap on every supported DB engine.
     */
    public function up(): void
    {
        Schema::table('game_boards', function (Blueprint $table) {
            $table->mediumText('revealed_packed')->nullable()->after('revealed');
        });

        DB::table('game_boards')->select(['id', 'width', 'height', 'revealed'])->orderBy('id')->cursor()->each(function ($row) {
            $pairs = json_decode($row->revealed ?? '[]', true) ?? [];
            $packed = PackedRevealedCast::pack($pairs, (int) $row->width, (int) $row->height);
            DB::table('game_boards')->where('id', $row->id)->update(['revealed_packed' => $packed]);
        });

        Schema::table('game_boards', function (Blueprint $table) {
            $table->dropColumn('revealed');
        });

        Schema::table('game_boards', function (Blueprint $table) {
            $table->renameColumn('revealed_packed', 'revealed');
        });
    }

    public function down(): void
    {
        Schema::table('game_boards', function (Blueprint $table) {
            $table->json('revealed_json')->nullable()->after('revealed');
        });

        DB::table('game_boards')->select(['id', 'width', 'height', 'revealed'])->orderBy('id')->cursor()->each(function ($row) {
            $pairs = PackedRevealedCast::unpack($row->revealed, (int) $row->width, (int) $row->height);
            DB::table('game_boards')->where('id', $row->id)->update(['revealed_json' => json_encode($pairs)]);
        });

        Schema::table('game_boards', function (Blueprint $table) {
            $table->dropColumn('revealed');
        });

        Schema::table('game_boards', function (Blueprint $table) {
            $table->renameColumn('revealed_json', 'revealed');
        });
    }
};
