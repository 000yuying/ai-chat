<?php

declare(strict_types=1);

use App\Http\Controllers\ChatController;
use App\Http\Controllers\DocumentController;
use Illuminate\Support\Facades\Route;

Route::prefix('projects/{project}')
    ->middleware(['project.context', 'throttle:60,1'])
    ->group(function (): void {
        Route::post('conversations', [ChatController::class, 'createConversation']);
        Route::post('conversations/{conversation}/messages', [ChatController::class, 'sendMessage'])
            ->middleware('throttle:10,1');
        Route::post('documents', [DocumentController::class, 'store']);
        Route::get('documents/{document}', [DocumentController::class, 'show']);
    });
