<?php

namespace App\Console\Commands;

use App\Models\Achievement;
use App\Models\Player;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncAchievements extends Command
{
    protected $signature = 'achievements:sync
        {--dry-run : Preview unlocks without saving them}';

    protected $description = 'Retroactively unlock condition-based achievements for every player who already qualifies';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $totalPlayers = Player::count();

        if ($totalPlayers === 0) {
            $this->info('No players found.');

            return self::SUCCESS;
        }

        $this->info("Checking {$totalPlayers} player(s) for achievements they already qualify for…");

        $rows = [];
        $unlockedCount = 0;

        DB::beginTransaction();

        Player::query()->orderBy('id')->chunkById(200, function ($players) use (&$rows, &$unlockedCount) {
            foreach ($players as $player) {
                $unlocked = Achievement::checkForPlayer($player);
                if (empty($unlocked)) {
                    continue;
                }
                $unlockedCount += count($unlocked);
                $rows[] = [$player->username, collect($unlocked)->pluck('name')->implode(', ')];
            }
        });

        $dryRun ? DB::rollBack() : DB::commit();

        if (empty($rows)) {
            $this->info('No players qualified for any new achievements.');

            return self::SUCCESS;
        }

        $this->table(['Player', 'Achievements unlocked'], $rows);

        $summary = "{$unlockedCount} achievement(s) unlocked across ".count($rows).' player(s).';
        $this->info($dryRun ? "Dry run — {$summary} No changes were saved." : $summary);

        return self::SUCCESS;
    }
}
