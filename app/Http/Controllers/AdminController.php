<?php

namespace App\Http\Controllers;

use App\Events\GameReset;
use App\Models\GameBoard;
use App\Models\Player;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AdminController extends Controller
{
    private const SESSION_KEY = 'admin_authed';

    public function index(): View
    {
        $authed  = session(self::SESSION_KEY, false);
        $players = collect();
        $flagCounts = [];
        if ($authed) {
            $players = Player::orderBy('created_at', 'desc')->get();
            $board   = GameBoard::current();
            foreach ($board->flagged ?? [] as $entry) {
                if (is_array($entry) && isset($entry[1])) {
                    $flagCounts[$entry[1]] = ($flagCounts[$entry[1]] ?? 0) + 1;
                }
            }
        }
        return view('admin', [
            'authed'          => $authed,
            'players'         => $players,
            'flagCounts'      => $flagCounts,
            'chordingEnabled' => (bool) Cache::get('minesweeper:chording_enabled', config('game.chording_enabled', true)),
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $input    = $request->input('password', '');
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

    public function newGame(Request $request): RedirectResponse
    {
        if (!session(self::SESSION_KEY)) {
            abort(403);
        }

        $data = $request->validate([
            'width'      => ['required', 'integer', 'min:10', 'max:500'],
            'height'     => ['required', 'integer', 'min:10', 'max:500'],
            'mine_pct'   => ['required', 'numeric', 'min:1', 'max:90'],
        ]);

        $width     = (int) $data['width'];
        $height    = (int) $data['height'];
        $mineCount = (int) round($width * $height * $data['mine_pct'] / 100);
        $mineCount = max(1, $mineCount);

        /** @var GameBoard $board */
        $board = null;
        DB::transaction(function () use (&$board, $width, $height, $mineCount) {
            GameBoard::where('is_current', true)->update(['is_current' => false]);
            $board = GameBoard::createFresh($width, $height, $mineCount);
            DB::table('players')->update(['lifetime_score' => DB::raw('lifetime_score + score'), 'score' => 0, 'cells_cleared' => 0, 'win_flag_bonus' => null]);
        });

        broadcast(new GameReset($board->width, $board->height, $board->mine_count));

        return redirect()->route('admin')->with('success',
            "New {$width}×{$height} game created with {$mineCount} mines.");
    }

    public function toggleChording(Request $request): RedirectResponse
    {
        if (!session(self::SESSION_KEY)) {
            abort(403);
        }

        $current = Cache::get('minesweeper:chording_enabled', config('game.chording_enabled', true));
        Cache::forever('minesweeper:chording_enabled', !$current);

        $label = $current ? 'disabled' : 'enabled';
        return redirect()->route('admin')->with('success', "Chording {$label}.");
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        if (!session(self::SESSION_KEY)) {
            abort(403);
        }

        $request->validate(['player_id' => ['required', 'integer']]);

        $player = Player::findOrFail($request->input('player_id'));
        $plain  = str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
        $player->password = Hash::make($plain);
        $player->save();

        return redirect()->route('admin')->with('reset_info', [
            'username' => $player->username,
            'password' => $plain,
        ]);
    }
}
