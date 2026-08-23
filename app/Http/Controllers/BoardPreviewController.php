<?php

namespace App\Http\Controllers;

use App\Models\BoardScore;
use App\Models\GameBoard;
use App\Models\Player;
use Illuminate\View\View;

class BoardPreviewController extends Controller
{
    /**
     * Public, read-only snapshot of a board's final state. No session,
     * authentication, or write access is involved — the board data is
     * embedded once at render time and nothing here can mutate it.
     */
    public function show(string $token): View
    {
        $board = GameBoard::where('preview_slug', $token)->firstOrFail();

        $rawFlagged = $board->flagged ?? [];
        $flaggedForClient = [];
        if (! empty($rawFlagged) && is_array($rawFlagged[0])) {
            $players = Player::whereIn('id', array_unique(array_column($rawFlagged, 1)))
                ->get()->keyBy('id');
            $flaggedForClient = array_map(function ($entry) use ($players) {
                $player = $players[$entry[1]] ?? null;

                return [$entry[0], $player?->color ?? '#94a3b8', $player?->username ?? '?', (bool) ($entry[3] ?? false)];
            }, $rawFlagged);
        }

        $topScore = BoardScore::where('board_id', $board->id)
            ->orderByDesc('score')
            ->with('player')
            ->first();

        return view('board-preview', [
            'board' => $board,
            'boardState' => [
                'width' => $board->width,
                'height' => $board->height,
                'mine_count' => $board->mine_count,
                'status' => $board->status,
                'revealed' => array_map(fn ($e) => [$e[0], $e[1]], $board->revealed ?? []),
                'flagged' => $flaggedForClient,
            ],
            'mutations' => $board->mutations ?? [],
            'playerCount' => BoardScore::where('board_id', $board->id)->count(),
            'topScore' => $topScore,
        ]);
    }
}
