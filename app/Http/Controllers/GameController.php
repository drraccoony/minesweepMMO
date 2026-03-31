<?php

namespace App\Http\Controllers;

use App\Events\CellFlagged;
use App\Events\CellsRevealed;
use App\Events\GameReset;
use App\Events\PlayerTimeout;
use App\Models\GameBoard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GameController extends Controller
{
    public function index()
    {
        if (!session()->has('player_id')) {
            session(['player_id' => Str::uuid()->toString()]);
        }
        return view('game');
    }

    /**
     * Return full board state plus this player's session UUID and active timeout.
     * Creates the board if it doesn't exist yet.
     */
    public function state(): JsonResponse
    {
        if (!session()->has('player_id')) {
            session(['player_id' => Str::uuid()->toString()]);
        }
        $playerId = session('player_id');

        $board = GameBoard::current();

        return response()->json([
            'width'         => $board->width,
            'height'        => $board->height,
            'mine_count'    => $board->mine_count,
            'status'        => $board->status,
            'revealed'      => $board->revealed ?? [],
            'flagged'       => $board->flagged  ?? [],
            'player_id'     => $playerId,
            'timeout_until' => Cache::get("minesweeper:timeout:{$playerId}"),
        ]);
    }

    /**
     * Reveal a cell.
     *
     * - First click places mines (safe-start guarantee).
     * - BFS flood-reveal for empty cells, chunked into ≤500-cell broadcast
     *   messages to stay under the 10 KB Reverb limit (~5 KB per message).
     * - Hitting a mine gives THIS player a 3-minute timeout;
     *   the board keeps running for everyone else.
     */
    public function reveal(Request $request, int $x, int $y): JsonResponse
    {
        $playerId = session('player_id');
        if (!$playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session']);
        }

        // Reject timed-out players before touching the DB
        $timeoutUntil = Cache::get("minesweeper:timeout:{$playerId}");
        if ($timeoutUntil && $timeoutUntil > time()) {
            return response()->json(['ok' => false, 'reason' => 'timeout', 'until' => $timeoutUntil]);
        }

        // ── DB transaction: board reads/writes only, no external I/O ─────────
        ['result' => $result, 'events' => $events] = DB::transaction(function () use ($x, $y) {
            $board = GameBoard::lockForUpdate()->firstOrFail();

            if ($board->status === 'won') {
                return ['result' => ['ok' => false, 'reason' => 'game_over'], 'events' => []];
            }
            if ($x < 0 || $x >= $board->width || $y < 0 || $y >= $board->height) {
                return ['result' => ['ok' => false, 'reason' => 'out_of_bounds'], 'events' => []];
            }

            if ($board->status === 'new') {
                $board->generateMines($x, $y);
                $board->status = 'playing';
            }

            $revMap = [];
            foreach ($board->revealed ?? [] as [$i, $c]) {
                $revMap[$i] = $c;
            }
            $flagSet = array_flip($board->flagged ?? []);
            $mineSet = array_flip($board->mines   ?? []);
            $idx     = $y * $board->width + $x;

            if (array_key_exists($idx, $revMap) || array_key_exists($idx, $flagSet)) {
                return ['result' => ['ok' => false, 'reason' => 'already_done'], 'events' => []];
            }

            // Mine hit — handle outside transaction (cache write, broadcast)
            if (array_key_exists($idx, $mineSet)) {
                return ['result' => ['__mine_hit' => true, 'idx' => $idx], 'events' => []];
            }

            // Safe BFS reveal
            $newCells = $board->floodReveal($x, $y);
            if ($board->isWon()) {
                $board->status = 'won';
            }
            $board->save();

            // Chunk into ≤500 cells per message (~5 KB << 10 KB Reverb limit)
            $chunks = array_chunk($newCells, 500);
            $events = [];
            foreach ($chunks as $i => $chunk) {
                $isLast   = ($i === count($chunks) - 1);
                $events[] = new CellsRevealed($chunk, $isLast ? $board->status : 'playing');
            }

            return [
                'result' => ['ok' => true, 'status' => $board->status, 'cells' => $newCells],
                'events' => $events,
            ];
        });
        // ─────────────────────────────────────────────────────────────────────

        // Mine hit: write timeout to cache and broadcast outside the transaction
        if ($result['__mine_hit'] ?? false) {
            $until = time() + 180; // 3-minute cooldown
            Cache::put("minesweeper:timeout:{$playerId}", $until, 180);
            broadcast(new PlayerTimeout($playerId, $result['idx'], $until));
            return response()->json(['ok' => false, 'reason' => 'mine', 'until' => $until]);
        }

        foreach ($events as $event) {
            broadcast($event);
        }

        return response()->json($result);
    }

    /**
     * Toggle a flag on an unrevealed cell. Timed-out players cannot flag.
     */
    public function flag(Request $request, int $x, int $y): JsonResponse
    {
        $playerId = session('player_id');
        if (!$playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session']);
        }

        $timeoutUntil = Cache::get("minesweeper:timeout:{$playerId}");
        if ($timeoutUntil && $timeoutUntil > time()) {
            return response()->json(['ok' => false, 'reason' => 'timeout', 'until' => $timeoutUntil]);
        }

        ['result' => $result, 'event' => $event] = DB::transaction(function () use ($x, $y) {
            $board = GameBoard::lockForUpdate()->firstOrFail();

            if ($board->status !== 'playing' && $board->status !== 'new') {
                return ['result' => ['ok' => false, 'reason' => 'game_over'], 'event' => null];
            }
            if ($x < 0 || $x >= $board->width || $y < 0 || $y >= $board->height) {
                return ['result' => ['ok' => false, 'reason' => 'out_of_bounds'], 'event' => null];
            }

            $idx = $y * $board->width + $x;

            foreach ($board->revealed ?? [] as [$i]) {
                if ($i === $idx) {
                    return ['result' => ['ok' => false, 'reason' => 'already_revealed'], 'event' => null];
                }
            }

            $flaggedFlip = array_flip($board->flagged ?? []);
            if (array_key_exists($idx, $flaggedFlip)) {
                unset($flaggedFlip[$idx]);
                $isFlagged = false;
            } else {
                $flaggedFlip[$idx] = 0;
                $isFlagged = true;
            }
            $board->flagged = array_keys($flaggedFlip);
            $board->save();

            return [
                'result' => ['ok' => true, 'idx' => $idx, 'flagged' => $isFlagged],
                'event'  => new CellFlagged($idx, $isFlagged),
            ];
        });

        if ($result['ok'] && $event) {
            broadcast($event);
        }

        return response()->json($result);
    }

    /**
     * Reset the board and start a new game.
     */
    public function reset(): JsonResponse
    {
        /** @var GameBoard $board */
        $board = null;
        DB::transaction(function () use (&$board) {
            GameBoard::query()->delete();
            $board = GameBoard::createFresh();
        });

        broadcast(new GameReset($board->width, $board->height, $board->mine_count));

        return response()->json(['ok' => true]);
    }
}
