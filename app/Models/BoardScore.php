<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BoardScore extends Model
{
    protected $fillable = ['board_id', 'player_id', 'score', 'cells_cleared', 'win_flag_bonus', 'mines_hit'];

    public function player()
    {
        return $this->belongsTo(Player::class);
    }

    public function board()
    {
        return $this->belongsTo(GameBoard::class, 'board_id');
    }
}
