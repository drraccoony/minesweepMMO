<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Player extends Model
{
    protected $fillable = [
        'username',
        'email',
        'password',
        'color',
        'score',
        'lifetime_score',
        'cells_cleared',
        'win_flag_bonus',
        'games_played',
        'games_won',
        'mines_hit',
        'best_score',
        'lifetime_cells_cleared',
        'last_active_at',
        'cursor_x',
        'cursor_y',
        'current_board_id',
    ];

    protected $hidden = ['password'];

    protected $casts = ['last_active_at' => 'datetime'];

    public function boardScores()
    {
        return $this->hasMany(BoardScore::class);
    }
}
