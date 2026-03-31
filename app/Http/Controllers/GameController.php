<?php

namespace App\Http\Controllers;

use App\Events\CellFlagged;
use App\Events\CellsRevealed;
use App\Events\GameOver;
use App\Events\GameReset;
use App\Models\GameBoard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GameController extends Controller
{
    /** Render the game UI. */
    public function index()
    {
        return view('game');
    }

    /**
     * Return full board state (mines hidden unless game is lost).
     * Creates the board if it doesn't exist yet.
     */
    public function state(): JsonResponse
    {
        $board = DB::transaction(fn () => GameBoard::current());

        $data = [
            'width'      => $board->width,
            'height'     => $board->height,
            'mine_count' => $board->mine_count,
            'status'     => $board->status,
            'revealed'   => $board->revealed ?? [],
            'flagged'    => $board->flagged  ?? [],
        ];

        if ($board->status === 'lost') {
            $data['mines']     = $board->mines;
            $data['detonated'] = null; // already shown via game.over event
        }

        return response()->json($data);
    }

    /**
     * Reveal a cell.  Mines are placed on the first reveal so the first click
     * is always safe.  Triggers BFS flood-reveal for empty cells.
     */
    public function reveal(Request $request, int $x, int $y): JsonResponse
    {
        $result = DB::transaction(function () use ($x, $y) {
            $board = GameBoard::lockForUpdate()->firstOrFail();

            if ($board->status === 'lost' || $board->status === 'won') {
                return ['ok' => false, 'reason' => 'game_over'];
            }

            if ($x < 0 || $x >= $board->width || $y < 0 || $y >= $board->height) {
                return ['ok' => false, 'reason' => 'out_of_bounds'];
            }

            // Defer mine placement until first click so it is always safe
            if ($board->status === 'new') {
                $board->generateMines($x, $y);
                $board->status = 'playing';
            }

            // Build O(1) lookups
            $revMap  = [];
            foreach ($board->revealed ?? [] as [$i, $c]) {
                $revMap[$i] = $c;
            }
            $flagSet = array_flip($board->flagged ?? []);
            $mineSet = array_flip($board->mines   ?? []);

            $idx = $y * $board->width + $x;

            if (array_key_exists($idx, $revMap) || array_key_exists($idx, $flagSet)) {
                return ['ok' => false, 'reason' => 'already_done'];
            }

            // Hit a mine
            if (array_key_exists($idx, $mineSet)) {
                $board->status = 'lost';
                $board->save();

                broadcast(new GameOver($board->mines, $idx));

                return [
                    'ok'        => true,
                    'status'    => 'lost',
                    'mines'     => $board->mines,
                    'detonated' => $idx,
                ];
            }

            // Safe reveal via BFS
            $newCells = $board->floodReveal($x, $y);

            if ($board->isWon()) {
                $board->status = 'won';
            }

            $board->save();

            broadcast(new CellsRevealed($newCells, $board->status));

            return [
                'ok'     => true,
                'status' => $board->status,
                'cells'  => $newCells,
            ];
        });

        return response()->json($result);
    }

    /** Toggle a flag on an unrevealed cell. */
    public function flag(Request $request, int $x, int $y): JsonResponse
    {
        $result = DB::transaction(function () use ($x, $y) {
            $board = GameBoard::lockForUpdate()->firstOrFail();

            if ($board->status !== 'playing' && $board->status !== 'new') {
                return ['ok' => false, 'reason' => 'game_over'];
            }

            if ($x < 0 || $x >= $board->width || $y < 0 || $y >= $board->height) {
                return ['ok' => false, 'reason' => 'out_of_bounds'];
            }

            $idx = $y * $board->width + $x;

            // Can't flag revealed cells
            foreach ($board->revealed ?? [] as [$i]) {
                if ($i === $idx) {
                    return ['ok' => false, 'reason' => 'already_revealed'];
                }
            }

            $flagged     = $board->flagged ?? [];
            $flaggedFlip = array_flip($flagged);

            if (array_key_exists($idx, $flaggedFlip)) {
                unset($flaggedFlip[$idx]);
                $isFlagged = false;
            } else {
                $flaggedFlip[$idx] = 0;
                $isFlagged = true;
            }

            $board->flagged = array_keys($flaggedFlip);
            $board->save();

            broadcast(new CellFlagged($idx, $isFlagged));

            return ['ok' => true, 'idx' => $idx, 'flagged' => $isFlagged];
        });

        return response()->json($result);
    }

    /** Reset the board and start a new game. */
    public function reset(): JsonResponse
    {
        DB::transaction(function () {
            GameBoard::query()->delete();
            $board = GameBoard::createFresh();
            broadcast(new GameReset($board->width, $board->height, $board->mine_count));
        });

        return response()->json(['ok' => true]);
    }
}
