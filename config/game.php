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

    /*
    |--------------------------------------------------------------------------
    | Zoom limits
    |--------------------------------------------------------------------------
    |
    | GAME_ZOOM_MIN  – absolute floor for the dynamic minimum zoom (default 0.5).
    |                  The actual minimum is also capped by the viewport-density
    |                  heuristic, so the effective minimum may be higher.
    | GAME_ZOOM_MAX  – maximum zoom level (default 6).
    |
    */
    'zoom_min' => (float) env('GAME_ZOOM_MIN', 0.5),
    'zoom_max' => (float) env('GAME_ZOOM_MAX', 6),

];
