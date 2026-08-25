<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RoomBan extends Model
{
    protected $fillable = ['board_id', 'player_id'];

    public function board()
    {
        return $this->belongsTo(GameBoard::class, 'board_id');
    }

    public function player()
    {
        return $this->belongsTo(Player::class);
    }
}
