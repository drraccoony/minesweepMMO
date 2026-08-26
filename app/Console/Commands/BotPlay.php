<?php

namespace App\Console\Commands;

use App\Events\CellFlagged;
use App\Events\CellsRevealed;
use App\Events\PlayerTimeout;
use App\Models\BoardScore;
use App\Models\GameBoard;
use App\Models\Player;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class BotPlay extends Command
{
    protected $signature = 'game:bot
        {--moves=0       : Number of moves to make (0 = run until stopped)}
        {--interval=3    : Seconds between moves}
        {--username=     : Override the generated bot username}
        {--room=         : Target a specific private room slug}';

    protected $description = 'Spawns a bot player that automatically plays the current game';

    // ── Probability thresholds (out of 1000) ─────────────────────────────────
    // Roll ≤ P_MINE  → accidental mine hit (if mines exist on frontier)
    // Roll ≤ P_FLAG  → smart flag on a frontier mine
    // Roll  > P_FLAG → reveal a safe frontier cell
    private const P_MINE = 15;    // 1.5 %

    private const P_FLAG = 165;   // 15.0 %

    private const ADJECTIVES = ['Swift', 'Brave', 'Lucky', 'Sneaky', 'Clever', 'Bold',
        'Fuzzy', 'Zappy', 'Nimble', 'Dusty', 'Gritty', 'Sly'];

    private const NOUNS = ['Miner', 'Sweeper', 'Digger', 'Scout', 'Explorer',
        'Pioneer', 'Spelunker', 'Probe', 'Badger', 'Drone'];

    private const COLORS = ['#ef4444', '#f97316', '#eab308', '#22c55e', '#14b8a6',
        '#3b82f6', '#8b5cf6', '#ec4899', '#f8fafc', '#94a3b8'];

    private bool $running = true;

    /** Current focus cell (board coordinates). Bot works within a radius of this point. */
    private int $focusX = -1;

    private int $focusY = -1;

    /** Chebyshev radius around the focus point to pull frontier cells from. */
    private const FOCUS_RADIUS = 8;

    public function handle(): int
    {
        $this->trap([SIGINT, SIGTERM], function () {
            $this->running = false;
            $this->newLine();
            $this->info('Bot stopping…');
        });

        $player = $this->createBotPlayer();
        $room = $this->option('room') ?: null;
        $interval = max(1, (int) $this->option('interval'));
        $maxMoves = (int) $this->option('moves');
        $done = 0;
        $timeoutUntil = 0; // unix ts when bot's mine-hit cooldown expires

        $this->info("Bot <comment>{$player->username}</comment> (ID {$player->id}) is ready. "
            .($maxMoves > 0 ? "Making {$maxMoves} moves." : 'Running until stopped.'));

        while ($this->running && ($maxMoves === 0 || $done < $maxMoves)) {
            // ── Respect mine-hit cooldown ─────────────────────────────────────
            if (time() < $timeoutUntil) {
                $remaining = $timeoutUntil - time();
                $this->line("  <comment>⏳ Timed out ({$remaining}s remaining)…</comment>");
                sleep(min($interval, $remaining + 1));

                continue;
            }

            // ── Load fresh board ─────────────────────────────────────────────
            $board = $room
                ? GameBoard::where('slug', $room)->first()
                : GameBoard::where('is_current', true)->first();

            if (! $board) {
                $this->error('Board not found.');

                return self::FAILURE;
            }

            if ($board->status === 'won') {
                $this->line('  Game is won — waiting for a new game…');
                sleep($interval);

                continue;
            }

            // ── Mark the bot active on this board, same as a human's cursor poll ──
            $player->current_board_id = $room ? $board->id : null;
            $player->last_active_at = now();
            $player->save();

            // ── Make one move ─────────────────────────────────────────────────
            $mineHit = $this->makeMove($player, $board, $room);
            if ($mineHit) {
                $timeoutUntil = time() + config('game.mine_cooldown', 180);
            }

            $done++;

            if ($this->running && ($maxMoves === 0 || $done < $maxMoves)) {
                sleep($interval);
            }
        }

        $this->info("Bot finished after {$done} move(s).");

        return self::SUCCESS;
    }

    // ── Move logic ────────────────────────────────────────────────────────────

    /**
     * Decide and execute one move. Returns true if a mine was hit.
     */
    private function makeMove(Player $player, GameBoard $board, ?string $room): bool
    {
        $mineSet = array_flip($board->mines ?? []);
        $revMap = array_flip(array_column($board->revealed ?? [], 0));
        $flagSet = $board->flaggedIdxSet();

        // Board not yet started — pick a start point, set focus, kick off mine generation
        if ($board->status === 'new' || empty($revMap)) {
            $x = rand(5, $board->width - 6);
            $y = rand(5, $board->height - 6);
            $this->focusX = $x;
            $this->focusY = $y;
            $this->line("  🔲 First reveal at ({$x},{$y}) — generating mines");
            $this->doReveal($player, $board, $x, $y, $room);

            return false;
        }

        // Anchor focus to a random revealed cell on the very first move after load
        if ($this->focusX < 0) {
            $revIdxs = array_keys($revMap);
            $anchor = $revIdxs[array_rand($revIdxs)];
            $this->focusX = $anchor % $board->width;
            $this->focusY = intdiv($anchor, $board->width);
        }

        // Build frontier filtered to the focus radius
        [$safeFrontier, $mineFrontier] = $this->buildFrontier($board, $revMap, $flagSet, $mineSet);

        // If the local area is clear, drift focus to the nearest global frontier cell
        if (empty($safeFrontier) && empty($mineFrontier)) {
            [$allSafe, $allMine] = $this->buildFrontier($board, $revMap, $flagSet, $mineSet, PHP_INT_MAX);
            $allFrontier = array_merge($allSafe, $allMine);
            if (empty($allFrontier)) {
                $this->line('  No frontier cells anywhere.');

                return false;
            }
            $nearest = $this->nearestCell($allFrontier);
            $this->focusX = $nearest['x'];
            $this->focusY = $nearest['y'];
            $this->line("  🧭 Local area cleared — moving focus to ({$this->focusX},{$this->focusY})");
            [$safeFrontier, $mineFrontier] = $this->buildFrontier($board, $revMap, $flagSet, $mineSet);
        }

        // Cells deduced as certain mines from numbered-cell constraints (local radius)
        $certainMines = $this->findCertainMines($board, $revMap, $flagSet);

        $roll = mt_rand(1, 1000);

        // ── Accidental mine hit (very rare) ───────────────────────────────────
        if ($roll <= self::P_MINE && ! empty($mineFrontier)) {
            $cell = $mineFrontier[array_rand($mineFrontier)];
            $this->line("  <error> 💥 Oops! Bot hits mine at ({$cell['x']},{$cell['y']}) </error>");
            $this->doMineHit($player, $board, $cell, $room);
            $this->focusX = $cell['x'];
            $this->focusY = $cell['y'];

            return true;
        }

        // ── Deduction-based flagging ───────────────────────────────────────────
        // If constraint analysis identified certain mines nearby, flag one of them
        // (skip occasionally so the bot doesn't instantly flag everything)
        if (! empty($certainMines) && mt_rand(1, 100) <= 75) {
            $cell = $certainMines[array_rand($certainMines)];
            $this->line("  🚩 Flag (certain) at ({$cell['x']},{$cell['y']})");
            $this->doFlag($player, $board, $cell, $room);
            $this->focusX = $cell['x'];
            $this->focusY = $cell['y'];

            return false;
        }

        // ── Reveal a safe frontier cell ────────────────────────────────────────
        if (! empty($safeFrontier)) {
            $cell = $safeFrontier[array_rand($safeFrontier)];
            $this->line("  🔲 Reveal at ({$cell['x']},{$cell['y']})");
            $this->doReveal($player, $board, $cell['x'], $cell['y'], $room);
            $this->focusX = $cell['x'];
            $this->focusY = $cell['y'];

            return false;
        }

        // ── Fallback: flag a remaining certain mine or any local mine ──────────
        $toFlag = ! empty($certainMines) ? $certainMines : $mineFrontier;
        if (! empty($toFlag)) {
            $cell = $toFlag[array_rand($toFlag)];
            $this->line("  🚩 Flag (fallback) at ({$cell['x']},{$cell['y']})");
            $this->doFlag($player, $board, $cell, $room);
            $this->focusX = $cell['x'];
            $this->focusY = $cell['y'];
        }

        return false;
    }

    /**
     * Returns [safeFrontier, mineFrontier] filtered to within $radius (Chebyshev) of the focus.
     * Pass PHP_INT_MAX as $radius to get the full global frontier.
     */
    private function buildFrontier(GameBoard $board, array $revMap, array $flagSet, array $mineSet, int $radius = -1): array
    {
        $radius = $radius < 0 ? self::FOCUS_RADIUS : $radius;
        $safe = [];
        $mine = [];
        $seen = [];

        foreach (array_keys($revMap) as $idx) {
            $cx = $idx % $board->width;
            $cy = intdiv($idx, $board->width);

            foreach ($this->cellNeighbours($cx, $cy, $board) as [$nx, $ny]) {
                $nIdx = $ny * $board->width + $nx;
                if (isset($revMap[$nIdx]) || isset($flagSet[$nIdx]) || isset($seen[$nIdx])) {
                    continue;
                }
                // Chebyshev distance from focus
                if (max(abs($nx - $this->focusX), abs($ny - $this->focusY)) > $radius) {
                    continue;
                }
                $seen[$nIdx] = true;
                $cell = ['idx' => $nIdx, 'x' => $nx, 'y' => $ny];
                if (isset($mineSet[$nIdx])) {
                    $mine[] = $cell;
                } else {
                    $safe[] = $cell;
                }
            }
        }

        return [$safe, $mine];
    }

    /**
     * Constraint-based mine deduction.
     *
     * For every revealed numbered cell within the focus radius, if the number of
     * remaining unflagged unrevealed neighbours equals the cell's mine count minus
     * its already-flagged neighbours, those neighbours must all be mines.
     *
     * Returns unique cells (within the focus radius) that are certainly mines.
     */
    private function findCertainMines(GameBoard $board, array $revMap, array $flagSet): array
    {
        // Build idx → count map from the revealed array
        $countMap = [];
        foreach ($board->revealed as $entry) {
            if ($entry[1] > 0) { // only numbered cells matter
                $countMap[$entry[0]] = $entry[1];
            }
        }

        $certain = [];
        $seen = [];

        foreach ($countMap as $idx => $count) {
            $cx = $idx % $board->width;
            $cy = intdiv($idx, $board->width);

            // Only analyse cells within (or adjacent to) the focus radius
            if (max(abs($cx - $this->focusX), abs($cy - $this->focusY)) > self::FOCUS_RADIUS + 1) {
                continue;
            }

            $flaggedNeighbours = 0;
            $unrevealedUnflagged = [];

            foreach ($this->cellNeighbours($cx, $cy, $board) as [$nx, $ny]) {
                $nIdx = $ny * $board->width + $nx;
                if (isset($flagSet[$nIdx])) {
                    $flaggedNeighbours++;
                } elseif (! isset($revMap[$nIdx])) {
                    $unrevealedUnflagged[] = ['idx' => $nIdx, 'x' => $nx, 'y' => $ny];
                }
            }

            $remainingMines = $count - $flaggedNeighbours;

            // All unknowns must be mines
            if ($remainingMines > 0 && $remainingMines === count($unrevealedUnflagged)) {
                foreach ($unrevealedUnflagged as $cell) {
                    if (! isset($seen[$cell['idx']]) && ! isset($flagSet[$cell['idx']])) {
                        // Only include cells within the focus radius
                        if (max(abs($cell['x'] - $this->focusX), abs($cell['y'] - $this->focusY)) <= self::FOCUS_RADIUS) {
                            $seen[$cell['idx']] = true;
                            $certain[] = $cell;
                        }
                    }
                }
            }
        }

        return $certain;
    }

    /**
     * Returns the cell from $cells closest to the current focus (Euclidean).
     */
    private function nearestCell(array $cells): array
    {
        $best = null;
        $bestDist = PHP_INT_MAX;
        foreach ($cells as $cell) {
            $d = ($cell['x'] - $this->focusX) ** 2 + ($cell['y'] - $this->focusY) ** 2;
            if ($d < $bestDist) {
                $bestDist = $d;
                $best = $cell;
            }
        }

        return $best;
    }

    // ── Actions ───────────────────────────────────────────────────────────────

    private function doReveal(Player $player, GameBoard $board, int $x, int $y, ?string $room): void
    {
        $channel = $this->boardChannel($room);
        $newScore = null;
        $bonusPoints = 0;

        DB::transaction(function () use ($player, $board, $x, $y, $room, $channel, &$newScore, &$bonusPoints) {
            $fresh = GameBoard::lockForUpdate()->find($board->id);

            if ($fresh->status === 'new') {
                $fresh->status = 'playing';
                $fresh->generateMines($x, $y);
            }

            $newCells = $fresh->floodReveal($x, $y, $player->id);
            $won = $fresh->isWon();
            if ($won) {
                $fresh->status = 'won';
            }
            $fresh->save();

            if (empty($newCells)) {
                return;
            }

            // ── Award score, exactly as a human player's reveal would ──────────
            $cellCount = count($newCells);
            if ($room) {
                $bs = BoardScore::firstOrCreate(['board_id' => $fresh->id, 'player_id' => $player->id], ['score' => 0, 'cells_cleared' => 0]);
                $oldCleared = $bs->cells_cleared;
                $milestones = intdiv($oldCleared + $cellCount, 5) - intdiv($oldCleared, 5);
                $bonusPoints = $milestones * 3;
                $bs->increment('cells_cleared', $cellCount);
                $bs->increment('score', $cellCount + $bonusPoints);
                $newScore = $bs->fresh()->score;
            } else {
                $oldCleared = $player->cells_cleared;
                $milestones = intdiv($oldCleared + $cellCount, 5) - intdiv($oldCleared, 5);
                $bonusPoints = $milestones * 3;
                $totalPoints = $cellCount + $bonusPoints;
                $player->increment('cells_cleared', $cellCount);
                $player->increment('score', $totalPoints);
                $player->increment('lifetime_score', $totalPoints);
                $player->refresh();
                $newScore = $player->score;

                if ($won) {
                    $validFlagsByPlayer = Player::applyWinFlagBonuses($fresh->flagged ?? [], array_flip($fresh->mines ?? []));
                    if (isset($validFlagsByPlayer[$player->id])) {
                        $player->refresh();
                        $newScore = $player->score;
                    }
                }
            }

            $chunks = array_chunk($newCells, 500);
            $last = count($chunks) - 1;
            foreach ($chunks as $i => $chunk) {
                broadcast(new CellsRevealed(
                    $chunk,
                    $i === $last ? $fresh->status : 'playing',
                    $player->id,
                    $player->color,
                    $player->username,
                    $x, $y,
                    $i === $last ? $newScore : null,
                    $channel
                ));
            }
        });

        if ($newScore !== null) {
            $bonus = $bonusPoints > 0 ? " (+{$bonusPoints} bonus)" : '';
            $this->line("    <info>score: {$newScore}{$bonus}</info>");
        }
    }

    private function doFlag(Player $player, GameBoard $board, array $cell, ?string $room): void
    {
        $channel = $this->boardChannel($room);

        DB::transaction(function () use ($player, $board, $cell, $room, $channel) {
            $fresh = GameBoard::lockForUpdate()->find($board->id);
            $flagSet = $fresh->flaggedIdxSet();

            if (isset($flagSet[$cell['idx']])) {
                return;
            } // already flagged

            $fresh->flagged = array_merge($fresh->flagged ?? [], [
                [$cell['idx'], $player->id, time(), false],
            ]);
            $won = $fresh->isWon();
            if ($won) {
                $fresh->status = 'won';
            }
            $fresh->save();

            broadcast(new CellFlagged(
                $cell['idx'], true,
                $player->id, $player->color, $player->username,
                false, time(), $fresh->status,
                $channel
            ));

            // Flagging the winning mine awards the same end-of-game bonus a player gets.
            if ($won && ! $room) {
                Player::applyWinFlagBonuses($fresh->flagged, array_flip($fresh->mines ?? []));
            }
        });
    }

    private function doMineHit(Player $player, GameBoard $board, array $cell, ?string $room): void
    {
        $channel = $this->boardChannel($room);
        $cooldown = config('game.mine_cooldown', 180);
        $until = time() + $cooldown;

        DB::transaction(function () use ($player, $board, $cell, $room, $channel, $until) {
            $fresh = GameBoard::lockForUpdate()->find($board->id);

            $fresh->flagged = array_merge($fresh->flagged ?? [], [
                [$cell['idx'], $player->id, time(), true],
            ]);
            $won = $fresh->isWon();
            if ($won) {
                $fresh->status = 'won';
            }
            $fresh->save();

            // Same mine penalty a human player pays (scaled up under the High Stakes mutation).
            $minePenalty = in_array('high_stakes', $fresh->mutations ?? []) ? 30 : 3;

            if ($room) {
                $bs = BoardScore::firstOrCreate(['board_id' => $fresh->id, 'player_id' => $player->id], ['score' => 0, 'cells_cleared' => 0]);
                $bs->decrement('score', $minePenalty);
            } else {
                $player->decrement('score', $minePenalty);
                $player->decrement('lifetime_score', $minePenalty);
                $player->increment('mines_hit');
                if ($won) {
                    Player::applyWinFlagBonuses($fresh->flagged, array_flip($fresh->mines ?? []));
                }
                $player->refresh();
            }

            broadcast(new CellFlagged(
                $cell['idx'], true,
                $player->id, $player->color, $player->username,
                true, time(), $fresh->status,
                $channel
            ));

            broadcast(new PlayerTimeout(
                (string) $player->id,
                $cell['idx'],
                $until,
                $player->username,
                $player->color,
                $channel
            ));
        });
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function cellNeighbours(int $x, int $y, GameBoard $board): array
    {
        $result = [];
        foreach ([[-1, -1], [-1, 0], [-1, 1], [0, -1], [0, 1], [1, -1], [1, 0], [1, 1]] as [$dy, $dx]) {
            $nx = $x + $dx;
            $ny = $y + $dy;
            if ($nx >= 0 && $nx < $board->width && $ny >= 0 && $ny < $board->height) {
                $result[] = [$nx, $ny];
            }
        }

        return $result;
    }

    private function boardChannel(?string $room): string
    {
        return $room ? "game.{$room}" : 'game';
    }

    private function createBotPlayer(): Player
    {
        $username = $this->option('username') ?: $this->generateUsername();

        // Ensure uniqueness by re-rolling on collision
        while (Player::whereRaw('LOWER(username) = LOWER(?)', [$username])->exists()) {
            $username = $this->generateUsername();
        }

        $player = Player::create([
            'username' => $username,
            'color' => self::COLORS[array_rand(self::COLORS)],
            'password' => Hash::make(str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT)),
        ]);

        $this->info("Created bot player: <comment>{$player->username}</comment> · color {$player->color} · ID {$player->id}");

        return $player;
    }

    private function generateUsername(): string
    {
        return self::ADJECTIVES[array_rand(self::ADJECTIVES)]
             .self::NOUNS[array_rand(self::NOUNS)]
             .rand(10, 99);
    }
}
