<?php

namespace App\Http\Controllers;

use App\Models\Favorite;
use App\Models\File;
use App\Models\Folder;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\Log;

class FavoriteController extends Controller
{
    /**
     * ⭐ Star a file (yours or one shared with you)
     */
    public function addFileFavorite($fileId)
    {
        return $this->add('file', $fileId);
    }

    /**
     * ☆ Unstar a file
     */
    public function removeFileFavorite($fileId)
    {
        return $this->remove('file', $fileId);
    }

    /**
     * ⭐ Star a folder (yours or one shared with you)
     */
    public function addFolderFavorite($folderId)
    {
        return $this->add('folder', $folderId);
    }

    /**
     * ☆ Unstar a folder
     */
    public function removeFolderFavorite($folderId)
    {
        return $this->remove('folder', $folderId);
    }

    /**
     * ⭐ My starred files and folders. Items that are archived or no longer
     * shared with me are left out, but keep their star for when they come back.
     */
    public function getFavorites()
    {
        try {
            $user = auth()->user();

            $favorites = Favorite::where('user_id', $user->id)
                ->with(['file', 'folder'])
                ->orderByDesc('created_at')
                ->get();

            $owners = User::whereIn('id', $favorites->map(function ($f) {
                return optional($f->file)->user_id ?? optional($f->folder)->user_id;
            })->filter()->unique()->values())->get(['id', 'full_name', 'email'])->keyBy('id');

            $folders = [];
            $files = [];

            foreach ($favorites as $favorite) {
                $item = $favorite->folder ?: $favorite->file;
                if (!$item || $item->is_archived) {
                    continue;
                }

                $permission = $item->permissionFor($user);
                if ($permission === null) {
                    continue;
                }

                $entry = [
                    'favorite_id' => $favorite->id,
                    'favorited_at' => optional($favorite->created_at)->toIso8601String(),
                    'permission' => $permission,
                    'owner' => $owners->get($item->user_id),
                ];

                if ($favorite->folder) {
                    $folders[] = $entry + ['folder' => $item];
                } else {
                    $files[] = $entry + ['file' => $item];
                }
            }

            return response()->json([
                'isSuccess' => true,
                'message' => 'Favorites loaded successfully.',
                'data' => [
                    'folders' => $folders,
                    'files' => $files,
                ],
            ]);
        } catch (Exception $e) {
            Log::error('Error loading favorites: ' . $e->getMessage());
            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to load favorites.',
            ], 500);
        }
    }

    // ---------------------------------------------------------------------

    private function add(string $type, $id)
    {
        try {
            $user = auth()->user();
            $item = $type === 'file' ? File::find($id) : Folder::find($id);

            if (!$item || $item->permissionFor($user) === null) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => ucfirst($type) . ' not found or you do not have permission.',
                ], 404);
            }

            // Starring twice is fine: it stays starred
            Favorite::firstOrCreate([
                'user_id' => $user->id,
                $type . '_id' => $item->id,
            ]);

            return response()->json([
                'isSuccess' => true,
                'message' => ucfirst($type) . ' added to favorites.',
                'data' => [
                    $type . '_id' => (int) $item->id,
                    'is_favorite' => true,
                ],
            ]);
        } catch (Exception $e) {
            Log::error('Error adding favorite: ' . $e->getMessage());
            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to add to favorites.',
            ], 500);
        }
    }

    private function remove(string $type, $id)
    {
        try {
            $user = auth()->user();

            // Unstarring something that isn't starred is fine too
            Favorite::where('user_id', $user->id)
                ->where($type . '_id', $id)
                ->get()
                ->each(function ($favorite) {
                    $favorite->delete();
                });

            return response()->json([
                'isSuccess' => true,
                'message' => ucfirst($type) . ' removed from favorites.',
                'data' => [
                    $type . '_id' => (int) $id,
                    'is_favorite' => false,
                ],
            ]);
        } catch (Exception $e) {
            Log::error('Error removing favorite: ' . $e->getMessage());
            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to remove from favorites.',
            ], 500);
        }
    }
}
