<?php

namespace Tests\Feature;

use App\Models\Achievement;
use App\Models\GameBoard;
use App\Models\Player;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AchievementTest extends TestCase
{
    use RefreshDatabase;

    private function makePlayer(): Player
    {
        return Player::create([
            'username' => 'tester',
            'password' => Hash::make('12345'),
            'color' => '#3b82f6',
        ]);
    }

    private function makeRoom(Player $owner, string $slug = 'testroom1'): GameBoard
    {
        return GameBoard::create([
            'width' => 20,
            'height' => 10,
            'mine_count' => 10,
            'mines' => [],
            'revealed' => [],
            'flagged' => [],
            'status' => 'playing',
            'is_current' => false,
            'slug' => $slug,
            'owner_id' => $owner->id,
        ]);
    }

    public function test_visiting_with_matching_badge_param_unlocks_achievement_for_joined_player(): void
    {
        $achievement = Achievement::create([
            'key' => 'fm2026-panel',
            'name' => 'Attended FM2026 Minesweeper Panel',
            'description' => 'Scanned the QR code at the panel.',
            'hidden' => false,
            'active' => true,
        ]);
        $player = $this->makePlayer();

        $response = $this->withSession(['player_id' => $player->id])->get('/?badge=fm2026-panel');

        $response->assertStatus(200);
        $this->assertTrue($player->fresh()->hasAchievement('fm2026-panel'));
        $this->assertDatabaseHas('player_achievement', [
            'player_id' => $player->id,
            'achievement_id' => $achievement->id,
        ]);
    }

    public function test_badge_param_is_ignored_without_a_joined_session(): void
    {
        Achievement::create([
            'key' => 'fm2026-panel',
            'name' => 'Attended FM2026 Minesweeper Panel',
            'description' => 'Scanned the QR code at the panel.',
        ]);

        $response = $this->get('/?badge=fm2026-panel');

        $response->assertStatus(200);
        $this->assertDatabaseCount('player_achievement', 0);
    }

    public function test_badge_param_is_ignored_when_achievement_inactive(): void
    {
        Achievement::create([
            'key' => 'fm2026-panel',
            'name' => 'Attended FM2026 Minesweeper Panel',
            'description' => 'Scanned the QR code at the panel.',
            'active' => false,
        ]);
        $player = $this->makePlayer();

        $this->withSession(['player_id' => $player->id])->get('/?badge=fm2026-panel');

        $this->assertFalse($player->fresh()->hasAchievement('fm2026-panel'));
    }

    public function test_unlocking_twice_does_not_duplicate_the_pivot_row(): void
    {
        Achievement::create([
            'key' => 'fm2026-panel',
            'name' => 'Attended FM2026 Minesweeper Panel',
            'description' => 'Scanned the QR code at the panel.',
        ]);
        $player = $this->makePlayer();

        $this->withSession(['player_id' => $player->id])->get('/?badge=fm2026-panel');
        $this->withSession(['player_id' => $player->id])->get('/?badge=fm2026-panel');

        $this->assertDatabaseCount('player_achievement', 1);
    }

    public function test_admin_can_create_a_url_param_achievement(): void
    {
        $response = $this->withSession(['admin_authed' => true])->post('/admin/achievements', [
            'key' => 'fm2026-panel',
            'name' => 'Attended FM2026 Minesweeper Panel',
            'description' => 'Scanned the QR code at the panel.',
            'icon' => 'fa-solid fa-microphone',
            'unlock_type' => 'url_param',
        ]);

        $response->assertRedirect(route('admin.achievements'));
        $this->assertDatabaseHas('achievements', [
            'key' => 'fm2026-panel',
            'name' => 'Attended FM2026 Minesweeper Panel',
            'unlock_type' => 'url_param',
            'condition_type' => null,
        ]);
    }

    public function test_admin_can_create_a_condition_achievement(): void
    {
        $response = $this->withSession(['admin_authed' => true])->post('/admin/achievements', [
            'key' => 'ten-wins',
            'name' => 'Ten Wins',
            'description' => 'Win ten games.',
            'unlock_type' => 'condition',
            'condition_type' => 'games_won',
            'condition_threshold' => 10,
        ]);

        $response->assertRedirect(route('admin.achievements'));
        $this->assertDatabaseHas('achievements', [
            'key' => 'ten-wins',
            'unlock_type' => 'condition',
            'condition_type' => 'games_won',
            'condition_threshold' => 10,
        ]);
    }

    public function test_creating_a_condition_achievement_requires_condition_fields(): void
    {
        $response = $this->withSession(['admin_authed' => true])->post('/admin/achievements', [
            'key' => 'ten-wins',
            'name' => 'Ten Wins',
            'description' => 'Win ten games.',
            'unlock_type' => 'condition',
        ]);

        $response->assertSessionHasErrors(['condition_type', 'condition_threshold']);
        $this->assertDatabaseCount('achievements', 0);
    }

    public function test_creating_an_achievement_requires_admin_session(): void
    {
        $response = $this->post('/admin/achievements', [
            'key' => 'fm2026-panel',
            'name' => 'Attended FM2026 Minesweeper Panel',
            'description' => 'Scanned the QR code at the panel.',
            'unlock_type' => 'url_param',
        ]);

        $response->assertStatus(403);
        $this->assertDatabaseCount('achievements', 0);
    }

    public function test_admin_can_delete_an_achievement(): void
    {
        $achievement = Achievement::create([
            'key' => 'fm2026-panel',
            'name' => 'Attended FM2026 Minesweeper Panel',
            'description' => 'Scanned the QR code at the panel.',
        ]);

        $response = $this->withSession(['admin_authed' => true])
            ->post("/admin/achievements/{$achievement->id}/delete");

        $response->assertRedirect(route('admin.achievements'));
        $this->assertDatabaseMissing('achievements', ['id' => $achievement->id]);
    }

    public function test_hidden_locked_achievement_name_is_not_leaked_on_profile_page(): void
    {
        Achievement::create([
            'key' => 'secret-badge',
            'name' => 'Super Secret Name',
            'description' => 'Super secret description.',
            'hidden' => true,
            'active' => true,
        ]);
        $this->makePlayer();

        $response = $this->get('/player/tester');

        $response->assertStatus(200);
        $response->assertDontSee('Super Secret Name');
        $response->assertDontSee('Super secret description.');
        $response->assertSee('Hidden Achievement');
    }

    public function test_multiple_hidden_locked_achievements_are_consolidated_into_a_count(): void
    {
        Achievement::create(['key' => 'secret-one', 'name' => 'Secret One', 'description' => 'First secret.', 'hidden' => true]);
        Achievement::create(['key' => 'secret-two', 'name' => 'Secret Two', 'description' => 'Second secret.', 'hidden' => true]);
        Achievement::create(['key' => 'secret-three', 'name' => 'Secret Three', 'description' => 'Third secret.', 'hidden' => true]);
        $this->makePlayer();

        $response = $this->get('/player/tester');

        $response->assertStatus(200);
        $response->assertSee('+3 Hidden Achievements');
        $response->assertDontSee('Secret One');
        $response->assertDontSee('Secret Two');
        $response->assertDontSee('Secret Three');
    }

    public function test_locked_visible_achievement_has_a_toggle_and_is_rendered_for_reveal(): void
    {
        Achievement::create([
            'key' => 'ten-wins',
            'name' => 'Ten Wins',
            'description' => 'Win ten games.',
            'unlock_type' => 'condition',
            'condition_type' => 'games_won',
            'condition_threshold' => 10,
        ]);
        $this->makePlayer();

        $response = $this->get('/player/tester');

        $response->assertStatus(200);
        $response->assertSee('Show locked achievements');
        $response->assertSee('Ten Wins');
        $response->assertSee('id="locked-achievements"', false);
    }

    public function test_toggle_is_not_shown_when_there_are_no_locked_visible_achievements(): void
    {
        $achievement = Achievement::create([
            'key' => 'fm2026-panel',
            'name' => 'Attended FM2026 Minesweeper Panel',
            'description' => 'Scanned the QR code at the panel.',
        ]);
        $player = $this->makePlayer();
        $player->achievements()->attach($achievement->id, ['unlocked_at' => now()]);

        $response = $this->get('/player/tester');

        $response->assertStatus(200);
        $response->assertDontSee('Show locked achievements');
    }

    public function test_unlocked_achievement_is_shown_on_profile_page(): void
    {
        $achievement = Achievement::create([
            'key' => 'fm2026-panel',
            'name' => 'Attended FM2026 Minesweeper Panel',
            'description' => 'Scanned the QR code at the panel.',
            'active' => true,
        ]);
        $player = $this->makePlayer();
        $player->achievements()->attach($achievement->id, ['unlocked_at' => now()]);

        $response = $this->get('/player/tester');

        $response->assertStatus(200);
        $response->assertSee('Attended FM2026 Minesweeper Panel');
    }

    public function test_condition_achievement_unlocks_once_stat_threshold_is_reached(): void
    {
        Achievement::create([
            'key' => 'ten-wins',
            'name' => 'Ten Wins',
            'description' => 'Win ten games.',
            'unlock_type' => 'condition',
            'condition_type' => 'games_won',
            'condition_threshold' => 10,
        ]);
        $player = $this->makePlayer();
        $player->update(['games_won' => 9]);

        $unlocked = Achievement::checkForPlayer($player->fresh());
        $this->assertSame([], $unlocked);
        $this->assertFalse($player->fresh()->hasAchievement('ten-wins'));

        $player->update(['games_won' => 10]);
        $unlocked = Achievement::checkForPlayer($player->fresh());

        $this->assertCount(1, $unlocked);
        $this->assertSame('ten-wins', $unlocked[0]['key']);
        $this->assertTrue($player->fresh()->hasAchievement('ten-wins'));
    }

    public function test_condition_achievement_check_does_not_reattach_already_unlocked(): void
    {
        $achievement = Achievement::create([
            'key' => 'ten-wins',
            'name' => 'Ten Wins',
            'description' => 'Win ten games.',
            'unlock_type' => 'condition',
            'condition_type' => 'games_won',
            'condition_threshold' => 10,
        ]);
        $player = $this->makePlayer();
        $player->update(['games_won' => 10]);
        $player->achievements()->attach($achievement->id, ['unlocked_at' => now()]);

        $unlocked = Achievement::checkForPlayer($player->fresh());

        $this->assertSame([], $unlocked);
        $this->assertDatabaseCount('player_achievement', 1);
    }

    public function test_condition_achievement_cannot_be_unlocked_by_guessing_the_badge_param(): void
    {
        Achievement::create([
            'key' => 'ten-wins',
            'name' => 'Ten Wins',
            'description' => 'Win ten games.',
            'unlock_type' => 'condition',
            'condition_type' => 'games_won',
            'condition_threshold' => 10,
        ]);
        $player = $this->makePlayer();

        $this->withSession(['player_id' => $player->id])->get('/?badge=ten-wins');

        $this->assertFalse($player->fresh()->hasAchievement('ten-wins'));
    }

    public function test_visiting_the_game_page_unlocks_condition_achievements_already_qualified_for(): void
    {
        Achievement::create([
            'key' => 'ten-wins',
            'name' => 'Ten Wins',
            'description' => 'Win ten games.',
            'unlock_type' => 'condition',
            'condition_type' => 'games_won',
            'condition_threshold' => 10,
        ]);
        $player = $this->makePlayer();
        $player->update(['games_won' => 10]);

        $response = $this->withSession(['player_id' => $player->id])->get('/');

        $response->assertStatus(200);
        $this->assertTrue($player->fresh()->hasAchievement('ten-wins'));
    }

    public function test_visiting_a_private_room_does_not_unlock_condition_achievements_already_qualified_for(): void
    {
        Achievement::create([
            'key' => 'ten-wins',
            'name' => 'Ten Wins',
            'description' => 'Win ten games.',
            'unlock_type' => 'condition',
            'condition_type' => 'games_won',
            'condition_threshold' => 10,
        ]);
        $player = $this->makePlayer();
        $player->update(['games_won' => 10]);
        $room = $this->makeRoom($player);

        $response = $this->withSession(['player_id' => $player->id])->get("/room/{$room->slug}");

        $response->assertStatus(200);
        $this->assertFalse($player->fresh()->hasAchievement('ten-wins'));
    }

    public function test_badge_param_is_ignored_when_visiting_a_private_room(): void
    {
        Achievement::create([
            'key' => 'fm2026-panel',
            'name' => 'Attended FM2026 Minesweeper Panel',
            'description' => 'Scanned the QR code at the panel.',
        ]);
        $player = $this->makePlayer();
        $room = $this->makeRoom($player);

        $this->withSession(['player_id' => $player->id])->get("/room/{$room->slug}?badge=fm2026-panel");

        $this->assertFalse($player->fresh()->hasAchievement('fm2026-panel'));
    }
}
