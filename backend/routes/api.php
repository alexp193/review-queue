<?php

use App\Http\Controllers\ItemController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Review Queue API Routes
|--------------------------------------------------------------------------
|
| POST   /api/items           — Submit a new item to the queue
| GET    /api/items           — List items (filter, search, sort, paginate)
| GET    /api/items/{id}      — Get a single item
| POST   /api/items/{id}/review — Approve or reject a pending item
|
*/

Route::get('/items', [ItemController::class, 'index']);
Route::post('/items', [ItemController::class, 'store']);
Route::get('/items/{item}', [ItemController::class, 'show']);
Route::post('/items/{item}/review', [ItemController::class, 'review']);
