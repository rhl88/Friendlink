<?php

use App\Apps\Friendlink\Controllers\FriendLinkController;
use Illuminate\Support\Facades\Route;

Route::get('/links', [FriendLinkController::class, 'linkIndex']);
Route::get('/groups', [FriendLinkController::class, 'groupIndex']);

Route::prefix('api')->group(function () {
    Route::get('links', [FriendLinkController::class, 'linkList']);
    Route::get('links/{id}', [FriendLinkController::class, 'linkShow']);
    Route::post('links', [FriendLinkController::class, 'linkStore']);
    Route::put('links/{id}', [FriendLinkController::class, 'linkUpdate']);
    Route::delete('links/batch', [FriendLinkController::class, 'linkBatchDestroy']);
    Route::delete('links/{id}', [FriendLinkController::class, 'linkDestroy']);
    Route::put('links/{id}/review', [FriendLinkController::class, 'linkReview']);
    Route::post('links/{id}/click', [FriendLinkController::class, 'linkClick']);
    Route::post('links/apply', [FriendLinkController::class, 'linkApply']);

    Route::get('groups', [FriendLinkController::class, 'groupList']);
    Route::get('groups/all', [FriendLinkController::class, 'groupAll']);
    Route::get('groups/{id}', [FriendLinkController::class, 'groupShow']);
    Route::post('groups', [FriendLinkController::class, 'groupStore']);
    Route::put('groups/{id}', [FriendLinkController::class, 'groupUpdate']);
    Route::delete('groups/{id}', [FriendLinkController::class, 'groupDestroy']);
});
