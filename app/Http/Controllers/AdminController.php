<?php

namespace App\Http\Controllers;

use App\Events\GameReset;
use App\Models\GameBoard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminController extends Controller
{
    private const SESSION_KEY = 'admin_authed';

    public function index(): View
    {
        return view('admin', ['authed' => session(self::SESSION_KEY, false)]);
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
            GameBoard::query()->delete();
            $board = GameBoard::createFresh($width, $height, $mineCount);
        });

        broadcast(new GameReset($board->width, $board->height, $board->mine_count));

        return redirect()->route('admin')->with('success',
            "New {$width}×{$height} game created with {$mineCount} mines.");
    }
}
