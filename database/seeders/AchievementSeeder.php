<?php

namespace Database\Seeders;

use App\Models\Achievement;
use Illuminate\Database\Seeder;

class AchievementSeeder extends Seeder
{
    /**
     * Seed the built-in, stat-based achievements. Safe to re-run — existing
     * achievements are matched and updated by key rather than duplicated.
     */
    public function run(): void
    {
        $achievements = [
            [
                'key' => 'first-steps',
                'name' => 'First Steps',
                'description' => 'Play your first game.',
                'icon' => 'fa-solid fa-shoe-prints',
                'hidden' => false,
                'condition_type' => 'games_played',
                'condition_threshold' => 1,
            ],
            [
                'key' => 'veteran-sweeper',
                'name' => 'Veteran Sweeper',
                'description' => 'Play 25 games.',
                'icon' => 'fa-solid fa-medal',
                'hidden' => false,
                'condition_type' => 'games_played',
                'condition_threshold' => 25,
            ],
            [
                'key' => 'board-champion',
                'name' => 'Board Champion',
                'description' => 'Win a game.',
                'icon' => 'fa-solid fa-crown',
                'hidden' => false,
                'condition_type' => 'games_won',
                'condition_threshold' => 1,
            ],
            [
                'key' => 'serial-winner',
                'name' => 'Serial Winner',
                'description' => 'Win 10 games.',
                'icon' => 'fa-solid fa-trophy',
                'hidden' => false,
                'condition_type' => 'games_won',
                'condition_threshold' => 10,
            ],
            [
                'key' => 'boom',
                'name' => 'Boom!',
                'description' => 'Hit a mine.',
                'icon' => 'fa-solid fa-bomb',
                'hidden' => true,
                'condition_type' => 'mines_hit',
                'condition_threshold' => 1,
            ],
            [
                'key' => 'demolition-expert',
                'name' => 'Demolition Expert',
                'description' => 'Hit 25 mines. There is dedication, and then there is this.',
                'icon' => 'fa-solid fa-skull-crossbones',
                'hidden' => true,
                'condition_type' => 'mines_hit',
                'condition_threshold' => 25,
            ],
            [
                'key' => 'high-roller',
                'name' => 'High Roller',
                'description' => 'Reach 1,000 lifetime score.',
                'icon' => 'fa-solid fa-coins',
                'hidden' => false,
                'condition_type' => 'lifetime_score',
                'condition_threshold' => 1000,
            ],
            [
                'key' => 'legend',
                'name' => 'Legend',
                'description' => 'Reach 10,000 lifetime score.',
                'icon' => 'fa-solid fa-star',
                'hidden' => false,
                'condition_type' => 'lifetime_score',
                'condition_threshold' => 10000,
            ],
            [
                'key' => 'cell-clearer',
                'name' => 'Cell Clearer',
                'description' => 'Clear 5,000 cells over your lifetime.',
                'icon' => 'fa-solid fa-broom',
                'hidden' => false,
                'condition_type' => 'lifetime_cells_cleared',
                'condition_threshold' => 5000,
            ],
            [
                'key' => 'personal-best',
                'name' => 'Personal Best',
                'description' => 'Score 100+ points in a single game.',
                'icon' => 'fa-solid fa-chart-line',
                'hidden' => false,
                'condition_type' => 'best_score',
                'condition_threshold' => 100,
            ],
        ];

        foreach ($achievements as $achievement) {
            Achievement::updateOrCreate(
                ['key' => $achievement['key']],
                [
                    'name' => $achievement['name'],
                    'description' => $achievement['description'],
                    'icon' => $achievement['icon'],
                    'hidden' => $achievement['hidden'],
                    'active' => true,
                    'unlock_type' => 'condition',
                    'condition_type' => $achievement['condition_type'],
                    'condition_threshold' => $achievement['condition_threshold'],
                ]
            );
        }
    }
}
