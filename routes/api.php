<?php

use App\Http\Controllers\Api\EdgeController;
use Illuminate\Support\Facades\Route;

// The edge agents' only endpoint. Authentication: the node token as Bearer token.
Route::post('/edge/v1/sync', [EdgeController::class, 'sync'])->middleware(['throttle:edge', 'edge'])->name('edge.sync');
