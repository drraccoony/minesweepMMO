<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Flag limit per player
    |--------------------------------------------------------------------------
    |
    | Maximum number of flags a single player may have on the board at one time.
    | Set GAME_FLAG_LIMIT in your .env to override the default.
    |
    */
    'flag_limit' => (int) env('GAME_FLAG_LIMIT', 60),

];
