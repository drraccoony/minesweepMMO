<?php

namespace App\Console\Commands;

use App\Models\GameBoard;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BackfillBoardScores extends Command
{
    protected $signature = 'game:backfill-board-scores
        {--dry-run : Preview what would be created without saving it}';

    protected $description = 'Reconstruct board_scores for past public games that predate score snapshotting, from each board\'s stored revealed/flagged cell data';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $alreadyCoveredBoardIds = DB::table('board_scores')->distinct()->pluck('board_id');

        $boards = GameBoard::whereNull('slug')
            ->where('is_current', false)
            ->whereNotIn('id', $alreadyCoveredBoardIds)
            ->orderBy('id')
            ->get();

        if ($boards->isEmpty()) {
            $this->info('Nothing to backfill — every past public board already has scores.');

            return self::SUCCESS;
        }

        $this->warn('Reconstructed scores are an upper bound, not exact: mine-hit penalties were '
            .'never persisted per-board and can\'t be recovered, so anyone who hit a mine during a '
            .'backfilled game will show a higher score than they actually had, and mines_hit will '
            .'show as 0 for every backfilled board. Cells cleared and the win-flag bonus (for won '
            .'boards) are exact. Players who only hit mines and never cleared a cell or placed a '
            .'valid flag leave no trace and can\'t be recovered at all.');

        $rows = [];
        $insertedTotal = 0;

        DB::beginTransaction();

        foreach ($boards as $board) {
            $scores = $this->reconstructScores($board);

            if ($scores->isEmpty()) {
                continue;
            }

            $now = now();
            DB::table('board_scores')->insert($scores->map(fn ($s) => [
                'board_id' => $board->id,
                'player_id' => $s['player_id'],
                'score' => $s['score'],
                'cells_cleared' => $s['cells_cleared'],
                'win_flag_bonus' => $s['win_flag_bonus'],
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());

            $rows[] = ["#{$board->id}", "{$board->width}×{$board->height}", $board->status, $scores->count()];
            $insertedTotal += $scores->count();
        }

        $dryRun ? DB::rollBack() : DB::commit();

        if (empty($rows)) {
            $this->info('No recoverable player activity found on any past board.');

            return self::SUCCESS;
        }

        $this->table(['Board', 'Size', 'Status', 'Scores created'], $rows);

        $summary = "{$insertedTotal} board_scores row(s) created across ".count($rows).' board(s).';
        $this->info($dryRun ? "Dry run — {$summary} No changes were saved." : $summary);

        return self::SUCCESS;
    }

    /**
     * Reconstruct each participating player's score for a single board from
     * its persisted revealed/flagged cell data.
     *
     * @return Collection<int, array{player_id: int, score: int, cells_cleared: int, win_flag_bonus: int}>
     */
    private function reconstructScores(GameBoard $board): Collection
    {
        $cellsByPlayer = [];
        foreach ($board->revealed ?? [] as $entry) {
            $playerId = (int) ($entry[2] ?? 0);
            if ($playerId <= 0) {
                continue; // unattributed — predates per-cell player tracking
            }
            $cellsByPlayer[$playerId] = ($cellsByPlayer[$playerId] ?? 0) + 1;
        }

        $winFlagBonusByPlayer = [];
        if ($board->status === 'won') {
            $mineSet = array_flip($board->mines ?? []);
            foreach ($board->flagged ?? [] as $entry) {
                if (! is_array($entry) || ! isset($entry[1])) {
                    continue; // legacy entries with no player attribution
                }
                [$idx, $playerId] = $entry;
                $playerId = (int) $playerId;
                if ($playerId > 0 && isset($mineSet[$idx])) {
                    $winFlagBonusByPlayer[$playerId] = ($winFlagBonusByPlayer[$playerId] ?? 0) + 1;
                }
            }
        }

        $playerIds = array_unique(array_merge(array_keys($cellsByPlayer), array_keys($winFlagBonusByPlayer)));

        return collect($playerIds)->map(function ($playerId) use ($cellsByPlayer, $winFlagBonusByPlayer) {
            $cellsCleared = $cellsByPlayer[$playerId] ?? 0;
            $winFlagBonus = $winFlagBonusByPlayer[$playerId] ?? 0;
            // The +3-per-5-cells milestone bonus telescopes exactly to this
            // regardless of how reveals were batched, so it's fully exact.
            $clearBonus = intdiv($cellsCleared, 5) * 3;

            return [
                'player_id' => $playerId,
                'score' => $cellsCleared + $clearBonus + $winFlagBonus,
                'cells_cleared' => $cellsCleared,
                'win_flag_bonus' => $winFlagBonus,
            ];
        })->values();
    }
}
