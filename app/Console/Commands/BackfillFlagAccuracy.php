<?php

namespace App\Console\Commands;

use App\Models\GameBoard;
use App\Models\Player;
use Illuminate\Console\Command;

class BackfillFlagAccuracy extends Command
{
    protected $signature = 'game:backfill-flag-accuracy
        {--dry-run : Preview what would change without saving it}';

    protected $description = 'One-time: credit players\' correct_flags for flags already sitting on real '
        .'mines on live boards, so the dynamic flag limit accounts for trust earned before that counter '
        .'existed. Safe to re-run — it only ever raises correct_flags up to what\'s verifiable right now, '
        .'never lowers it, so it never double-credits.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $boards = GameBoard::whereIn('status', ['playing', 'new'])
            ->whereNotNull('flagged')
            ->get(['id', 'mines', 'flagged', 'flags_table']);

        $creditByPlayer = [];

        foreach ($boards as $board) {
            $mineSet = array_flip($board->mines ?? []);

            foreach ($board->flagged ?? [] as $entry) {
                if (! is_array($entry) || ! isset($entry[0], $entry[1])) {
                    continue; // legacy entries with no player attribution
                }

                // Skip the auto-placed marker left when a player detonates a mine —
                // that credits the cell to whoever hit it, not whoever predicted it.
                if (! empty($entry[3])) {
                    continue;
                }

                [$idx, $playerId] = $entry;
                if (isset($mineSet[$idx])) {
                    $creditByPlayer[$playerId] = ($creditByPlayer[$playerId] ?? 0) + 1;
                }
            }
        }

        if (empty($creditByPlayer)) {
            $this->info('No correctly-flagged mines found on any live board — nothing to backfill.');

            return self::SUCCESS;
        }

        $rows = [];

        foreach ($creditByPlayer as $playerId => $creditable) {
            $player = Player::find($playerId);
            if (! $player) {
                continue; // stale player_id left in old flag data
            }

            $before = $player->correct_flags;
            $after = max($before, $creditable);

            if ($after === $before) {
                continue; // already has at least this much credit — nothing to raise
            }

            // Preview the resulting limit in memory before deciding whether to save.
            $player->correct_flags = $after;
            $newLimit = $player->flagLimit();

            $rows[] = [$player->username, $before, $creditable, $after, $newLimit];

            if (! $dryRun) {
                $player->save();
            }
        }

        if (empty($rows)) {
            $this->info('Every player already has at least as much correct_flags credit as their live boards show — nothing to backfill.');

            return self::SUCCESS;
        }

        $this->table(['Player', 'correct_flags before', 'Verifiable now', 'correct_flags after', 'New flag limit'], $rows);

        $summary = count($rows).' player(s) credited.';
        $this->info($dryRun ? "Dry run — {$summary} No changes were saved." : $summary);

        return self::SUCCESS;
    }
}
