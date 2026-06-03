<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Base API routes
|--------------------------------------------------------------------------
|
| Keep shared/base routes here. Feature MODULES must NOT edit this file.
| Each module drops its own file in routes/modules/<name>.php; the loader
| below requires every one of them after the base routes. This avoids
| collisions on a shared routes file across parallel module agents.
|
*/

Route::get('/ping', fn () => response()->json(['ok' => true]));

/*
|--------------------------------------------------------------------------
| Module route auto-loading
|--------------------------------------------------------------------------
*/

foreach (glob(base_path('routes/modules/*.php')) as $moduleRoutes) {
    require $moduleRoutes;
}
