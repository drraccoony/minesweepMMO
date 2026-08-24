<?php

namespace Tests\Feature;

use App\Models\Player;
use App\Models\Report;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private function makePlayer(string $username = 'tester'): Player
    {
        return Player::create([
            'username' => $username,
            'password' => Hash::make('12345'),
            'color' => '#3b82f6',
        ]);
    }

    public function test_a_visitor_can_report_a_player(): void
    {
        $reported = $this->makePlayer('griefer');

        $response = $this->post(route('player.report', 'griefer'), [
            'reason' => 'Kept placing flags on other players\' cells to grief them.',
        ]);

        $response->assertRedirect(route('player.profile', 'griefer'));
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('reports', [
            'reported_player_id' => $reported->id,
            'reporter_player_id' => null,
            'status' => 'pending',
        ]);
    }

    public function test_a_logged_in_reporter_is_attached_to_the_report(): void
    {
        $reported = $this->makePlayer('griefer');
        $reporter = $this->makePlayer('witness');

        $this->withSession(['player_id' => $reporter->id])
            ->post(route('player.report', 'griefer'), ['reason' => 'Spamming offensive chat messages.']);

        $this->assertDatabaseHas('reports', [
            'reported_player_id' => $reported->id,
            'reporter_player_id' => $reporter->id,
        ]);
    }

    public function test_reason_is_required(): void
    {
        $this->makePlayer('griefer');

        $response = $this->post(route('player.report', 'griefer'), ['reason' => '']);

        $response->assertSessionHasErrors('reason');
        $this->assertDatabaseCount('reports', 0);
    }

    public function test_a_player_cannot_report_themselves(): void
    {
        $player = $this->makePlayer('tester');

        $response = $this->withSession(['player_id' => $player->id])
            ->post(route('player.report', 'tester'), ['reason' => 'Testing self report.']);

        $response->assertSessionHasErrors();
        $this->assertDatabaseCount('reports', 0);
    }

    public function test_a_banned_reporter_cannot_submit_reports(): void
    {
        $reported = $this->makePlayer('griefer');
        $reporter = $this->makePlayer('banneduser');
        $reporter->update(['is_banned' => true]);

        $response = $this->withSession(['player_id' => $reporter->id])
            ->post(route('player.report', 'griefer'), ['reason' => 'Testing banned reporter.']);

        $response->assertSessionHasErrors();
        $this->assertDatabaseCount('reports', 0);
    }

    public function test_reports_are_rate_limited_per_ip(): void
    {
        $this->makePlayer('griefer');

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('player.report', 'griefer'), ['reason' => "Report number {$i} here."]);
        }
        $response = $this->post(route('player.report', 'griefer'), ['reason' => 'One report too many here.']);

        $response->assertSessionHasErrors();
        $this->assertDatabaseCount('reports', 5);
    }

    public function test_admin_can_view_reports(): void
    {
        $reported = $this->makePlayer('griefer');
        Report::create([
            'reported_player_id' => $reported->id,
            'reason' => 'Being disruptive.',
            'status' => 'pending',
        ]);

        $response = $this->withSession(['admin_authed' => true])->get(route('admin.reports'));

        $response->assertStatus(200);
        $response->assertSee('griefer');
        $response->assertSee('Being disruptive.');
    }

    public function test_reports_page_requires_admin_session(): void
    {
        $response = $this->get(route('admin.reports'));

        $response->assertRedirect(route('admin'));
    }

    public function test_admin_can_dismiss_a_report(): void
    {
        $reported = $this->makePlayer('griefer');
        $report = Report::create([
            'reported_player_id' => $reported->id,
            'reason' => 'Being disruptive.',
            'status' => 'pending',
        ]);

        $response = $this->withSession(['admin_authed' => true])
            ->post(route('admin.reports.dismiss', $report));

        $response->assertRedirect(route('admin.reports'));
        $this->assertDatabaseHas('reports', ['id' => $report->id, 'status' => 'dismissed']);
        $this->assertFalse($reported->fresh()->is_banned);
    }

    public function test_admin_can_ban_the_reported_player(): void
    {
        $reported = $this->makePlayer('griefer');
        $report = Report::create([
            'reported_player_id' => $reported->id,
            'reason' => 'Being disruptive.',
            'status' => 'pending',
        ]);

        $response = $this->withSession(['admin_authed' => true])
            ->post(route('admin.reports.ban', $report));

        $response->assertRedirect(route('admin.reports'));
        $this->assertTrue($reported->fresh()->is_banned);
        $this->assertDatabaseHas('reports', ['id' => $report->id, 'status' => 'banned']);
    }

    public function test_banning_resolves_other_pending_reports_against_the_same_player(): void
    {
        $reported = $this->makePlayer('griefer');
        $reportOne = Report::create(['reported_player_id' => $reported->id, 'reason' => 'First complaint here.', 'status' => 'pending']);
        $reportTwo = Report::create(['reported_player_id' => $reported->id, 'reason' => 'Second complaint here.', 'status' => 'pending']);

        $this->withSession(['admin_authed' => true])->post(route('admin.reports.ban', $reportOne));

        $this->assertDatabaseHas('reports', ['id' => $reportOne->id, 'status' => 'banned']);
        $this->assertDatabaseHas('reports', ['id' => $reportTwo->id, 'status' => 'banned']);
    }

    public function test_managing_reports_requires_admin_session(): void
    {
        $reported = $this->makePlayer('griefer');
        $report = Report::create(['reported_player_id' => $reported->id, 'reason' => 'Being disruptive.', 'status' => 'pending']);

        $dismiss = $this->post(route('admin.reports.dismiss', $report));
        $ban = $this->post(route('admin.reports.ban', $report));

        $dismiss->assertStatus(403);
        $ban->assertStatus(403);
        $this->assertFalse($reported->fresh()->is_banned);
    }
}
