<?php

namespace App\Http\Controllers;

use App\Events\CellsRevealed;
use App\Events\GameReset;
use App\Models\Achievement;
use App\Models\BoardScore;
use App\Models\GameBoard;
use App\Models\Player;
use App\Models\Report;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Pusher\Pusher;

class AdminController extends Controller
{
    private const SESSION_KEY = 'admin_authed';

    public function index(): View
    {
        $authed = session(self::SESSION_KEY, false);

        $summary = [];
        if ($authed) {
            $board = GameBoard::current();
            $summary = [
                'board' => $board,
                'players_count' => Player::count(),
                'private_rooms_count' => GameBoard::whereNotNull('slug')->count(),
                'previous_games_count' => GameBoard::whereNull('slug')->where('is_current', false)->count(),
                'announcement_active' => Cache::has('minesweeper:announcement'),
                'achievements_count' => Achievement::count(),
                'pending_reports_count' => Report::where('status', 'pending')->count(),
            ];
        }

        return view('admin', [
            'authed' => $authed,
            'summary' => $summary,
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $input = $request->input('password', '');
        $expected = env('ADMIN_PASSWORD', '');

        if ($expected !== '' && hash_equals($expected, $input)) {
            $request->session()->put(self::SESSION_KEY, true);
        } else {
            return redirect()->route('admin')->withErrors(['password' => 'Incorrect password.']);
        }

        return redirect()->route('admin');
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('admin');
    }

    public function newGameForm(): View|RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            return redirect()->route('admin');
        }

        $currentBoard = GameBoard::current();

        return view('admin-new-game', [
            'activeMutations' => $currentBoard->mutations ?? [],
            'currentBoard' => $currentBoard,
        ]);
    }

