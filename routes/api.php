<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\TicketController;
use App\Http\Controllers\Api\WorkspaceController;
use App\Http\Controllers\Api\KnowledgeItemController;


Route::get('/user', function (Request $request) {
    return $request->user();


    Route::get('/workspaces/{workspace}/tickets', [TicketController::class, 'index']);
    Route::patch('/workspaces/{workspace}/tickets/{ticket}/resolve', [TicketController::class, 'resolve']);

    Route::apiResource('workspaces.knowledge-items', KnowledgeItemController::class);
    
})->middleware('auth:sanctum');


Route::prefix('v1')->group(function () {
    // Public auth
    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login']);

    // External ticket ingestion via X-Workspace-Key
    Route::post('/tickets', [TicketController::class, 'ingest']);

    // Authenticated user routes
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        Route::get('/workspaces', [WorkspaceController::class, 'index']);
        Route::post('/workspaces', [WorkspaceController::class, 'store']);
        Route::get('/workspaces/{workspace}/tickets', [TicketController::class, 'index']);
    });
});
