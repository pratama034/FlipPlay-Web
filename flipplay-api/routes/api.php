<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CreatorContentController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\UserCollectionController;
use Illuminate\Support\Facades\Route;

// 1. Public Routes
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

Route::get('/media', [MediaController::class, 'index']);
Route::get('/media/{media}', [MediaController::class, 'show']);

// 2. Protected Routes (Memerlukan JWT Token valid)
Route::middleware('auth:api')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
    });

    Route::get('/users/{user}/collection', [UserCollectionController::class, 'index']);
    Route::post('/users/{user}/collection', [UserCollectionController::class, 'store']);
    Route::delete('/users/{user}/collection/{media}', [UserCollectionController::class, 'destroy']);
});

// 3. Creator Studio Routes (Khusus role 'creator')
Route::prefix('creator')->middleware(['auth:api', 'role:creator'])->group(function () {
    Route::apiResource('contents', CreatorContentController::class)->parameters([
        'contents' => 'media',
    ]);
});
