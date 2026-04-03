<?php

namespace App\Http\Controllers;

use App\Events\CellFlagged;
use App\Events\CellsRevealed;
use App\Jobs\AutoUnflagCell;
use App\Events\GameReset;
use App\Events\PlayerTimeout;
use App\Models\GameBoard;
use App\Models\Player;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

class GameController extends Controller
{
    public function index()
    {
        return view('game', [
            'zoomMin'        => config('game.zoom_min'),
            'zoomMax'        => config('game.zoom_max'),
            'cursorInterval' => config('game.cursor_interval'),
            'cursorTtl'      => config('game.cursor_ttl'),
        ]);
    }

    /**
     * Return full board state plus this player's info if they have an active session.
     * Creates the board if it doesn't exist yet.
     */
    public function state(): JsonResponse
    {
        $playerId = session('player_id');
        $player   = $playerId ? Player::find($playerId) : null;

        $board = GameBoard::current();

        $rawFlagged = $board->flagged ?? [];
        $flaggedForClient = [];
        if (!empty($rawFlagged) && is_array($rawFlagged[0])) {
            $players = Player::whereIn('id', array_unique(array_column($rawFlagged, 1)))
                ->get()->keyBy('id');
            $flaggedForClient = array_map(function ($p) use ($players) {
                $player = $players[$p[1]] ?? null;
                return [$p[0], $player?->color ?? '#94a3b8', $player?->username ?? '?', (bool)($p[3] ?? false), $p[2] ?? null];
            }, $rawFlagged);
        }

        return response()->json([
            'width'             => $board->width,
            'height'            => $board->height,
            'mine_count'        => $board->mine_count,
            'status'            => $board->status,
            'revealed'          => $board->revealed ?? [],
            'flagged'           => $flaggedForClient,
            'player_id'         => $player?->id,
            'player'            => $player ? ['username' => $player->username, 'color' => $player->color, 'score' => $player->score, 'lifetime_score' => $player->lifetime_score, 'win_flag_bonus' => $player->win_flag_bonus] : null,
            'timeout_until'     => $player ? Cache::get("minesweeper:timeout:{$player->id}") : null,
            'is_admin'          => (bool) session('admin_authed', false),
            'chording_enabled'  => (bool) Cache::get('minesweeper:chording_enabled', config('game.chording_enabled', true)),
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

        $player = Player::find($playerId);
        if (!$player) {
            return response()->json(['ok' => false, 'reason' => 'no_player']);
        }
        $player->last_active_at = now();
        $player->save();

        // ── DB transaction: board reads/writes only, no external I/O ─────────
        $txResult = DB::transaction(function () use ($x, $y, $player) {
            $board = GameBoard::lockForUpdate()->firstOrFail();

            if ($board->status === 'won') {
                return ['result' => ['ok' => false, 'reason' => 'game_over']];
            }
            if ($x < 0 || $x >= $board->width || $y < 0 || $y >= $board->height) {
                return ['result' => ['ok' => false, 'reason' => 'out_of_bounds']];
            }

            if ($board->status === 'new') {
                $board->generateMines($x, $y);
                $board->status = 'playing';
            }

            $revMap = [];
            foreach ($board->revealed ?? [] as [$i, $c]) {
                $revMap[$i] = $c;
            }
            $flagSet = $board->flaggedIdxSet();
            $mineSet = array_flip($board->mines ?? []);
            $idx     = $y * $board->width + $x;

            if (array_key_exists($idx, $revMap) || array_key_exists($idx, $flagSet)) {
                return ['result' => ['ok' => false, 'reason' => 'already_done']];
            }

            // Mine hit — flag the cell as a confirmed mine so others can't accidentally trigger it,
            // then bail from the transaction (timeout is written to cache outside).
            if (array_key_exists($idx, $mineSet)) {
                $board->flagged = array_merge($board->flagged ?? [], [[$idx, $player->id, time(), true]]);
                if ($board->isWon()) $board->status = 'won';
                $board->save();
                $txData = ['result' => ['__mine_hit' => true, 'idx' => $idx], 'finalStatus' => $board->status];
                if ($board->status === 'won') {
                    $txData['flagged'] = $board->flagged;
                    $txData['mineSet'] = array_flip($board->mines ?? []);
                }
                return $txData;
            }

            // Safe BFS reveal
            $newCells = $board->floodReveal($x, $y);
            if ($board->isWon()) {
                $board->status = 'won';
            }
            $board->save();

            // Return raw chunks so events can be built post-transaction with the updated score
            $chunks = array_chunk($newCells, 500);

            $txData = [
                'result' => ['ok' => true, 'status' => $board->status, 'cells' => $newCells],
                'chunks' => $chunks,
                'finalStatus' => $board->status,
            ];
            if ($board->status === 'won') {
                $txData['flagged'] = $board->flagged ?? [];
                $txData['mineSet'] = array_flip($board->mines ?? []);
            }
            return $txData;
        });

        $result = $txResult['result'];
        // ─────────────────────────────────────────────────────────────────────

        // Mine hit: write timeout to cache and broadcast outside the transaction
        if ($result['__mine_hit'] ?? false) {
            $until = time() + 180; // 3-minute cooldown
            $triggeredAt = time();
            Cache::put("minesweeper:timeout:{$playerId}", $until, 180);
            $player->decrement('score', 3);
            $player->decrement('lifetime_score', 3);
            $finalStatus = $txResult['finalStatus'] ?? 'playing';
            if ($finalStatus === 'won') {
                $this->applyWinFlagBonuses($txResult['flagged'], $txResult['mineSet']);
            }
            $player->refresh();
            broadcast(new CellFlagged($result['idx'], true, $playerId, $player->color, $player->username, true, $triggeredAt, $finalStatus));
            broadcast(new PlayerTimeout($playerId, $result['idx'], $until, $player->username, $player->color));
            return response()->json(['ok' => false, 'reason' => 'mine', 'until' => $until, 'triggeredAt' => $triggeredAt, 'newScore' => $player->score, 'status' => $finalStatus]);
        }

        // Return early for any other non-ok result (already_done, game_over, etc.)
        if (!($result['ok'] ?? false)) {
            return response()->json($result);
        }

        // Increment scores and broadcast with the updated score on the final chunk
        $newScore = null;
        $bonusPoints = 0;
        $chunks = $txResult['chunks'];
        $cellCount = count($result['cells'] ?? []);
        if ($cellCount > 0) {
            $oldClearedCells = $player->cells_cleared;
            $milestones = intdiv($oldClearedCells + $cellCount, 5) - intdiv($oldClearedCells, 5);
            $bonusPoints = $milestones * 3;
            $totalPoints = $cellCount + $bonusPoints;
            $player->increment('cells_cleared', $cellCount);
            $player->increment('score', $totalPoints);
            $player->increment('lifetime_score', $totalPoints);
            $player->refresh();
            $newScore = $player->score;
        }

        // On game win, award +1 per valid flag to each player who placed one
        if ($txResult['finalStatus'] === 'won') {
            $validFlagsByPlayer = $this->applyWinFlagBonuses($txResult['flagged'], $txResult['mineSet']);
            if (isset($validFlagsByPlayer[$playerId])) {
                $player->refresh();
                $newScore = $player->score;
            }
        }

        foreach ($chunks as $i => $chunk) {
            $isLast = ($i === count($chunks) - 1);
            broadcast(new CellsRevealed($chunk, $isLast ? $txResult['finalStatus'] : 'playing', $player->id, $player->color, $player->username, $x, $y, $isLast ? $newScore : null));
        }

        $result['newScore'] = $newScore;
        $result['bonusPoints'] = $bonusPoints;
        if ($txResult['finalStatus'] === 'won') {
            $result['flagBonus'] = $validFlagsByPlayer[$playerId] ?? 0;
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

        // Rate-limit: max 60 flag actions per 30 seconds
        $rateLimitKey = "minesweeper:flag-rate:{$playerId}";
        if (RateLimiter::tooManyAttempts($rateLimitKey, 60)) {
            $retryAfter = RateLimiter::availableIn($rateLimitKey);
            return response()->json(['ok' => false, 'reason' => 'rate_limited', 'retry_after' => $retryAfter]);
        }
        RateLimiter::hit($rateLimitKey, 30);

        $player = Player::find($playerId);
        if (!$player) {
            return response()->json(['ok' => false, 'reason' => 'no_session']);
        }
        $player->last_active_at = now();
        $player->save();

        $txResult = DB::transaction(function () use ($x, $y, $playerId, $player) {
            $board = GameBoard::lockForUpdate()->firstOrFail();

            if ($board->status !== 'playing' && $board->status !== 'new') {
                return ['result' => ['ok' => false, 'reason' => 'game_over'], 'event' => null];
            }
            if ($x < 0 || $x >= $board->width || $y < 0 || $y >= $board->height) {
                return ['result' => ['ok' => false, 'reason' => 'out_of_bounds'], 'event' => null];
            }

            $idx = $y * $board->width + $x;

            $revIdxs = array_flip(array_column($board->revealed ?? [], 0));
            if (isset($revIdxs[$idx])) {
                return ['result' => ['ok' => false, 'reason' => 'already_revealed'], 'event' => null];
            }

            // Normalize to [[idx, player_id], ...], dropping any legacy plain-int entries
            $flaggedPairs = array_values(array_filter($board->flagged ?? [], 'is_array'));
            $existingKey  = null;
            foreach ($flaggedPairs as $k => [$fIdx]) {
                if ($fIdx === $idx) { $existingKey = $k; break; }
            }

            if ($existingKey !== null) {
                // Only the flag owner may remove their own flag
                if ($flaggedPairs[$existingKey][1] !== $playerId) {
                    return ['result' => ['ok' => false, 'reason' => 'not_owner'], 'event' => null];
                }
                // Detonated mine flags are permanent — nobody can remove them
                if (!empty($flaggedPairs[$existingKey][3])) {
                    return ['result' => ['ok' => false, 'reason' => 'detonated_mine'], 'event' => null];
                }
                array_splice($flaggedPairs, $existingKey, 1);
                $isFlagged = false;
            } else {
                // Cap: max active flags per player (GAME_FLAG_LIMIT in .env)
                $flagLimit = config('game.flag_limit');
                $playerFlagCount = count(array_filter($flaggedPairs, fn($e) => $e[1] === $playerId));
                if ($playerFlagCount >= $flagLimit) {
                    return ['result' => ['ok' => false, 'reason' => 'flag_limit'], 'event' => null];
                }
                $placedAt = time();
                $flaggedPairs[] = [$idx, $playerId, $placedAt];
                $isFlagged = true;
            }
            $board->flagged = $flaggedPairs;
            $won = $isFlagged && $board->isWon();
            if ($won) $board->status = 'won';
            $board->save();

            $color    = $isFlagged ? $player->color    : '';
            $username = $isFlagged ? $player->username  : '';
            $txData = [
                'result' => ['ok' => true, 'idx' => $idx, 'flagged' => $isFlagged, 'color' => $color, 'username' => $username, 'placedAt' => $isFlagged ? $placedAt : null, 'status' => $board->status],
                'event'  => new CellFlagged($idx, $isFlagged, $playerId, $color, $username, false, $isFlagged ? $placedAt : null, $board->status),
            ];
            if ($won) {
                $txData['wonFlagged'] = $board->flagged;
                $txData['wonMineSet'] = array_flip($board->mines ?? []);
            }
            return $txData;
        });

        $result = $txResult['result'];
        $event  = $txResult['event'];

        // On win triggered by this flag, award bonuses to all players
        if ($result['ok'] && ($result['status'] ?? null) === 'won') {
            $validFlagsByPlayer = $this->applyWinFlagBonuses($txResult['wonFlagged'], $txResult['wonMineSet']);
            $player->refresh();
            $result['flagBonus'] = $validFlagsByPlayer[$playerId] ?? 0;
            $result['newScore']  = $player->score;
        }

        if ($result['ok'] && $event) {
            broadcast($event);
        }

        // Schedule auto-removal of bad flags after 10 minutes (only for non-winning flags)
        if ($result['ok'] && ($result['flagged'] ?? false) && isset($result['placedAt']) && ($result['status'] ?? null) !== 'won') {
            AutoUnflagCell::dispatch($result['idx'], $playerId, $result['placedAt'])
                ->delay(now()->addMinutes(10));
        }

        return response()->json($result);
    }

    /**
     * Chord a revealed numbered cell.
     *
     * If the number of adjacent flags equals the cell's mine count, all
     * unflagged unrevealed neighbours are revealed (via BFS flood as usual).
     * Hitting a mine during a chord gives the player the same 3-minute timeout.
     */
    public function chord(Request $request, int $x, int $y): JsonResponse
    {
        $playerId = session('player_id');
        if (!$playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session']);
        }

        if (!Cache::get('minesweeper:chording_enabled', config('game.chording_enabled', true))) {
            return response()->json(['ok' => false, 'reason' => 'chording_disabled']);
        }

        $timeoutUntil = Cache::get("minesweeper:timeout:{$playerId}");
        if ($timeoutUntil && $timeoutUntil > time()) {
            return response()->json(['ok' => false, 'reason' => 'timeout', 'until' => $timeoutUntil]);
        }

        $player = Player::find($playerId);
        if (!$player) {
            return response()->json(['ok' => false, 'reason' => 'no_player']);
        }
        $player->last_active_at = now();
        $player->save();

        $txResult = DB::transaction(function () use ($x, $y, $player) {
            $board = GameBoard::lockForUpdate()->firstOrFail();

            if ($board->status !== 'playing') {
                return ['result' => ['ok' => false, 'reason' => 'game_not_active']];
            }
            if ($x < 0 || $x >= $board->width || $y < 0 || $y >= $board->height) {
                return ['result' => ['ok' => false, 'reason' => 'out_of_bounds']];
            }

            $idx = $y * $board->width + $x;

            // Build revealed map
            $revMap = [];
            foreach ($board->revealed ?? [] as [$i, $c]) {
                $revMap[$i] = $c;
            }

            // Target must be a revealed, numbered (non-zero) cell
            if (!isset($revMap[$idx]) || $revMap[$idx] === 0) {
                return ['result' => ['ok' => false, 'reason' => 'not_a_number']];
            }

            $cellCount = $revMap[$idx];
            $flagSet   = $board->flaggedIdxSet();
            $mineSet   = array_flip($board->mines ?? []);

            // Collect the 8 neighbours
            $neighbours = [];
            for ($dy = -1; $dy <= 1; $dy++) {
                for ($dx = -1; $dx <= 1; $dx++) {
                    if ($dx === 0 && $dy === 0) continue;
                    $nx = $x + $dx;
                    $ny = $y + $dy;
                    if ($nx >= 0 && $nx < $board->width && $ny >= 0 && $ny < $board->height) {
                        $neighbours[] = [$nx, $ny];
                    }
                }
            }

            // Adjacent flag count must exactly equal the cell number
            $adjFlagCount = 0;
            foreach ($neighbours as [$nx, $ny]) {
                if (isset($flagSet[$ny * $board->width + $nx])) $adjFlagCount++;
            }
            if ($adjFlagCount !== $cellCount) {
                return ['result' => ['ok' => false, 'reason' => 'flag_count_mismatch']];
            }

            // Reveal every unflagged, unrevealed neighbour (stopping immediately on a mine)
            $allNewCells = [];
            foreach ($neighbours as [$nx, $ny]) {
                $nIdx = $ny * $board->width + $nx;
                if (isset($flagSet[$nIdx]) || isset($revMap[$nIdx])) continue;

                if (isset($mineSet[$nIdx])) {
                    $board->flagged = array_merge($board->flagged ?? [], [[$nIdx, $player->id, time(), true]]);
                    if ($board->isWon()) $board->status = 'won';
                    $board->save();
                    $txData = ['result' => ['__mine_hit' => true, 'idx' => $nIdx], 'finalStatus' => $board->status];
                    if ($board->status === 'won') {
                        $txData['flagged'] = $board->flagged;
                        $txData['mineSet'] = array_flip($board->mines ?? []);
                    }
                    return $txData;
                }

                $newCells = $board->floodReveal($nx, $ny);
                foreach ($newCells as [$ci, $cc]) {
                    $revMap[$ci]      = $cc;   // keep local map current for subsequent iterations
                    $allNewCells[$ci] = [$ci, $cc];
                }
            }

            if (empty($allNewCells)) {
                return ['result' => ['ok' => true, 'status' => $board->status, 'cells' => []], 'chunks' => [], 'finalStatus' => $board->status];
            }

            $allNewCells = array_values($allNewCells);

            if ($board->isWon()) {
                $board->status = 'won';
            }
            $board->save();

            $chunks = array_chunk($allNewCells, 500);

            $txData = [
                'result' => ['ok' => true, 'status' => $board->status, 'cells' => $allNewCells],
                'chunks' => $chunks,
                'finalStatus' => $board->status,
            ];
            if ($board->status === 'won') {
                $txData['flagged'] = $board->flagged ?? [];
                $txData['mineSet'] = array_flip($board->mines ?? []);
            }
            return $txData;
        });

        $result = $txResult['result'];

        if ($result['__mine_hit'] ?? false) {
            $until = time() + 180;
            $triggeredAt = time();
            Cache::put("minesweeper:timeout:{$playerId}", $until, 180);
            $player->decrement('score', 3);
            $player->decrement('lifetime_score', 3);
            $finalStatus = $txResult['finalStatus'] ?? 'playing';
            if ($finalStatus === 'won') {
                $this->applyWinFlagBonuses($txResult['flagged'], $txResult['mineSet']);
            }
            $player->refresh();
            broadcast(new CellFlagged($result['idx'], true, $playerId, $player->color, $player->username, true, $triggeredAt, $finalStatus));
            broadcast(new PlayerTimeout($playerId, $result['idx'], $until, $player->username, $player->color));
            return response()->json(['ok' => false, 'reason' => 'mine', 'until' => $until, 'mineIdx' => $result['idx'], 'triggeredAt' => $triggeredAt, 'newScore' => $player->score, 'status' => $finalStatus]);
        }

        if (!($result['ok'] ?? false)) {
            return response()->json($result);
        }

        $newScore = null;
        $bonusPoints = 0;
        $chunks = $txResult['chunks'];
        $cellCount = count($result['cells'] ?? []);
        if ($cellCount > 0) {
            $oldClearedCells = $player->cells_cleared;
            $milestones = intdiv($oldClearedCells + $cellCount, 5) - intdiv($oldClearedCells, 5);
            $bonusPoints = $milestones * 3;
            $totalPoints = $cellCount + $bonusPoints;
            $player->increment('cells_cleared', $cellCount);
            $player->increment('score', $totalPoints);
            $player->increment('lifetime_score', $totalPoints);
            $player->refresh();
            $newScore = $player->score;
        }

        // On game win, award +1 per valid flag to each player who placed one
        if ($txResult['finalStatus'] === 'won') {
            $validFlagsByPlayer = $this->applyWinFlagBonuses($txResult['flagged'], $txResult['mineSet']);
            if (isset($validFlagsByPlayer[$playerId])) {
                $player->refresh();
                $newScore = $player->score;
            }
        }

        foreach ($chunks as $i => $chunk) {
            $isLast = ($i === count($chunks) - 1);
            broadcast(new CellsRevealed($chunk, $isLast ? $txResult['finalStatus'] : 'playing', $player->id, $player->color, $player->username, $x, $y, $isLast ? $newScore : null));
        }

        $result['newScore'] = $newScore;
        $result['bonusPoints'] = $bonusPoints;
        if ($txResult['finalStatus'] === 'won') {
            $result['flagBonus'] = $validFlagsByPlayer[$playerId] ?? 0;
        }
        return response()->json($result);
    }

    /**
     * Receive this player's cursor position and return all other active players' cursors.
     * Active = last_active_at within GAME_CURSOR_TTL seconds.
     */
    public function cursor(Request $request): JsonResponse
    {
        $playerId = session('player_id');
        if (!$playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session']);
        }

        $player = Player::find($playerId);
        if (!$player) {
            return response()->json(['ok' => false, 'reason' => 'no_player']);
        }

        $x = $request->input('x');
        $y = $request->input('y');

        $player->cursor_x       = is_numeric($x) && $x >= 0 ? (int) $x : null;
        $player->cursor_y       = is_numeric($y) && $y >= 0 ? (int) $y : null;
        //$player->last_active_at = now();
        $player->save();

        $ttl    = config('game.cursor_ttl', 60);
        $others = Player::where('id', '!=', $playerId)
            ->whereNotNull('cursor_x')
            ->whereNotNull('cursor_y')
            ->where('last_active_at', '>=', now()->subSeconds($ttl))
            ->select(['id', 'username', 'color', 'cursor_x', 'cursor_y'])
            ->get()
            ->map(fn ($p) => [
                'playerId' => $p->id,
                'x'        => $p->cursor_x,
                'y'        => $p->cursor_y,
                'color'    => $p->color,
                'username' => $p->username,
            ]);

        return response()->json(['ok' => true, 'cursors' => $others]);
    }

    /**
     * Return all recently active players with their current game score and cursor position.
     */
    public function players(): JsonResponse
    {
        $callerId = session('player_id');
        $ttl      = config('game.cursor_ttl', 60);

        // Top 5 by current-game score
        $top5 = Player::orderByDesc('score')
            ->limit(5)
            ->select(['id', 'username', 'color', 'score'])
            ->get()
            ->map(fn ($p) => [
                'id'       => $p->id,
                'username' => $p->username,
                'color'    => $p->color,
                'score'    => $p->score,
            ]);

        // Caller's rank (1-based), null if not logged in
        $myRank = null;
        if ($callerId) {
            $myScore = Player::where('id', $callerId)->value('score');
            if ($myScore !== null) {
                $myRank = Player::where('score', '>', $myScore)->count() + 1;
            }
        }

        // Recently active players
        $players = Player::where('last_active_at', '>=', now()->subSeconds($ttl))
            ->select(['id', 'username', 'color', 'score', 'cursor_x', 'cursor_y'])
            ->orderByDesc('score')
            ->get()
            ->map(fn ($p) => [
                'id'       => $p->id,
                'username' => $p->username,
                'color'    => $p->color,
                'score'    => $p->score,
                'cursor_x' => $p->cursor_x,
                'cursor_y' => $p->cursor_y,
            ]);

        return response()->json([
            'top5'    => $top5,
            'my_rank' => $myRank,
            'players' => $players,
        ]);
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
            Player::query()->update(['score' => 0, 'cells_cleared' => 0, 'win_flag_bonus' => null]);
        });

        broadcast(new GameReset($board->width, $board->height, $board->mine_count));

        return response()->json(['ok' => true]);
    }

    /**
     * Award +1 score per valid flag to each player at game end.
     * Sets win_flag_bonus for every player (0 if none).
     * Returns the per-player bonus map so callers can read the triggering player's amount.
     */
    private function applyWinFlagBonuses(array $flagged, array $mineSet): array
    {
        $validFlagsByPlayer = [];
        foreach ($flagged as $flag) {
            [$flagIdx, $flagPlayerId] = $flag;
            if (isset($mineSet[$flagIdx])) {
                $validFlagsByPlayer[$flagPlayerId] = ($validFlagsByPlayer[$flagPlayerId] ?? 0) + 1;
            }
        }
        Player::query()->update(['win_flag_bonus' => 0]);
        foreach ($validFlagsByPlayer as $fpId => $count) {
            Player::where('id', $fpId)->increment('score', $count);
            Player::where('id', $fpId)->increment('lifetime_score', $count);
            Player::where('id', $fpId)->update(['win_flag_bonus' => $count]);
        }
        return $validFlagsByPlayer;
    }
}