    public function newGame(Request $request): RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            abort(403);
        }

        $data = $request->validate([
            'width' => ['required', 'integer', 'min:10', 'max:1200'],
            'height' => ['required', 'integer', 'min:10', 'max:1200'],
            'mine_pct' => ['required', 'numeric', 'min:1', 'max:90'],
            'mutations' => ['nullable', 'array'],
            'mutations.*' => ['in:hardcore,high_stakes,no_flagging,purists_wet_dream,fog_of_war,battle_royale'],
        ]);

        $width = (int) $data['width'];
        $height = (int) $data['height'];
        $mineCount = (int) round($width * $height * $data['mine_pct'] / 100);
        $mineCount = max(1, $mineCount);
        $mutations = array_values($data['mutations'] ?? []);

        /** @var GameBoard $board */
        $board = null;
        DB::transaction(function () use (&$board, $width, $height, $mineCount, $mutations) {
            $oldBoard = GameBoard::where('is_current', true)->first();
            $oldBoardWon = $oldBoard && $oldBoard->status === 'won';
            GameBoard::where('is_current', true)->update(['is_current' => false]);
            $board = GameBoard::createFresh($width, $height, $mineCount, $mutations);

            // Snapshot each participant's public-game score before it's folded
            // into lifetime totals and reset, so it shows up in their game
            // history (board_scores otherwise only tracks private rooms).
            // Upsert, not insert: a mine-hit during play may have already
            // created this board_scores row (to track mines_hit live), and
            // that count must survive rather than being overwritten here.
            if ($oldBoard) {
                $participants = DB::table('players')
                    ->where(function ($query) {
                        $query->where('score', '<>', 0)->orWhere('cells_cleared', '>', 0);
                    })
                    ->get(['id', 'score', 'cells_cleared', 'win_flag_bonus']);

                if ($participants->isNotEmpty()) {
                    $now = now();
                    DB::table('board_scores')->upsert(
                        $participants->map(fn ($p) => [
                            'board_id' => $oldBoard->id,
                            'player_id' => $p->id,
                            'score' => $p->score,
                            'cells_cleared' => $p->cells_cleared,
                            'win_flag_bonus' => $p->win_flag_bonus ?? 0,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ])->all(),
                        ['board_id', 'player_id'],
                        ['score', 'cells_cleared', 'win_flag_bonus', 'updated_at']
                    );
                }
            }

            DB::table('players')
                ->where('score', '>', 0)
                ->update([
                    'best_score' => DB::raw('CASE WHEN best_score IS NULL OR score > best_score THEN score ELSE best_score END'),
                ]);
            DB::table('players')->update([
                'lifetime_score' => DB::raw('lifetime_score + score'),
                'lifetime_cells_cleared' => DB::raw('lifetime_cells_cleared + cells_cleared'),
                'games_played' => DB::raw('games_played + 1'),
                'games_won' => $oldBoardWon ? DB::raw('games_won + 1') : DB::raw('games_won'),
                'score' => 0,
                'cells_cleared' => 0,
                'win_flag_bonus' => null,
            ]);
        });

        broadcast(new GameReset($board->width, $board->height, $board->mine_count, 'game', $board->mutations ?? []));

        return redirect()->route('admin.new-game')->with('success',
            "New {$width}×{$height} game created with {$mineCount} mines.");
    }

    /**
     * Administratively mark the current public board as won, applying the
     * same win-flag bonus every player who validly flagged a mine would get
     * from a natural win. games_won and lifetime-score folding still happen
     * the normal way, the next time a new game is created.
     */
    public function forceCompleteBoard(): RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            abort(403);
        }

        $board = GameBoard::where('is_current', true)->first();

        if (! $board) {
            return redirect()->route('admin.new-game')->withErrors(['force_complete' => 'There is no current board to complete.']);
        }
        if ($board->status === 'won') {
            return redirect()->route('admin.new-game')->withErrors(['force_complete' => 'The current board is already won.']);
        }

        DB::transaction(function () use ($board) {
            $board->status = 'won';
            $board->save();

            $mineSet = array_flip($board->mines ?? []);
            Player::applyWinFlagBonuses($board->flagged ?? [], $mineSet);
        });

        // Same event shape a natural win broadcasts via the triggering reveal
        // (empty cells, status won) so every connected client picks it up
        // exactly like an organic win — no dedicated frontend handling needed.
        broadcast(new CellsRevealed([], 'won', 0, '', '', 0, 0, null, 'game'));

        return redirect()->route('admin.new-game')->with('success', 'Current board marked as won — flag bonuses applied.');
    }

    public function settings(): View|RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            return redirect()->route('admin');
        }

        return view('admin-settings', [
            'chordingEnabled' => (bool) Cache::get('minesweeper:chording_enabled', config('game.chording_enabled', true)),
            'privateRoomsEnabled' => (bool) Cache::get('minesweeper:private_rooms_enabled', true),
        ]);
    }

    public function toggleChording(Request $request): RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            abort(403);
        }

        $current = Cache::get('minesweeper:chording_enabled', config('game.chording_enabled', true));
        Cache::forever('minesweeper:chording_enabled', ! $current);

        $label = $current ? 'disabled' : 'enabled';

        return redirect()->route('admin.settings')->with('success', "Chording {$label}.");
    }

    public function togglePrivateRooms(Request $request): RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            abort(403);
        }

        $current = Cache::get('minesweeper:private_rooms_enabled', true);
        Cache::forever('minesweeper:private_rooms_enabled', ! $current);

        $label = $current ? 'disabled' : 'enabled';

        return redirect()->route('admin.settings')->with('success', "Private rooms {$label}.");
    }

    public function announcementForm(): View|RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            return redirect()->route('admin');
        }

        return view('admin-announcement', [
            'announcement' => Cache::get('minesweeper:announcement'),
            'timezones' => \DateTimeZone::listIdentifiers(),
        ]);
    }

    public function updateAnnouncement(Request $request): RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            abort(403);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'body' => ['required', 'string', 'max:2000'],
            'target_date' => ['required', 'date_format:Y-m-d'],
            'target_time' => ['required', 'date_format:H:i'],
            'timezone' => ['required', 'timezone'],
            'lock_board' => ['nullable', 'boolean'],
        ]);

        $targetAt = Carbon::createFromFormat(
            'Y-m-d H:i',
            "{$data['target_date']} {$data['target_time']}",
            $data['timezone']
        )->setTimezone('UTC');

        Cache::forever('minesweeper:announcement', [
            'title' => $data['title'],
            'body' => $data['body'],
            'target_at' => $targetAt->toIso8601String(),
            'timezone' => $data['timezone'],
            'lock_board' => (bool) ($data['lock_board'] ?? false),
        ]);

        return redirect()->route('admin.announcement')->with('success', 'Announcement saved.');
    }

    public function clearAnnouncement(Request $request): RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            abort(403);
        }

        Cache::forget('minesweeper:announcement');

        return redirect()->route('admin.announcement')->with('success', 'Announcement cleared.');
    }

    public function players(): View|RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            return redirect()->route('admin');
        }

        $players = Player::orderBy('created_at', 'desc')->get();
        $flagCounts = [];
        $board = GameBoard::current();
        foreach ($board->flagged ?? [] as $entry) {
            if (is_array($entry) && isset($entry[1])) {
                $flagCounts[$entry[1]] = ($flagCounts[$entry[1]] ?? 0) + 1;
            }
        }

        return view('admin-players', [
            'players' => $players,
            'flagCounts' => $flagCounts,
        ]);
    }

    public function toggleDeveloper(Request $request): RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            abort(403);
        }

        $request->validate(['player_id' => ['required', 'integer']]);

        $player = Player::findOrFail($request->input('player_id'));
        $player->is_developer = ! $player->is_developer;
        $player->save();

        $label = $player->is_developer ? 'marked as a Developer' : 'no longer a Developer';

        return redirect()->route('admin.players')->with('success', "{$player->username} {$label}.");
    }

    public function toggleBan(Request $request): RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            abort(403);
        }

        $request->validate(['player_id' => ['required', 'integer']]);

        $player = Player::findOrFail($request->input('player_id'));
        $player->is_banned = ! $player->is_banned;
        $player->save();

        $label = $player->is_banned ? 'banned' : 'unbanned';

        return redirect()->route('admin.players')->with('success', "{$player->username} {$label}.");
    }

    public function deletePlayer(Request $request): RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            abort(403);
        }

        $request->validate(['player_id' => ['required', 'integer']]);

        $player = Player::findOrFail($request->input('player_id'));
        $username = $player->username;
        $player->delete();

        return redirect()->route('admin.players')->with('success', "{$username} deleted.");
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            abort(403);
        }

        $request->validate(['player_id' => ['required', 'integer']]);

        $player = Player::findOrFail($request->input('player_id'));
        $plain = str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
        $player->password = Hash::make($plain);
        $player->save();

        return redirect()->route('admin.players')->with('reset_info', [
            'username' => $player->username,
            'password' => $plain,
        ]);
    }

    public function previousGames(): View|RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            return redirect()->route('admin');
        }

        $games = GameBoard::withoutCellData()
            ->whereNull('slug')
            ->where('is_current', false)
            ->orderByDesc('created_at')
            ->get()
            ->map(function (GameBoard $board) {
                $playerCount = BoardScore::where('board_id', $board->id)->count();
                $topScore = BoardScore::where('board_id', $board->id)
                    ->orderByDesc('score')
                    ->with('player')
                    ->first();

                return (object) [
                    'id' => $board->id,
                    'width' => $board->width,
                    'height' => $board->height,
                    'mine_count' => $board->mine_count,
                    'status' => $board->status,
                    'mutations' => $board->mutations ?? [],
                    'created_at' => $board->created_at,
                    'player_count' => $playerCount,
                    'top_score' => $topScore?->score ?? 0,
                    'top_player' => $topScore?->player,
                    'preview_url' => $board->preview_slug ? route('board.preview', ['token' => $board->preview_slug]) : null,
                ];
            });

        return view('admin-previous-games', ['games' => $games]);
    }

    public function createPreviewLink(Request $request, int $game): RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            abort(403);
        }

        $board = GameBoard::findOrFail($game);
        $board->ensurePreviewSlug();

        return redirect()->route('admin.previous-games')->with('success', 'Preview link created.');
    }

    public function privateGames(Request $request): View|RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            return redirect()->route('admin');
        }

        $rooms = GameBoard::withoutCellData()
            ->whereNotNull('slug')
            ->orderByDesc('created_at')
            ->get()
            ->map(function (GameBoard $board) {
                $owner = $board->owner_id ? Player::find($board->owner_id) : null;
                $playerCount = BoardScore::where('board_id', $board->id)->count();
                $topScore = BoardScore::where('board_id', $board->id)->max('score') ?? 0;

                return (object) [
                    'id' => $board->id,
                    'slug' => $board->slug,
                    'width' => $board->width,
                    'height' => $board->height,
                    'mine_count' => $board->mine_count,
                    'status' => $board->status,
                    'created_at' => $board->created_at,
                    'owner' => $owner,
                    'player_count' => $playerCount,
                    'top_score' => $topScore,
                    'url' => route('room.show', ['room' => $board->slug]),
                ];
            });

        return view('admin-private-games', ['rooms' => $rooms]);
    }

    public function deleteRoom(Request $request, string $room): RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            abort(403);
        }

        $board = GameBoard::where('slug', $room)->firstOrFail();
        DB::transaction(function () use ($board) {
            BoardScore::where('board_id', $board->id)->delete();
            $board->delete();
        });

        return redirect()->route('admin.private-games')->with('success', "Room {$room} deleted.");
    }

    public function reverbStatus(): View|RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            return redirect()->route('admin');
        }

        $config = config('broadcasting.connections.reverb');
        $connection = [
            'host' => $config['options']['host'] ?: '127.0.0.1',
            'port' => $config['options']['port'],
            'scheme' => $config['options']['scheme'],
        ];

        $channels = [];
        $totalSubscriptions = 0;
        $error = null;

        try {
            $pusher = new Pusher($config['key'], $config['secret'], $config['app_id'], [
                'host' => $connection['host'],
                'port' => $connection['port'],
                'scheme' => $connection['scheme'],
                'useTLS' => $config['options']['useTLS'] ?? false,
                'timeout' => 3,
            ]);

            // Call the REST API directly (rather than Pusher::getChannels()) and
            // request an associative array: when there are zero occupied
            // channels, Reverb responds with "channels":[] rather than "channels":{},
            // which decodes to a PHP array and crashes getChannels()'s
            // get_object_vars() call on it.
            $result = $pusher->get('/channels', ['info' => 'subscription_count'], true);
            foreach ($result['channels'] ?? [] as $name => $info) {
                $count = $info['subscription_count'] ?? 0;
                $channels[] = ['name' => $name, 'subscriptions' => $count];
                $totalSubscriptions += $count;
            }
            usort($channels, fn ($a, $b) => $b['subscriptions'] <=> $a['subscriptions']);
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        return view('admin-reverb-status', [
            'connection' => $connection,
            'channels' => $channels,
            'totalSubscriptions' => $totalSubscriptions,
            'error' => $error,
        ]);
    }

    public function achievements(): View|RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            return redirect()->route('admin');
        }

        $achievements = Achievement::withCount('players')->orderBy('created_at', 'desc')->get();

        return view('admin-achievements', [
            'achievements' => $achievements,
            'conditionTypes' => Achievement::CONDITION_TYPES,
        ]);
    }

    public function storeAchievement(Request $request): RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            abort(403);
        }

        $data = $this->validateAchievement($request);

        Achievement::create([
            'key' => $data['key'],
            'name' => $data['name'],
            'description' => $data['description'],
            'icon' => $data['icon'] ?? null,
            'hidden' => (bool) ($data['hidden'] ?? false),
            'active' => true,
            'unlock_type' => $data['unlock_type'],
            'condition_type' => $data['unlock_type'] === 'condition' ? $data['condition_type'] : null,
            'condition_threshold' => $data['unlock_type'] === 'condition' ? $data['condition_threshold'] : null,
        ]);

        return redirect()->route('admin.achievements')->with('success', "Achievement \"{$data['name']}\" created.");
    }

    public function updateAchievement(Request $request, Achievement $achievement): RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            abort(403);
        }

        $data = $this->validateAchievement($request, $achievement->id);

        $achievement->update([
            'key' => $data['key'],
            'name' => $data['name'],
            'description' => $data['description'],
            'icon' => $data['icon'] ?? null,
            'hidden' => (bool) ($data['hidden'] ?? false),
            'active' => (bool) ($data['active'] ?? false),
            'unlock_type' => $data['unlock_type'],
            'condition_type' => $data['unlock_type'] === 'condition' ? $data['condition_type'] : null,
            'condition_threshold' => $data['unlock_type'] === 'condition' ? $data['condition_threshold'] : null,
        ]);

        return redirect()->route('admin.achievements')->with('success', "Achievement \"{$achievement->name}\" updated.");
    }

    /**
     * @return array{key: string, name: string, description: string, icon: ?string, hidden: bool, active?: bool, unlock_type: string, condition_type: ?string, condition_threshold: ?int}
     */
    private function validateAchievement(Request $request, ?int $ignoreId = null): array
    {
        $uniqueKeyRule = $ignoreId
            ? 'unique:achievements,key,'.$ignoreId
            : 'unique:achievements,key';

        return $request->validate([
            'key' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9_-]+$/', $uniqueKeyRule],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:500'],
            'icon' => ['nullable', 'string', 'max:255'],
            'hidden' => ['nullable', 'boolean'],
            'active' => ['nullable', 'boolean'],
            'unlock_type' => ['required', 'in:url_param,condition'],
            'condition_type' => ['required_if:unlock_type,condition', 'nullable', 'in:'.implode(',', array_keys(Achievement::CONDITION_TYPES))],
            'condition_threshold' => ['required_if:unlock_type,condition', 'nullable', 'integer', 'min:1'],
        ]);
    }

    public function deleteAchievement(Request $request, Achievement $achievement): RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            abort(403);
        }

        $name = $achievement->name;
        $achievement->players()->detach();
        $achievement->delete();

        return redirect()->route('admin.achievements')->with('success', "Achievement \"{$name}\" deleted.");
    }

    public function reports(): View|RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            return redirect()->route('admin');
        }

        $reports = Report::with(['reportedPlayer', 'reporterPlayer'])
            ->orderByRaw("(status = 'pending') desc")
            ->orderByDesc('created_at')
            ->get();

        return view('admin-reports', ['reports' => $reports]);
    }

    public function dismissReport(Request $request, Report $report): RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            abort(403);
        }

        $report->update(['status' => 'dismissed', 'reviewed_at' => now()]);

        return redirect()->route('admin.reports')->with('success', 'Report dismissed.');
    }

    /**
     * Ban the reported player and resolve every other pending report against them too.
     */
    public function banReportedPlayer(Request $request, Report $report): RedirectResponse
    {
        if (! session(self::SESSION_KEY)) {
            abort(403);
        }

        $player = $report->reportedPlayer;
        if (! $player) {
            return redirect()->route('admin.reports')->withErrors(['report' => 'Reported player no longer exists.']);
        }

        $player->is_banned = true;
        $player->save();

        $resolvedCount = Report::where('reported_player_id', $player->id)
            ->where('status', 'pending')
            ->update(['status' => 'banned', 'reviewed_at' => now()]);

        return redirect()->route('admin.reports')->with('success',
            "{$player->username} banned. {$resolvedCount} pending report(s) resolved.");
    }
}
