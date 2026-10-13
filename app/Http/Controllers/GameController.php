<?php

namespace App\Http\Controllers;

use App\Events\CellFlagged;
use App\Events\CellsRevealed;
use App\Events\CursorCleared;
use App\Events\CursorMoved;
use App\Events\GameReset;
use App\Events\PlayerTimeout;
use App\Events\RoomChordingToggled;
use App\Events\RoomEnded;
use App\Events\RoomPlayerKicked;
use App\Events\RoomRenamed;
use App\Jobs\AutoUnflagCell;
use App\Models\Achievement;
use App\Models\BoardScore;
use App\Models\GameBoard;
use App\Models\Player;
use App\Models\RoomBan;
use App\Rules\NotProfane;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class GameController extends Controller
{
    public function index(Request $request)
    {
        $room = $request->route('room');

        $isRoomOwner = false;
        $roomName = null;
        if ($room) {
            $board = GameBoard::where('slug', $room)->first(['owner_id', 'name']);
            $playerId = session('player_id');
            $isRoomOwner = $board && $playerId && (int) $board->owner_id === (int) $playerId;
            $roomName = $board?->name;
        }

        return view('game', [
            'zoomMin' => config('game.zoom_min'),
            'zoomMax' => config('game.zoom_max'),
            'cursorInterval' => config('game.cursor_interval'),
            'cursorTtl' => config('game.cursor_ttl'),
            'idleTimeout' => config('game.idle_timeout'),
            'roomSlug' => $room,
            'isRoomOwner' => $isRoomOwner,
            'roomName' => $roomName,
            'boardChannel' => $this->boardChannel($room),
            'announcement' => $this->announcementPayload(),
            'unlockedAchievements' => $this->handleAchievementUnlocks($request, $room),
            'myGravatar' => $this->myGravatarUrl(),
        ]);
    }

    /**
     * The joined player's Gravatar URL (for their own profile panel avatar), or null.
     * Resolved server-side so the client never needs the raw email address.
     */
    private function myGravatarUrl(): ?string
    {
        $playerId = session('player_id');
        if (! $playerId) {
            return null;
        }

        $email = Player::where('id', $playerId)->value('email');

        return Player::gravatarUrlFor($email, 96);
    }

    /**
     * Unlock achievements for the currently-joined player on page load: the badge
     * whose key matches the `?badge=` query parameter (if any), plus any
     * condition-based achievements their current stats now qualify for. Returns
     * the payloads for a "just unlocked" toast.
     *
     * Achievements are a public-game-only feature — private rooms never grant
     * them, matching every other achievement check in this controller.
     *
     * @return array<int, array{key: string, name: string, icon: ?string, icon_is_url: bool}>
     */
    private function handleAchievementUnlocks(Request $request, ?string $room): array
    {
        if ($room) {
            return [];
        }

        $playerId = session('player_id');
        if (! $playerId) {
            return [];
        }

        $player = Player::find($playerId);
        if (! $player) {
            return [];
        }

        $unlocked = [];

        $badgeKey = $request->query('badge');
        if ($badgeKey) {
            $achievement = Achievement::where('key', $badgeKey)
                ->where('unlock_type', 'url_param')
                ->where('active', true)
                ->first();

            if ($achievement && ! $player->hasAchievement($achievement->key)) {
                $player->achievements()->attach($achievement->id, ['unlocked_at' => now()]);
                $unlocked[] = [
                    'key' => $achievement->key,
                    'name' => $achievement->name,
                    'icon' => $achievement->icon,
                    'icon_is_url' => $achievement->iconIsUrl(),
                ];
            }
        }

        return array_merge($unlocked, Achievement::checkForPlayer($player));
    }

    /**
     * The active announcement (if any), with its Markdown body pre-rendered to
     * safe HTML for the frontend to inject directly.
     *
     * @return array{title: string, body_html: string, target_at: string, timezone: string, lock_board: bool}|null
     */
    private function announcementPayload(): ?array
    {
        $announcement = Cache::get('minesweeper:announcement');
        if (! $announcement || empty($announcement['title']) || empty($announcement['body'])) {
            return null;
        }

        return [
            'title' => $announcement['title'],
            'body_html' => Str::markdown($announcement['body']),
            'target_at' => $announcement['target_at'],
            'timezone' => $announcement['timezone'],
            'lock_board' => $announcement['lock_board'] ?? false,
        ];
    }

    /**
     * Create a new private game room and return its invite URL.
     */
    public function createRoom(Request $request): JsonResponse
    {
        if (! (bool) Cache::get('minesweeper:private_rooms_enabled', true)) {
            return response()->json(['ok' => false, 'reason' => 'private_rooms_disabled'], 403);
        }

        $playerId = session('player_id');
        if (! $playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session'], 401);
        }

        $data = $request->validate([
            'width' => ['required', 'integer', 'min:10', 'max:500'],
            'height' => ['required', 'integer', 'min:10', 'max:500'],
            'mine_pct' => ['required', 'numeric', 'min:1', 'max:90'],
        ]);

        $width = (int) $data['width'];
        $height = (int) $data['height'];
        $mineCount = (int) round($width * $height * $data['mine_pct'] / 100);
        $mineCount = max(1, $mineCount);

        // Generate a unique 8-char hex slug
        do {
            $slug = bin2hex(random_bytes(4));
        } while (GameBoard::where('slug', $slug)->exists());

        $board = GameBoard::create([
            'width' => $width,
            'height' => $height,
            'mine_count' => $mineCount,
            'mines' => [],
            'revealed' => [],
            'flagged' => [],
            'status' => 'new',
            'is_current' => false,
            'slug' => $slug,
            'owner_id' => $playerId,
        ]);

        return response()->json([
            'ok' => true,
            'slug' => $slug,
            'url' => route('room.show', ['room' => $slug]),
        ]);
    }

    /**
     * Return full board state plus this player's info if they have an active session.
     * Creates the board if it doesn't exist yet.
     */
    public function state(Request $request): Response|JsonResponse
    {
        $playerId = session('player_id');
        $player = $playerId ? Player::find($playerId) : null;

        $room = $request->route('room');
        if ($room) {
            $board = GameBoard::withoutCellData()->where('slug', $room)->first();
            if (! $board) {
                return response()->json(['error' => 'Room not found'], 404);
            }
        } else {
            $board = GameBoard::withoutCellData()->where('is_current', true)->first() ?? GameBoard::createFresh();
        }

        // The expensive part — decoding revealed/flagged and resolving player
        // attribution — only changes when the board itself is saved, so it's
        // cached per board id and busted by GameBoard's `saved` hook. It's
        // cached as an encoded JSON string, so a hit never rebuilds the
        // (large) cell arrays in PHP, and the board lookup above skips the
        // cell blobs entirely. Anything per-viewer (player_id/player/
        // timeout_until/is_admin) or that can change without a board save
        // (the admin-toggled cache flags) is computed fresh on every request.
        $boardJson = Cache::remember("board_state_json:{$board->id}", now()->addMinutes(10), function () use ($board, $room) {
            $board = GameBoard::findOrFail($board->id);
            $rawFlagged = $board->flagged ?? [];
            $flaggedForClient = [];
            if (! empty($rawFlagged) && is_array($rawFlagged[0])) {
                $players = Player::whereIn('id', array_unique(array_column($rawFlagged, 1)))
                    ->get(['id', 'color', 'username'])->keyBy('id');
                $flaggedForClient = array_map(function ($p) use ($players) {
                    $player = $players[$p[1]] ?? null;

                    return [$p[0], $player?->color ?? '#94a3b8', $player?->username ?? '?', (bool) ($p[3] ?? false), $p[2] ?? null];
                }, $rawFlagged);
            }

            // Build revealer lookup for heatmap: player_id => {color, username}
            $rawRevealed = $board->revealed ?? [];
            $revealerIds = array_filter(array_unique(array_column($rawRevealed, 2)), fn ($id) => $id > 0);
            $revealers = [];
            if (! empty($revealerIds)) {
                foreach (Player::whereIn('id', $revealerIds)->get(['id', 'color', 'username']) as $p) {
                    $revealers[$p->id] = ['color' => $p->color, 'username' => $p->username];
                }
            }

            return json_encode([
                'width' => $board->width,
                'height' => $board->height,
                'mine_count' => $board->mine_count,
                'status' => $board->status,
                'revealed' => $rawRevealed,
                'revealers' => $revealers,
                'flagged' => $flaggedForClient,
                'mutations' => $room ? [] : ($board->mutations ?? []),
                'room_name' => $room ? $board->name : null,
            ]);
        });

        $viewerPayload = [
            'player_id' => $player?->id,
            'player' => $player ? (function () use ($player, $room, $board) {
                if ($room) {
                    $bs = BoardScore::where(['board_id' => $board->id, 'player_id' => $player->id])->first();

                    return ['username' => $player->username, 'color' => $player->color, 'score' => $bs?->score ?? 0, 'lifetime_score' => null, 'win_flag_bonus' => null];
                }

                return ['username' => $player->username, 'color' => $player->color, 'score' => $player->score, 'lifetime_score' => $player->lifetime_score, 'win_flag_bonus' => $player->win_flag_bonus];
            })() : null,
            'timeout_until' => $player ? Cache::get($this->timeoutKey($room, $player->id)) : null,
            'is_admin' => (bool) session('admin_authed', false),
            'chording_enabled' => $room
                ? (bool) $board->chording_enabled
                : (bool) Cache::get('minesweeper:chording_enabled', config('game.chording_enabled', true)),
            'private_rooms_enabled' => (bool) Cache::get('minesweeper:private_rooms_enabled', true),
        ];

        // Splice the per-viewer fields into the cached board JSON rather than
        // decoding and re-encoding the whole board.
        return response(
            substr($boardJson, 0, -1).','.substr(json_encode($viewerPayload), 1),
            200,
            ['Content-Type' => 'application/json'],
        );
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
        $timings = ['start' => hrtime(true)];
        $playerId = session('player_id');
        if (! $playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session']);
        }

        $room = $request->attributes->get('room') ?? $request->route('room');
        $channel = $this->boardChannel($room);

        // Reject timed-out players before touching the DB
        $timeoutUntil = Cache::get($this->timeoutKey($room, $playerId));
        if ($timeoutUntil && $timeoutUntil > time()) {
            return response()->json(['ok' => false, 'reason' => 'timeout', 'until' => $timeoutUntil]);
        }

        $player = Player::find($playerId);
        if (! $player) {
            return response()->json(['ok' => false, 'reason' => 'no_player']);
        }
        $player->recordActivity($request);
        $timings['player'] = hrtime(true);

        // ── DB transaction: board reads/writes only, no external I/O ─────────
        $txResult = DB::transaction(function () use ($x, $y, $player, $room, &$timings) {
            $board = $this->boardLockQuery($room)->lockForUpdate()->firstOrFail();
            $timings['lock+load'] = hrtime(true);

            if (in_array($board->status, ['won', 'ended'], true)) {
                return ['result' => ['ok' => false, 'reason' => 'game_over']];
            }
            if ($x < 0 || $x >= $board->width || $y < 0 || $y >= $board->height) {
                return ['result' => ['ok' => false, 'reason' => 'out_of_bounds']];
            }

            if ($board->status === 'new') {
                $board->generateMines($x, $y);
                $board->status = 'playing';
            }

            $revMap = $board->revealedCountMap();
            $flagSet = $board->flaggedIdxSet();
            $mineSet = array_flip($board->mines ?? []);
            $idx = $y * $board->width + $x;

            if (array_key_exists($idx, $revMap) || array_key_exists($idx, $flagSet)) {
                return ['result' => ['ok' => false, 'reason' => 'already_done']];
            }

            // Battle Royale: after first reveal, every reveal must be adjacent to own territory.
            if (! $room && $board->hasMutation('battle_royale')) {
                $playerCells = [];
                foreach ($board->revealed ?? [] as $entry) {
                    if (($entry[2] ?? 0) === $player->id) {
                        $playerCells[$entry[0]] = true;
                    }
                }
                if (! empty($playerCells)) {
                    $adjacent = false;
                    for ($dy = -1; $dy <= 1 && ! $adjacent; $dy++) {
                        for ($dx = -1; $dx <= 1 && ! $adjacent; $dx++) {
                            if ($dx === 0 && $dy === 0) {
                                continue;
                            }
                            $nx = $x + $dx;
                            $ny = $y + $dy;
                            if ($nx >= 0 && $nx < $board->width && $ny >= 0 && $ny < $board->height) {
                                if (isset($playerCells[$ny * $board->width + $nx])) {
                                    $adjacent = true;
                                }
                            }
                        }
                    }
                    if (! $adjacent) {
                        return ['result' => ['ok' => false, 'reason' => 'out_of_territory']];
                    }
                }
            }

            // Mine hit — flag the cell as a confirmed mine so others can't accidentally trigger it,
            // then bail from the transaction (timeout is written to cache outside).
            if (array_key_exists($idx, $mineSet)) {
                $board->flagged = array_merge($board->flagged ?? [], [[$idx, $player->id, time(), true]]);
                if ($board->isWon()) {
                    $board->status = 'won';
                }
                $board->save();
                $txData = [
                    'result' => ['__mine_hit' => true, 'idx' => $idx],
                    'finalStatus' => $board->status,
                    'boardId' => $board->id,
                    'mutations' => $board->mutations ?? [],
                ];
                if ($board->status === 'won') {
                    $txData['flagged'] = $board->flagged;
                    $txData['mineSet'] = array_flip($board->mines ?? []);
                }

                return $txData;
            }

            // Safe BFS reveal
            $newCells = $board->floodReveal($x, $y, $player->id);
            if ($board->isWon()) {
                $board->status = 'won';
            }
            $timings['compute'] = hrtime(true);
            $board->save();
            $timings['save'] = hrtime(true);

            // Return raw chunks so events can be built post-transaction with the updated score
            $chunks = array_chunk($newCells, 500);

            $txData = [
                'result' => ['ok' => true, 'status' => $board->status, 'cells' => $newCells],
                'chunks' => $chunks,
                'finalStatus' => $board->status,
                'boardId' => $board->id,
            ];
            if ($board->status === 'won') {
                $txData['flagged'] = $board->flagged ?? [];
                $txData['mineSet'] = array_flip($board->mines ?? []);
            }

            return $txData;
        });

        $timings['tx'] = hrtime(true);
        $result = $txResult['result'];
        // ─────────────────────────────────────────────────────────────────────

        // Mine hit: write timeout to cache and broadcast outside the transaction
        if ($result['__mine_hit'] ?? false) {
            $mutations = $txResult['mutations'] ?? [];
            $cooldown = in_array('hardcore', $mutations) ? 1800 : config('game.mine_cooldown', 180);
            $minePenalty = in_array('high_stakes', $mutations) ? 30 : 3;
            $until = time() + $cooldown;
            $triggeredAt = time();
            Cache::put($this->timeoutKey($room, $playerId), $until, $cooldown);
            $finalStatus = $txResult['finalStatus'] ?? 'playing';
            if ($room) {
                $bs = BoardScore::firstOrCreate(['board_id' => $txResult['boardId'], 'player_id' => $playerId], ['score' => 0, 'cells_cleared' => 0]);
                $bs->decrement('score', $minePenalty);
                $bs->increment('mines_hit');
                $mineHitScore = $bs->fresh()->score;
            } else {
                $player->decrement('score', $minePenalty);
                $player->decrement('lifetime_score', $minePenalty);
                $player->increment('mines_hit');
                // Per-board mines_hit for the public game's history — score/cells_cleared for
                // it still live on `players` and only land in board_scores at rotation time.
                BoardScore::firstOrCreate(['board_id' => $txResult['boardId'], 'player_id' => $playerId], ['score' => 0, 'cells_cleared' => 0])->increment('mines_hit');
                if ($finalStatus === 'won') {
                    Player::applyWinFlagBonuses($txResult['flagged'], $txResult['mineSet']);
                }
                $player->refresh();
                $mineHitScore = $player->score;
            }
            dispatch(fn () => broadcast(new CellFlagged($result['idx'], true, $playerId, $player->color, $player->username, true, $triggeredAt, $finalStatus, $channel)))->afterResponse();
            dispatch(fn () => broadcast(new PlayerTimeout($playerId, $result['idx'], $until, $player->username, $player->color, $channel)))->afterResponse();

            return response()->json(['ok' => false, 'reason' => 'mine', 'until' => $until, 'triggeredAt' => $triggeredAt, 'newScore' => $mineHitScore, 'status' => $finalStatus, 'unlockedAchievements' => $room ? [] : Achievement::checkForPlayer($player)]);
        }

        // Return early for any other non-ok result (already_done, game_over, etc.)
        if (! ($result['ok'] ?? false)) {
            return response()->json($result);
        }

        // Increment scores and broadcast with the updated score on the final chunk
        $newScore = null;
        $bonusPoints = 0;
        $chunks = $txResult['chunks'];
        $cellCount = count($result['cells'] ?? []);
        if ($cellCount > 0) {
            if ($room) {
                $bs = BoardScore::firstOrCreate(['board_id' => $txResult['boardId'], 'player_id' => $playerId], ['score' => 0, 'cells_cleared' => 0]);
                $oldClearedCells = $bs->cells_cleared;
                $milestones = intdiv($oldClearedCells + $cellCount, 5) - intdiv($oldClearedCells, 5);
                $bonusPoints = $milestones * 3;
                $totalPoints = $cellCount + $bonusPoints;
                $bs->increment('cells_cleared', $cellCount);
                $bs->increment('score', $totalPoints);
                $newScore = $bs->fresh()->score;
            } else {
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
        }

        // On public-game win, award +1 per valid flag to each player who placed one
        if (! $room && $txResult['finalStatus'] === 'won') {
            $validFlagsByPlayer = Player::applyWinFlagBonuses($txResult['flagged'], $txResult['mineSet']);
            if (isset($validFlagsByPlayer[$playerId])) {
                $player->refresh();
                $newScore = $player->score;
            }
        }

        foreach ($chunks as $i => $chunk) {
            $isLast = ($i === count($chunks) - 1);
            dispatch(fn () => broadcast(new CellsRevealed($chunk, $isLast ? $txResult['finalStatus'] : 'playing', $player->id, $player->color, $player->username, $x, $y, $isLast ? $newScore : null, $channel)))->afterResponse();
        }

        $result['newScore'] = $newScore;
        $result['bonusPoints'] = $bonusPoints;
        if (! $room && $txResult['finalStatus'] === 'won') {
            $result['flagBonus'] = $validFlagsByPlayer[$playerId] ?? 0;
        }
        $timings['scoring'] = hrtime(true);
        $result['unlockedAchievements'] = $room ? [] : Achievement::checkForPlayer($player);
        $timings['achievements'] = hrtime(true);

        return response()->json($result)->header('Server-Timing', $this->serverTiming($timings));
    }

    /**
     * Toggle a flag on an unrevealed cell. Timed-out players cannot flag.
     */
    public function flag(Request $request, int $x, int $y): JsonResponse
    {
        $playerId = session('player_id');
        if (! $playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session']);
        }

        $room = $request->attributes->get('room') ?? $request->route('room');
        $channel = $this->boardChannel($room);

        // No-flagging mutation (public game only): block all flag actions
        if (! $room) {
            $board = GameBoard::current();
            if ($board->hasMutation('no_flagging')) {
                return response()->json(['ok' => false, 'reason' => 'no_flagging']);
            }
        }

        $timeoutUntil = Cache::get($this->timeoutKey($room, $playerId));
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
        if (! $player) {
            return response()->json(['ok' => false, 'reason' => 'no_session']);
        }
        $player->recordActivity($request);

        $txResult = DB::transaction(function () use ($x, $y, $playerId, $player, $room, $channel) {
            $board = $this->boardLockQuery($room)->lockForUpdate()->firstOrFail();

            if ($board->status !== 'playing' && $board->status !== 'new') {
                return ['result' => ['ok' => false, 'reason' => 'game_over'], 'event' => null];
            }
            if ($x < 0 || $x >= $board->width || $y < 0 || $y >= $board->height) {
                return ['result' => ['ok' => false, 'reason' => 'out_of_bounds'], 'event' => null];
            }

            $idx = $y * $board->width + $x;

            if (array_key_exists($idx, $board->revealedCountMap())) {
                return ['result' => ['ok' => false, 'reason' => 'already_revealed'], 'event' => null];
            }

            // Battle Royale: can only flag cells adjacent to own territory
            if (! $room && $board->hasMutation('battle_royale')) {
                $playerCells = [];
                foreach ($board->revealed ?? [] as $entry) {
                    if (($entry[2] ?? 0) === $playerId) {
                        $playerCells[$entry[0]] = true;
                    }
                }
                if (! empty($playerCells)) {
                    $adjacent = false;
                    for ($dy = -1; $dy <= 1 && ! $adjacent; $dy++) {
                        for ($dx = -1; $dx <= 1 && ! $adjacent; $dx++) {
                            if ($dx === 0 && $dy === 0) {
                                continue;
                            }
                            $nx = $x + $dx;
                            $ny = $y + $dy;
                            if ($nx >= 0 && $nx < $board->width && $ny >= 0 && $ny < $board->height) {
                                if (isset($playerCells[$ny * $board->width + $nx])) {
                                    $adjacent = true;
                                }
                            }
                        }
                    }
                    if (! $adjacent) {
                        return ['result' => ['ok' => false, 'reason' => 'out_of_territory'], 'event' => null];
                    }
                }
            }

            // Normalize to [[idx, player_id], ...], dropping any legacy plain-int entries
            $flaggedPairs = array_values(array_filter($board->flagged ?? [], 'is_array'));
            $existingKey = null;
            foreach ($flaggedPairs as $k => [$fIdx]) {
                if ($fIdx === $idx) {
                    $existingKey = $k;
                    break;
                }
            }

            if ($existingKey !== null) {
                // Only the flag owner may remove their own flag
                if ($flaggedPairs[$existingKey][1] !== $playerId) {
                    return ['result' => ['ok' => false, 'reason' => 'not_owner'], 'event' => null];
                }
                // Detonated mine flags are permanent — nobody can remove them
                if (! empty($flaggedPairs[$existingKey][3])) {
                    return ['result' => ['ok' => false, 'reason' => 'detonated_mine'], 'event' => null];
                }
                array_splice($flaggedPairs, $existingKey, 1);
                $isFlagged = false;
            } else {
                // Cap: max active flags per player. Grows with demonstrated skill —
                // see Player::flagLimit().
                $flagLimit = $player->flagLimit();
                $playerFlagCount = count(array_filter($flaggedPairs, fn ($e) => $e[1] === $playerId));
                if ($playerFlagCount >= $flagLimit) {
                    return ['result' => ['ok' => false, 'reason' => 'flag_limit', 'limit' => $flagLimit], 'event' => null];
                }
                $placedAt = time();
                $flaggedPairs[] = [$idx, $playerId, $placedAt];
                $isFlagged = true;
            }
            $board->flagged = $flaggedPairs;
            $won = $isFlagged && $board->isWon();
            if ($won) {
                $board->status = 'won';
            }
            $board->save();

            $color = $isFlagged ? $player->color : '';
            $username = $isFlagged ? $player->username : '';
            $txData = [
                'result' => ['ok' => true, 'idx' => $idx, 'flagged' => $isFlagged, 'color' => $color, 'username' => $username, 'placedAt' => $isFlagged ? $placedAt : null, 'status' => $board->status],
                'event' => new CellFlagged($idx, $isFlagged, $playerId, $color, $username, false, $isFlagged ? $placedAt : null, $board->status, $channel),
                'boardId' => $board->id,
            ];
            if ($won) {
                $txData['wonFlagged'] = $board->flagged;
                $txData['wonMineSet'] = array_flip($board->mines ?? []);
            }

            return $txData;
        });

        $result = $txResult['result'];
        $event = $txResult['event'];

        // On public-game win triggered by this flag, award bonuses to all players
        if (! $room && $result['ok'] && ($result['status'] ?? null) === 'won') {
            $validFlagsByPlayer = Player::applyWinFlagBonuses($txResult['wonFlagged'], $txResult['wonMineSet']);
            $player->refresh();
            $result['flagBonus'] = $validFlagsByPlayer[$playerId] ?? 0;
            $result['newScore'] = $player->score;
        }

        if ($result['ok'] && $event) {
            dispatch(fn () => broadcast($event))->afterResponse();
        }

        // Schedule auto-removal of bad flags after 10 minutes (only for non-winning flags)
        if ($result['ok'] && ($result['flagged'] ?? false) && isset($result['placedAt']) && ($result['status'] ?? null) !== 'won') {
            AutoUnflagCell::dispatch($result['idx'], $playerId, $result['placedAt'], $txResult['boardId'], $channel)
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
        if (! $playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session']);
        }

        $room = $request->attributes->get('room') ?? $request->route('room');
        $channel = $this->boardChannel($room);

        if ($room) {
            // Private rooms have their own owner-controlled chording toggle,
            // independent of the public game's admin-controlled one.
            if (GameBoard::where('slug', $room)->value('chording_enabled') === false) {
                return response()->json(['ok' => false, 'reason' => 'chording_disabled']);
            }
        } else {
            if (! Cache::get('minesweeper:chording_enabled', config('game.chording_enabled', true))) {
                return response()->json(['ok' => false, 'reason' => 'chording_disabled']);
            }

            // Purist's Wet Dream mutation: chording always disabled regardless of global toggle
            $boardCheck = GameBoard::current();
            if ($boardCheck->hasMutation('purists_wet_dream')) {
                return response()->json(['ok' => false, 'reason' => 'chording_disabled']);
            }
        }

        $timeoutUntil = Cache::get($this->timeoutKey($room, $playerId));
        if ($timeoutUntil && $timeoutUntil > time()) {
            return response()->json(['ok' => false, 'reason' => 'timeout', 'until' => $timeoutUntil]);
        }

        $player = Player::find($playerId);
        if (! $player) {
            return response()->json(['ok' => false, 'reason' => 'no_player']);
        }
        $player->recordActivity($request);

        $txResult = DB::transaction(function () use ($x, $y, $player, $room) {
            $board = $this->boardLockQuery($room)->lockForUpdate()->firstOrFail();

            if ($board->status !== 'playing') {
                return ['result' => ['ok' => false, 'reason' => 'game_not_active']];
            }
            if ($x < 0 || $x >= $board->width || $y < 0 || $y >= $board->height) {
                return ['result' => ['ok' => false, 'reason' => 'out_of_bounds']];
            }

            $idx = $y * $board->width + $x;

            $revMap = $board->revealedCountMap();

            // Target must be a revealed, numbered (non-zero) cell
            if (! isset($revMap[$idx]) || $revMap[$idx] === 0) {
                return ['result' => ['ok' => false, 'reason' => 'not_a_number']];
            }

            $cellCount = $revMap[$idx];
            $flagSet = $board->flaggedIdxSet();
            $mineSet = array_flip($board->mines ?? []);

            // Collect the 8 neighbours
            $neighbours = [];
            for ($dy = -1; $dy <= 1; $dy++) {
                for ($dx = -1; $dx <= 1; $dx++) {
                    if ($dx === 0 && $dy === 0) {
                        continue;
                    }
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
                if (isset($flagSet[$ny * $board->width + $nx])) {
                    $adjFlagCount++;
                }
            }
            if ($adjFlagCount !== $cellCount) {
                return ['result' => ['ok' => false, 'reason' => 'flag_count_mismatch']];
            }

            // Walk unflagged, unrevealed neighbours in order; stop entirely at the
            // first mine (matching the original per-neighbour early-exit), collecting
            // the safe ones so they can be flood-revealed in a single batch call
            // instead of once per neighbour.
            $safeCellsToReveal = [];
            $mineHitIdx = null;
            foreach ($neighbours as [$nx, $ny]) {
                $nIdx = $ny * $board->width + $nx;
                if (isset($flagSet[$nIdx]) || isset($revMap[$nIdx])) {
                    continue;
                }

                if (isset($mineSet[$nIdx])) {
                    $mineHitIdx = $nIdx;
                    break;
                }

                $safeCellsToReveal[] = [$nx, $ny];
            }

            $allNewCells = $safeCellsToReveal ? $board->floodRevealBatch($safeCellsToReveal, $player->id) : [];

            if ($mineHitIdx !== null) {
                $board->flagged = array_merge($board->flagged ?? [], [[$mineHitIdx, $player->id, time(), true]]);
                if ($board->isWon()) {
                    $board->status = 'won';
                }
                $board->save();
                $txData = [
                    'result' => ['__mine_hit' => true, 'idx' => $mineHitIdx],
                    'finalStatus' => $board->status,
                    'boardId' => $board->id,
                    'mutations' => $board->mutations ?? [],
                ];
                if ($board->status === 'won') {
                    $txData['flagged'] = $board->flagged;
                    $txData['mineSet'] = array_flip($board->mines ?? []);
                }

                return $txData;
            }

            if (empty($allNewCells)) {
                return ['result' => ['ok' => true, 'status' => $board->status, 'cells' => []], 'chunks' => [], 'finalStatus' => $board->status];
            }

            if ($board->isWon()) {
                $board->status = 'won';
            }
            $board->save();

            $chunks = array_chunk($allNewCells, 500);

            $txData = [
                'result' => ['ok' => true, 'status' => $board->status, 'cells' => $allNewCells],
                'chunks' => $chunks,
                'finalStatus' => $board->status,
                'boardId' => $board->id,
            ];
            if ($board->status === 'won') {
                $txData['flagged'] = $board->flagged ?? [];
                $txData['mineSet'] = array_flip($board->mines ?? []);
            }

            return $txData;
        });

        $result = $txResult['result'];

        if ($result['__mine_hit'] ?? false) {
            $mutations = $txResult['mutations'] ?? [];
            $cooldown = in_array('hardcore', $mutations) ? 1800 : config('game.mine_cooldown', 180);
            $minePenalty = in_array('high_stakes', $mutations) ? 30 : 3;
            $until = time() + $cooldown;
            $triggeredAt = time();
            Cache::put($this->timeoutKey($room, $playerId), $until, $cooldown);
            $finalStatus = $txResult['finalStatus'] ?? 'playing';
            if ($room) {
                $bs = BoardScore::firstOrCreate(['board_id' => $txResult['boardId'], 'player_id' => $playerId], ['score' => 0, 'cells_cleared' => 0]);
                $bs->decrement('score', $minePenalty);
                $bs->increment('mines_hit');
                $mineHitScore = $bs->fresh()->score;
            } else {
                $player->decrement('score', $minePenalty);
                $player->decrement('lifetime_score', $minePenalty);
                $player->increment('mines_hit');
                // Per-board mines_hit for the public game's history — score/cells_cleared for
                // it still live on `players` and only land in board_scores at rotation time.
                BoardScore::firstOrCreate(['board_id' => $txResult['boardId'], 'player_id' => $playerId], ['score' => 0, 'cells_cleared' => 0])->increment('mines_hit');
                if ($finalStatus === 'won') {
                    Player::applyWinFlagBonuses($txResult['flagged'], $txResult['mineSet']);
                }
                $player->refresh();
                $mineHitScore = $player->score;
            }
            dispatch(fn () => broadcast(new CellFlagged($result['idx'], true, $playerId, $player->color, $player->username, true, $triggeredAt, $finalStatus, $channel)))->afterResponse();
            dispatch(fn () => broadcast(new PlayerTimeout($playerId, $result['idx'], $until, $player->username, $player->color, $channel)))->afterResponse();

            return response()->json(['ok' => false, 'reason' => 'mine', 'until' => $until, 'mineIdx' => $result['idx'], 'triggeredAt' => $triggeredAt, 'newScore' => $mineHitScore, 'status' => $finalStatus, 'unlockedAchievements' => $room ? [] : Achievement::checkForPlayer($player)]);
        }

        if (! ($result['ok'] ?? false)) {
            return response()->json($result);
        }

        $newScore = null;
        $bonusPoints = 0;
        $chunks = $txResult['chunks'];
        $cellCount = count($result['cells'] ?? []);
        if ($cellCount > 0) {
            if ($room) {
                $bs = BoardScore::firstOrCreate(['board_id' => $txResult['boardId'], 'player_id' => $playerId], ['score' => 0, 'cells_cleared' => 0]);
                $oldClearedCells = $bs->cells_cleared;
                $milestones = intdiv($oldClearedCells + $cellCount, 5) - intdiv($oldClearedCells, 5);
                $bonusPoints = $milestones * 3;
                $totalPoints = $cellCount + $bonusPoints;
                $bs->increment('cells_cleared', $cellCount);
                $bs->increment('score', $totalPoints);
                $newScore = $bs->fresh()->score;
            } else {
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
        }

        // On public-game win, award +1 per valid flag to each player who placed one
        if (! $room && $txResult['finalStatus'] === 'won') {
            $validFlagsByPlayer = Player::applyWinFlagBonuses($txResult['flagged'], $txResult['mineSet']);
            if (isset($validFlagsByPlayer[$playerId])) {
                $player->refresh();
                $newScore = $player->score;
            }
        }

        foreach ($chunks as $i => $chunk) {
            $isLast = ($i === count($chunks) - 1);
            dispatch(fn () => broadcast(new CellsRevealed($chunk, $isLast ? $txResult['finalStatus'] : 'playing', $player->id, $player->color, $player->username, $x, $y, $isLast ? $newScore : null, $channel)))->afterResponse();
        }

        $result['newScore'] = $newScore;
        $result['bonusPoints'] = $bonusPoints;
        if (! $room && $txResult['finalStatus'] === 'won') {
            $result['flagBonus'] = $validFlagsByPlayer[$playerId] ?? 0;
        }
        $result['unlockedAchievements'] = $room ? [] : Achievement::checkForPlayer($player);

        return response()->json($result);
    }

    /**
     * Receive this player's cursor position and return all other active players' cursors.
     * Active = last_active_at within GAME_CURSOR_TTL seconds.
     */
    public function cursor(Request $request): JsonResponse
    {
        $playerId = session('player_id');
        if (! $playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session']);
        }

        $player = Player::find($playerId);
        if (! $player) {
            return response()->json(['ok' => false, 'reason' => 'no_player']);
        }

        // Resolve the board this player is currently viewing (null = public game)
        $room = $request->route('room');
        $boardId = $room ? GameBoard::where('slug', $room)->value('id') : null;

        $x = $request->input('x');
        $y = $request->input('y');

        $player->cursor_x = is_numeric($x) && $x >= 0 ? (int) $x : null;
        $player->cursor_y = is_numeric($y) && $y >= 0 ? (int) $y : null;
        $player->current_board_id = $boardId;
        $player->last_active_at = now();
        $player->save();

        if ($player->cursor_x !== null && $player->cursor_y !== null) {
            $cursorEvent = new CursorMoved(
                $player->id,
                $player->username,
                $player->color,
                $player->cursor_x,
                $player->cursor_y,
                $player->is_developer,
                $this->boardChannel($room),
            );
            dispatch(fn () => broadcast($cursorEvent))->afterResponse();
        }

        $ttl = config('game.cursor_ttl', 60);
        $query = Player::where('id', '!=', $playerId)
            ->whereNotNull('cursor_x')
            ->whereNotNull('cursor_y')
            ->where('last_active_at', '>=', now()->subSeconds($ttl));

        // Scope cursors to this board so private-room and public-game players
        // don't see each other's cursor positions.
        if ($boardId === null) {
            $query->whereNull('current_board_id');
        } else {
            $query->where('current_board_id', $boardId);
        }

        $others = $query
            ->select(['id', 'username', 'color', 'cursor_x', 'cursor_y', 'is_developer'])
            ->get()
            ->map(fn ($p) => [
                'playerId' => $p->id,
                'x' => $p->cursor_x,
                'y' => $p->cursor_y,
                'color' => $p->color,
                'username' => $p->username,
                'isDeveloper' => $p->is_developer,
            ]);

        return response()->json(['ok' => true, 'cursors' => $others]);
    }

    /**
     * Clear this player's cursor (e.g. on idle timeout) and notify other players
     * so it disappears from their screens immediately instead of waiting for TTL expiry.
     */
    public function clearCursor(Request $request): JsonResponse
    {
        $playerId = session('player_id');
        if (! $playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session']);
        }

        $player = Player::find($playerId);
        if (! $player) {
            return response()->json(['ok' => false, 'reason' => 'no_player']);
        }

        $room = $request->route('room');

        $player->cursor_x = null;
        $player->cursor_y = null;
        $player->save();

        broadcast(new CursorCleared($player->id, $this->boardChannel($room)));

        return response()->json(['ok' => true]);
    }

    /**
     * Return all recently active players with their current game score and cursor position.
     * For private rooms, scores come from board_scores and only players in that room are shown.
     * For the public game, only players with no current_board_id are shown.
     */
    public function players(Request $request): JsonResponse
    {
        $callerId = session('player_id');
        $ttl = config('game.cursor_ttl', 60);
        $room = $request->route('room');

        if ($room) {
            $board = GameBoard::where('slug', $room)->first();
            if (! $board) {
                return response()->json(['top5' => [], 'my_rank' => null, 'players' => []]);
            }
            $boardId = $board->id;

            // Top 5 by room score
            $top5 = BoardScore::where('board_scores.board_id', $boardId)
                ->orderByDesc('board_scores.score')
                ->limit(5)
                ->join('players', 'players.id', '=', 'board_scores.player_id')
                ->select('board_scores.player_id as id', 'players.username', 'players.color', 'players.is_developer', 'players.email', 'board_scores.score')
                ->get()
                ->map(fn ($r) => ['id' => $r->id, 'username' => $r->username, 'color' => $r->color, 'is_developer' => (bool) $r->is_developer, 'gravatar' => Player::gravatarUrlFor($r->email), 'score' => $r->score]);

            // My rank in this room
            $myRank = null;
            if ($callerId) {
                $myScore = BoardScore::where(['board_id' => $boardId, 'player_id' => $callerId])->value('score') ?? 0;
                $myRank = BoardScore::where('board_id', $boardId)->where('score', '>', $myScore)->count() + 1;
            }

            // All room scores keyed by player_id for O(1) lookup
            $boardScores = BoardScore::where('board_id', $boardId)->pluck('score', 'player_id');

            $players = Player::where('current_board_id', $boardId)
                ->where('last_active_at', '>=', now()->subSeconds($ttl))
                ->select(['id', 'username', 'color', 'is_developer', 'email', 'cursor_x', 'cursor_y'])
                ->get()
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'username' => $p->username,
                    'color' => $p->color,
                    'is_developer' => $p->is_developer,
                    'gravatar' => $p->gravatarUrl(),
                    'score' => $boardScores[$p->id] ?? 0,
                    'cursor_x' => $p->cursor_x,
                    'cursor_y' => $p->cursor_y,
                ])
                ->sortByDesc('score')
                ->values();

            return response()->json(['top5' => $top5, 'my_rank' => $myRank, 'players' => $players]);
        }

        // ── Public game ───────────────────────────────────────────────────────

        // Top 5 by current-game score
        $top5 = Player::where('is_banned', false)
            ->orderByDesc('score')
            ->limit(5)
            ->select(['id', 'username', 'color', 'is_developer', 'email', 'score'])
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'username' => $p->username,
                'color' => $p->color,
                'is_developer' => $p->is_developer,
                'gravatar' => $p->gravatarUrl(),
                'score' => $p->score,
            ]);

        // Caller's rank (1-based), null if not logged in
        $myRank = null;
        if ($callerId) {
            $myScore = Player::where('id', $callerId)->value('score');
            if ($myScore !== null) {
                $myRank = Player::where('score', '>', $myScore)->count() + 1;
            }
        }

        // Recently active public-game players only
        $players = Player::where('last_active_at', '>=', now()->subSeconds($ttl))
            ->where('is_banned', false)
            ->whereNull('current_board_id')
            ->select(['id', 'username', 'color', 'is_developer', 'email', 'score', 'cursor_x', 'cursor_y'])
            ->orderByDesc('score')
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'username' => $p->username,
                'color' => $p->color,
                'is_developer' => $p->is_developer,
                'gravatar' => $p->gravatarUrl(),
                'score' => $p->score,
                'cursor_x' => $p->cursor_x,
                'cursor_y' => $p->cursor_y,
            ]);

        return response()->json([
            'top5' => $top5,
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
            GameBoard::where('is_current', true)->delete();
            $board = GameBoard::createFresh();
            Player::query()->update(['score' => 0, 'cells_cleared' => 0, 'win_flag_bonus' => null]);
        });

        broadcast(new GameReset($board->width, $board->height, $board->mine_count));

        return response()->json(['ok' => true]);
    }

    /**
     * Return all private rooms created by the current player, newest first.
     */
    public function myRooms(Request $request): JsonResponse
    {
        $playerId = session('player_id');
        if (! $playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session'], 401);
        }

        $rooms = GameBoard::where('owner_id', $playerId)
            ->orderByDesc('created_at')
            ->get(['slug', 'name', 'width', 'height', 'mine_count', 'status', 'created_at'])
            ->map(fn ($b) => [
                'slug' => $b->slug,
                'name' => $b->name,
                'width' => $b->width,
                'height' => $b->height,
                'mine_count' => $b->mine_count,
                'status' => $b->status,
                'url' => route('room.show', ['room' => $b->slug]),
            ]);

        return response()->json(['ok' => true, 'rooms' => $rooms]);
    }

    /**
     * Let a private room's owner end the game early. Marks the board 'ended',
     * which blocks further reveals/flags/chords the same way a win does, and
     * notifies everyone currently in the room over the socket.
     */
    public function endRoom(Request $request): JsonResponse
    {
        $playerId = session('player_id');
        if (! $playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session'], 401);
        }

        $room = $request->route('room');

        $txResult = DB::transaction(function () use ($room, $playerId) {
            $board = $this->boardLockQuery($room)->lockForUpdate()->first();
            if (! $board) {
                return ['ok' => false, 'reason' => 'not_found'];
            }
            if ((int) $board->owner_id !== (int) $playerId) {
                return ['ok' => false, 'reason' => 'not_owner'];
            }
            if (in_array($board->status, ['won', 'ended'], true)) {
                return ['ok' => false, 'reason' => 'already_over'];
            }

            $board->status = 'ended';
            $board->save();

            return ['ok' => true];
        });

        if ($txResult['ok']) {
            broadcast(new RoomEnded($this->boardChannel($room)));

            return response()->json($txResult);
        }

        $status = match ($txResult['reason']) {
            'not_found' => 404,
            'not_owner' => 403,
            default => 422,
        };

        return response()->json($txResult, $status);
    }

    /**
     * Let a private room's owner permanently delete it, along with its scores.
     */
    public function deleteRoom(Request $request): JsonResponse
    {
        $playerId = session('player_id');
        if (! $playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session'], 401);
        }

        $result = $this->authorizeRoomOwner($request->route('room'), $playerId);
        if ($result instanceof JsonResponse) {
            return $result;
        }
        $board = $result;

        DB::transaction(function () use ($board) {
            BoardScore::where('board_id', $board->id)->delete();
            $board->delete();
        });

        return response()->json(['ok' => true]);
    }

    /**
     * Let a private room's owner regenerate the board: same width, height,
     * and mine count, freshly shuffled mines, scores for this room reset.
     */
    public function regenerateRoom(Request $request): JsonResponse
    {
        $playerId = session('player_id');
        if (! $playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session'], 401);
        }

        $room = $request->route('room');
        $result = $this->authorizeRoomOwner($room, $playerId);
        if ($result instanceof JsonResponse) {
            return $result;
        }
        $board = $result;

        DB::transaction(function () use ($board) {
            BoardScore::where('board_id', $board->id)->delete();
            $board->update([
                'mines' => [],
                'revealed' => [],
                'flagged' => [],
                'status' => 'new',
            ]);
        });

        broadcast(new GameReset($board->width, $board->height, $board->mine_count, $this->boardChannel($room)));

        return response()->json(['ok' => true]);
    }

    /**
     * Let a private room's owner toggle chording on/off for that room only —
     * independent of the public game's admin-controlled chording toggle.
     */
    public function toggleRoomChording(Request $request): JsonResponse
    {
        $playerId = session('player_id');
        if (! $playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session'], 401);
        }

        $room = $request->route('room');
        $result = $this->authorizeRoomOwner($room, $playerId);
        if ($result instanceof JsonResponse) {
            return $result;
        }
        $board = $result;

        $board->chording_enabled = ! $board->chording_enabled;
        $board->save();

        broadcast(new RoomChordingToggled($this->boardChannel($room), $board->chording_enabled));

        return response()->json(['ok' => true, 'enabled' => $board->chording_enabled]);
    }

    /**
     * Let a private room's owner remove a player from that room. The kicked
     * player keeps their account and can still play elsewhere — they just
     * can no longer act in this room.
     */
    public function kickFromRoom(Request $request): JsonResponse
    {
        $playerId = session('player_id');
        if (! $playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session'], 401);
        }

        $room = $request->route('room');
        $result = $this->authorizeRoomOwner($room, $playerId);
        if ($result instanceof JsonResponse) {
            return $result;
        }
        $board = $result;

        $data = $request->validate([
            'player_id' => ['required', 'integer'],
        ]);
        $targetId = (int) $data['player_id'];

        if ($targetId === (int) $board->owner_id) {
            return response()->json(['ok' => false, 'reason' => 'cannot_kick_owner'], 422);
        }

        $target = Player::find($targetId);
        if (! $target) {
            return response()->json(['ok' => false, 'reason' => 'not_found'], 404);
        }

        RoomBan::firstOrCreate(['board_id' => $board->id, 'player_id' => $targetId]);

        // Drop them out of the room's "active players" list immediately.
        if ($target->current_board_id === $board->id) {
            $target->update(['current_board_id' => null]);
        }

        broadcast(new RoomPlayerKicked($this->boardChannel($room), $targetId, $target->username));

        return response()->json(['ok' => true]);
    }

    /**
     * Let a private room's owner set (or clear) a display name for it.
     */
    public function renameRoom(Request $request): JsonResponse
    {
        $playerId = session('player_id');
        if (! $playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session'], 401);
        }

        $room = $request->route('room');
        $result = $this->authorizeRoomOwner($room, $playerId);
        if ($result instanceof JsonResponse) {
            return $result;
        }
        $board = $result;

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:40', new NotProfane],
        ]);

        $name = isset($data['name']) ? trim($data['name']) : null;
        $board->name = $name === '' ? null : $name;
        $board->save();

        broadcast(new RoomRenamed($this->boardChannel($room), $board->name));

        return response()->json(['ok' => true, 'name' => $board->name]);
    }

    // ─── Room wrappers ───────────────────────────────────────────────────────────
    //
    // Laravel dispatches controller methods positionally via array_values($params).
    // For /room/{room}/reveal/{x}/{y} the injected order is (request, room, x, y).
    // If reveal() only declares ($request, $x, $y) the slug lands in $x → TypeError.
    // These thin wrappers accept the correct positional signature, store the room
    // on the request attributes, then delegate to the shared action methods.

    public function revealInRoom(Request $request, string $room, int $x, int $y): JsonResponse
    {
        $request->attributes->set('room', $room);

        return $this->reveal($request, $x, $y);
    }

    public function flagInRoom(Request $request, string $room, int $x, int $y): JsonResponse
    {
        $request->attributes->set('room', $room);

        return $this->flag($request, $x, $y);
    }

    public function chordInRoom(Request $request, string $room, int $x, int $y): JsonResponse
    {
        $request->attributes->set('room', $room);

        return $this->chord($request, $x, $y);
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────────

    /**
     * Load the room's board and verify the given player owns it. Returns the
     * board on success, or an error JsonResponse the caller should return as-is.
     */
    private function authorizeRoomOwner(?string $room, int $playerId): GameBoard|JsonResponse
    {
        $board = $room ? GameBoard::where('slug', $room)->first() : null;
        if (! $board) {
            return response()->json(['ok' => false, 'reason' => 'not_found'], 404);
        }
        if ((int) $board->owner_id !== $playerId) {
            return response()->json(['ok' => false, 'reason' => 'not_owner'], 403);
        }

        return $board;
    }

    /**
     * Return a query builder scoped to the correct board:
     * the private room identified by $slug, or the current public board.
     */
    private function boardLockQuery(?string $room): Builder
    {
        return $room
            ? GameBoard::withDeferredMines()->where('slug', $room)
            : GameBoard::withDeferredMines()->where('is_current', true);
    }

    /**
     * Render consecutive `hrtime(true)` checkpoints (first key is the start)
     * as a `Server-Timing` header, so each stage's cost is visible in the
     * browser's network panel.
     *
     * @param  array<string, int>  $timings
     */
    private function serverTiming(array $timings): string
    {
        $parts = [];
        $previous = array_shift($timings);
        foreach ($timings as $name => $at) {
            $parts[] = sprintf('%s;dur=%.1f', str_replace('+', '_', $name), ($at - $previous) / 1e6);
            $previous = $at;
        }

        return implode(', ', $parts);
    }

    /** WebSocket channel name for a given room slug (null = public board). */
    private function boardChannel(?string $room): string
    {
        return $room ? "game.{$room}" : 'game';
    }

    /** Cache key for a player's mine-hit timeout, scoped to main vs. private game. */
    private function timeoutKey(?string $room, int $playerId): string
    {
        return $room
            ? "minesweeper:timeout:room:{$room}:{$playerId}"
            : "minesweeper:timeout:main:{$playerId}";
    }
}
