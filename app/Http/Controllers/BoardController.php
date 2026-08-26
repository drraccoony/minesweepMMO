<?php

namespace App\Http\Controllers;

use App\Models\BoardScore;
use App\Models\GameBoard;
use Illuminate\View\View;

class BoardController extends Controller
{
    /**
     * Public leaderboard of player scores for a single board, linked to from
     * a player's game history on their profile page.
     */
    public function leaderboard(GameBoard $board): View
    {
        $scores = BoardScore::where('board_id', $board->id)
            ->with('player:id,username,color')
            ->orderByDesc('score')
            ->get();

        // Flags placed per player, derived from the board's own final state
        // rather than a stored counter — works for every board, including
        // ones backfilled from before live tracking existed.
        $flagsByPlayer = [];
        foreach ($board->flagged ?? [] as $entry) {
            if (! is_array($entry) || ! isset($entry[1])) {
                continue; // legacy entries with no player attribution
            }
            $playerId = (int) $entry[1];
            if ($playerId > 0) {
                $flagsByPlayer[$playerId] = ($flagsByPlayer[$playerId] ?? 0) + 1;
            }
        }
        foreach ($scores as $bs) {
            $bs->flags_placed = $flagsByPlayer[$bs->player_id] ?? 0;
        }

        $previewUrl = route('board.preview', ['token' => $board->ensurePreviewSlug()]);

        return view('board-leaderboard', compact('board', 'scores', 'previewUrl'));
    }
}
