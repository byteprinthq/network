<?php

use Illuminate\Support\Facades\Route;
use Network\NetworkController;

// /api/client/servers/{server}/extensions/network. The panel lets every person of a server through: each action checks its own right.
Route::get('/', [NetworkController::class, 'page']);
Route::get('/live', [NetworkController::class, 'live']);
Route::get('/checks', [NetworkController::class, 'checks']);
Route::get('/servers', [NetworkController::class, 'servers']);
Route::post('/plan', [NetworkController::class, 'plan']);
Route::post('/apply', [NetworkController::class, 'apply']);
Route::post('/undo', [NetworkController::class, 'undo']);
Route::post('/restart', [NetworkController::class, 'restart']);
Route::post('/private', [NetworkController::class, 'hide']);
Route::get('/icon', [NetworkController::class, 'icon']);
Route::post('/icon', [NetworkController::class, 'putIcon']);
Route::delete('/icon', [NetworkController::class, 'dropIcon']);
