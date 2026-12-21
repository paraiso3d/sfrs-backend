<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\BaseController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\FileRepositoryController;
use App\Http\Controllers\PrincipalController;
use App\Http\Controllers\ShareController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\ProfileController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

//Auth
Route::controller(AuthController::class)->group(function () {
    Route::post('login', 'login');
});

Route::controller(AuthController::class)->middleware(['auth:sanctum'])->group(function () {
    Route::post('logout', 'logout');
});


//My profile (any logged-in user)
Route::controller(ProfileController::class)->middleware(['auth:sanctum'])->group(function () {
    Route::get('profile', 'getProfile');
    Route::post('update/profile', 'updateProfile');
    Route::post('profile/password', 'changePassword');
});

//User Management: reading needs a login; changes are for the Principal only
Route::controller(UserController::class)->middleware(['auth:sanctum'])->group(function () {
    Route::get('users', 'getUsers');
    Route::get('users/{id}', 'getUserById');
});
Route::controller(UserController::class)->middleware(['auth:sanctum', 'principal'])->group(function () {
    Route::get('archived-users', 'getArchivedUsers');
    Route::post('create/users', 'createUser');
    Route::post('updat/users/{id}', 'updateUser');
    Route::post('users/{id}/archive', 'archiveUser');
    Route::post('users/{id}/reset-password', 'resetPassword');
});
//TEST

//File Repository
Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('repository/{userId}', [FileRepositoryController::class, 'getRepository']);
    Route::get('my-repository', [FileRepositoryController::class, 'getMyRepository']);
    Route::get('storage/usage', [FileRepositoryController::class, 'getStorageUsage']);
    Route::post('/create/folders', [FileRepositoryController::class, 'createFolder']);
    Route::post('/file/upload', [FileRepositoryController::class, 'uploadFile']);
    Route::post('file/upload/{uploadId}/cancel', [FileRepositoryController::class, 'cancelUpload']);
    Route::post('update/folders/{folderId}', [FileRepositoryController::class, 'updateFolder']);
    Route::post('update/files/{fileId}', [FileRepositoryController::class, 'updateFile']);
    Route::post('files/{fileId}/move', [FileRepositoryController::class, 'moveFile']);
    Route::post('folders/{folderId}/move', [FileRepositoryController::class, 'moveFolder']);
    Route::delete('folders/{folderId}', [FileRepositoryController::class, 'deleteFolder']);
    Route::delete('files/{fileId}', [FileRepositoryController::class, 'deleteFile']);

    // Archive (restorable for 30 days, then purged by archive:purge)
    Route::get('archive', [FileRepositoryController::class, 'getArchive']);
    Route::post('files/{fileId}/archive', [FileRepositoryController::class, 'archiveFile']);
    Route::post('files/{fileId}/restore', [FileRepositoryController::class, 'restoreFile']);
    Route::post('folders/{folderId}/archive', [FileRepositoryController::class, 'archiveFolder']);
    Route::post('folders/{folderId}/restore', [FileRepositoryController::class, 'restoreFolder']);

    // Sharing (viewer / editor)
    Route::post('files/{fileId}/share', [ShareController::class, 'shareFile']);
    Route::post('folders/{folderId}/share', [ShareController::class, 'shareFolder']);
    Route::get('files/{fileId}/shares', [ShareController::class, 'getFileShares']);
    Route::get('folders/{folderId}/shares', [ShareController::class, 'getFolderShares']);
    Route::post('update/shares/{shareId}', [ShareController::class, 'updateShare']);
    Route::delete('shares/{shareId}', [ShareController::class, 'removeShare']);
    Route::get('shared-with-me', [ShareController::class, 'getSharedWithMe']);
    Route::get('shared/folders/{folderId}', [ShareController::class, 'getSharedFolder']);

    // Favorites
    Route::get('favorites', [FavoriteController::class, 'getFavorites']);
    Route::post('files/{fileId}/favorite', [FavoriteController::class, 'addFileFavorite']);
    Route::delete('files/{fileId}/favorite', [FavoriteController::class, 'removeFileFavorite']);
    Route::post('folders/{folderId}/favorite', [FavoriteController::class, 'addFolderFavorite']);
    Route::delete('folders/{folderId}/favorite', [FavoriteController::class, 'removeFolderFavorite']);

    // Activity logs
    Route::get('activity-logs', [ActivityLogController::class, 'getActivityLogs']);
    Route::get('files/{fileId}/activity', [ActivityLogController::class, 'getFileActivity']);
    Route::get('folders/{folderId}/activity', [ActivityLogController::class, 'getFolderActivity']);
});
// Need a Bearer token with access to the file, or a signed link (preview_url / download_url)
Route::get('download/{fileId}', [FileRepositoryController::class, 'downloadFile'])->name('files.download');
Route::get('preview/files/{fileId}', [FileRepositoryController::class, 'viewFile'])->name('files.preview');

//Principal only
Route::middleware(['auth:sanctum', 'principal'])->group(function () {
    Route::get('all-repositories', [PrincipalController::class, 'viewAllRepositories']);
    Route::get('pending-users', [PrincipalController::class, 'getPendingUsers']);
    Route::post('approve-user/{id}', [PrincipalController::class, 'approveUser']);
    Route::post('reject-user/{id}', [PrincipalController::class, 'rejectUser']);
    Route::get('history', [PrincipalController::class, 'getApprovalHistory']);
});
