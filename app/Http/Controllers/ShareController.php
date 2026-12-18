<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\File;
use App\Models\FileShare;
use App\Models\Folder;
use App\Models\User;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ShareController extends Controller
{
    /**
     * 🔗 Share a file with a user by email (owner only)
     */
    public function shareFile(Request $request, $fileId)
    {
        return $this->share($request, 'file', $fileId);
    }

    /**
     * 🔗 Share a folder (and everything inside it) with a user by email (owner only)
     */
    public function shareFolder(Request $request, $folderId)
    {
        return $this->share($request, 'folder', $folderId);
    }

    /**
     * 👥 Who a file is shared with (owner only)
     */
    public function getFileShares($fileId)
    {
        return $this->listShares('file', $fileId);
    }

    /**
     * 👥 Who a folder is shared with (owner only)
     */
    public function getFolderShares($folderId)
    {
        return $this->listShares('folder', $folderId);
    }

    /**
     * ✏️ Change a share between viewer and editor (owner only)
     */
    public function updateShare(Request $request, $shareId)
    {
        try {
            $user = auth()->user();
            $validated = $request->validate([
                'permission' => 'required|in:viewer,editor',
            ]);

            $share = FileShare::find($shareId);
            if (!$share || (int) $share->owner_id !== (int) $user->id) {
                return $this->notFound('Share not found or you do not have permission.');
            }

            $share->update(['permission' => $validated['permission']]);
            if ($item = ($share->file ?: $share->folder)) {
                ActivityLog::record('update_share', $item, [
                    'email' => optional($share->sharedWith)->email,
                    'permission' => $share->permission,
                ]);
            }

            return response()->json([
                'isSuccess' => true,
                'message' => 'Share updated successfully.',
                'data' => $this->sharePayload($share->load('sharedWith')),
            ]);
        } catch (ValidationException $e) {
            return $this->invalid($e);
        } catch (Exception $e) {
            Log::error('Error updating share: ' . $e->getMessage());
            return $this->failed('Failed to update share.');
        }
    }

    /**
     * ❌ Remove a share. The owner can remove anyone; a shared user can remove themselves.
     */
    public function removeShare($shareId)
    {
        try {
            $user = auth()->user();
            $share = FileShare::find($shareId);

            if (!$share || !in_array((int) $user->id, [(int) $share->owner_id, (int) $share->shared_with_id], true)) {
                return $this->notFound('Share not found or you do not have permission.');
            }

            if ($item = ($share->file ?: $share->folder)) {
                $leaving = (int) $user->id === (int) $share->shared_with_id && (int) $user->id !== (int) $share->owner_id;
                ActivityLog::record($leaving ? 'leave_share' : 'remove_share', $item, [
                    'email' => optional($share->sharedWith)->email,
                ]);
            }

            $share->delete();

            return response()->json([
                'isSuccess' => true,
                'message' => 'Access removed successfully.',
            ]);
        } catch (Exception $e) {
            Log::error('Error removing share: ' . $e->getMessage());
            return $this->failed('Failed to remove access.');
        }
    }

    /**
     * 📥 Files and folders other users shared with me
     */
    public function getSharedWithMe()
    {
        try {
            $user = auth()->user();

            $shares = FileShare::where('shared_with_id', $user->id)
                ->with(['owner:id,full_name,email', 'file', 'folder'])
                ->orderByDesc('updated_at')
                ->get();

            $folders = [];
            $files = [];

            foreach ($shares as $share) {
                $base = [
                    'share_id' => $share->id,
                    'permission' => $share->permission,
                    'shared_at' => optional($share->updated_at)->toIso8601String(),
                    'owner' => $share->owner,
                ];

                if ($share->folder && !$share->folder->is_archived && $share->folder->permissionFor($user) !== null) {
                    $folders[] = $base + ['folder' => $share->folder];
                } elseif ($share->file && $share->file->permissionFor($user) !== null) {
                    $files[] = $base + ['file' => $share->file];
                }
            }

            return response()->json([
                'isSuccess' => true,
                'message' => 'Shared items loaded successfully.',
                'data' => [
                    'folders' => $folders,
                    'files' => $files,
                ],
            ]);
        } catch (Exception $e) {
            Log::error('Error loading shared items: ' . $e->getMessage());
            return $this->failed('Failed to load shared items.');
        }
    }

    /**
     * 📂 Open a folder you own or that is shared with you: its subfolders and files
     */
    public function getSharedFolder($folderId)
    {
        try {
            $user = auth()->user();
            $folder = Folder::find($folderId);
            $permission = $folder ? $folder->permissionFor($user) : null;

            if (!$folder || $permission === null) {
                return $this->notFound('Folder not found or you do not have permission.');
            }

            $children = Folder::where('parent_id', $folder->id)->active()->orderBy('folder_name')->get();
            $files = File::where('folder_id', $folder->id)->active()->orderBy('file_name')->get();

            return response()->json([
                'isSuccess' => true,
                'message' => 'Folder loaded successfully.',
                'data' => [
                    'permission' => $permission,
                    'owner' => User::select('id', 'full_name', 'email')->find($folder->user_id),
                    'folder' => $folder,
                    'folders' => $children,
                    'files' => $files,
                ],
            ]);
        } catch (Exception $e) {
            Log::error('Error loading shared folder: ' . $e->getMessage());
            return $this->failed('Failed to load folder.');
        }
    }

    // ---------------------------------------------------------------------

    private function share(Request $request, string $type, $id)
    {
        try {
            $user = auth()->user();
            $validated = $request->validate([
                'email' => 'required|email',
                'permission' => 'required|in:viewer,editor',
            ]);

            $item = $type === 'file' ? File::find($id) : Folder::find($id);
            if (!$item || (int) $item->user_id !== (int) $user->id) {
                return $this->notFound(ucfirst($type) . ' not found or you do not have permission.');
            }

            if ($item->is_archived) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'This ' . $type . ' is archived. Restore it before sharing.',
                ], 422);
            }

            $target = User::where('email', $validated['email'])->first();
            if (!$target || $target->is_archived) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'No active user found with that email.',
                ], 422);
            }

            if ((int) $target->id === (int) $user->id) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'You cannot share with yourself.',
                ], 422);
            }

            $share = FileShare::updateOrCreate(
                [$type . '_id' => $item->id, 'shared_with_id' => $target->id],
                ['owner_id' => $user->id, 'permission' => $validated['permission']]
            );

            ActivityLog::record($share->wasRecentlyCreated ? 'share' : 'update_share', $item, [
                'email' => $target->email,
                'permission' => $validated['permission'],
            ]);

            return response()->json([
                'isSuccess' => true,
                'message' => ucfirst($type) . ' shared with ' . $target->full_name . ' as ' . $validated['permission'] . '.',
                'data' => $this->sharePayload($share->load('sharedWith')),
            ]);
        } catch (ValidationException $e) {
            return $this->invalid($e);
        } catch (Exception $e) {
            Log::error('Error sharing ' . $type . ': ' . $e->getMessage());
            return $this->failed('Failed to share ' . $type . '.');
        }
    }

    private function listShares(string $type, $id)
    {
        try {
            $user = auth()->user();
            $item = $type === 'file' ? File::find($id) : Folder::find($id);

            if (!$item || (int) $item->user_id !== (int) $user->id) {
                return $this->notFound(ucfirst($type) . ' not found or you do not have permission.');
            }

            $shares = FileShare::where($type . '_id', $item->id)
                ->with('sharedWith')
                ->orderBy('created_at')
                ->get()
                ->map(function ($share) {
                    return $this->sharePayload($share);
                });

            return response()->json([
                'isSuccess' => true,
                'message' => 'Shares loaded successfully.',
                'data' => $shares,
            ]);
        } catch (Exception $e) {
            Log::error('Error loading shares: ' . $e->getMessage());
            return $this->failed('Failed to load shares.');
        }
    }

    private function sharePayload(FileShare $share): array
    {
        return [
            'share_id' => $share->id,
            'file_id' => $share->file_id,
            'folder_id' => $share->folder_id,
            'permission' => $share->permission,
            'user' => $share->sharedWith ? [
                'id' => $share->sharedWith->id,
                'full_name' => $share->sharedWith->full_name,
                'email' => $share->sharedWith->email,
            ] : null,
            'shared_at' => optional($share->updated_at)->toIso8601String(),
        ];
    }

    private function notFound(string $message)
    {
        return response()->json(['isSuccess' => false, 'message' => $message], 404);
    }

    private function failed(string $message)
    {
        return response()->json(['isSuccess' => false, 'message' => $message], 500);
    }

    private function invalid(ValidationException $e)
    {
        return response()->json([
            'isSuccess' => false,
            'message' => 'Please check your inputs.',
            'errors' => $e->errors(),
        ], 422);
    }
}
