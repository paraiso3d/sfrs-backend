<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\File;
use App\Models\FileShare;
use App\Models\Folder;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Exception;
use Illuminate\Support\Facades\DB;


class FileRepositoryController extends Controller
{

    public function getMyRepository(Request $request)
    {
        try {
            $user = auth()->user();

            if (!$user) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'Unauthorized access.',
                ], 401);
            }

            // Archived items are listed by GET /archive, not here
            $activeFiles = function ($query) {
                $query->where('is_archived', false);
            };

            // Fetch all folders that belong to the user (root level)
            $folders = Folder::where('user_id', $user->id)
                ->whereNull('parent_id')
                ->where('is_archived', false)
                ->with([
                    'children' => function ($query) use ($activeFiles) {
                        $query->where('is_archived', false)->with([
                            'files' => $activeFiles,
                            'children' => function ($subQuery) use ($activeFiles) {
                                $subQuery->where('is_archived', false)
                                    ->with(['files' => $activeFiles]); // recursion level 2
                            },
                        ]);
                    },
                    'files' => $activeFiles,
                ])
                ->get();

            // ✅ Fetch root files (those not inside any folder)
            $rootFiles = File::where('user_id', $user->id)
                ->whereNull('folder_id')
                ->where('is_archived', false)
                ->get();

            $userFolderPrefix = 'user_' . str_replace(' ', '_', $user->first_name . '_' . $user->last_name) . '/';

            // Attach URLs for folders and files
            $folders->each(function ($folder) use ($userFolderPrefix) {
                $cleanFolderPath = str_replace($userFolderPrefix, '', $folder->path ?? '');
                $folder->folder_url = asset('storage/' . $cleanFolderPath);

                // Folder files
                $folder->files->each(function ($file) use ($userFolderPrefix) {
                    $cleanPath = str_replace($userFolderPrefix, '', $file->file_path);
                    $file->file_url = asset('storage/' . $cleanPath);
                });

                // Child folders
                $folder->children->each(function ($child) use ($userFolderPrefix) {
                    $cleanChildPath = str_replace($userFolderPrefix, '', $child->path ?? '');
                    $child->folder_url = asset('storage/' . $cleanChildPath);

                    $child->files->each(function ($file) use ($userFolderPrefix) {
                        $cleanPath = str_replace($userFolderPrefix, '', $file->file_path);
                        $file->file_url = asset('storage/' . $cleanPath);
                    });
                });
            });

            // ✅ Add URLs for root files
            $rootFiles->each(function ($file) use ($userFolderPrefix) {
                $cleanPath = str_replace($userFolderPrefix, '', $file->file_path);
                $file->file_url = asset('storage/' . $cleanPath);
            });

            // ✅ Combine them cleanly (no "root" folder)
            return response()->json([
                'isSuccess' => true,
                'message' => 'Repository loaded successfully.',
                'data' => [
                    'folders' => $folders,
                    'files' => $rootFiles,
                    'storage' => $user->storageUsage(),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching user repository: ' . $e->getMessage());

            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to load repository.',
            ], 500);
        }
    }






    /**
     * Storage used by the logged-in user against their limit
     */
    public function getStorageUsage()
    {
        try {
            $user = auth()->user();

            return response()->json([
                'isSuccess' => true,
                'message' => 'Storage usage loaded successfully.',
                'data' => $user->storageUsage(),
            ]);
        } catch (Exception $e) {
            Log::error('Error fetching storage usage: ' . $e->getMessage());
            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to load storage usage.',
            ], 500);
        }
    }

    /**
     * 🗄 List the logged-in user's archived files and folders
     */
    public function getArchive()
    {
        try {
            $user = auth()->user();

            // Show only top-level archived items: a file or folder inside an archived
            // folder comes back when that folder is restored.
            $folders = Folder::where('user_id', $user->id)
                ->archived()
                ->where(function ($q) {
                    $q->whereNull('parent_id')
                        ->orWhereHas('parent', function ($p) {
                            $p->where('is_archived', false);
                        })
                        ->orWhereDoesntHave('parent');
                })
                ->orderByDesc('archived_at')
                ->get();

            $files = File::where('user_id', $user->id)
                ->archived()
                ->where(function ($q) {
                    $q->whereNull('folder_id')
                        ->orWhereHas('folder', function ($f) {
                            $f->where('is_archived', false);
                        })
                        ->orWhereDoesntHave('folder');
                })
                ->orderByDesc('archived_at')
                ->get();

            $folders->each(function ($folder) {
                $this->addArchiveInfo($folder);
            });
            $files->each(function ($file) {
                $this->addArchiveInfo($file);
                $file->file_url = asset('storage/' . $file->file_path);
            });

            return response()->json([
                'isSuccess' => true,
                'message' => 'Archive loaded successfully.',
                'data' => [
                    'retention_days' => File::retentionDays(),
                    'folders' => $folders,
                    'files' => $files,
                ],
            ]);
        } catch (Exception $e) {
            Log::error('Error fetching archive: ' . $e->getMessage());
            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to load archive.',
            ], 500);
        }
    }

    /**
     * 🗄 Archive a file (restorable for 30 days)
     */
    public function archiveFile($fileId)
    {
        try {
            $user = auth()->user();

            $file = File::where('id', $fileId)->where('user_id', $user->id)->first();

            if (!$file) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'File not found or you do not have permission.',
                ], 404);
            }

            if ($file->is_archived) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'File is already archived.',
                ], 422);
            }

            $file->update(['is_archived' => true, 'archived_at' => now()]);
            ActivityLog::record('archive_file', $file);

            return response()->json([
                'isSuccess' => true,
                'message' => 'File archived. You can restore it within ' . File::retentionDays() . ' days.',
                'data' => $this->addArchiveInfo($file),
            ]);
        } catch (Exception $e) {
            Log::error('Error archiving file: ' . $e->getMessage());
            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to archive file.',
            ], 500);
        }
    }

    /**
     * ♻️ Restore an archived file
     */
    public function restoreFile($fileId)
    {
        try {
            $user = auth()->user();

            $file = File::where('id', $fileId)->where('user_id', $user->id)->first();

            if (!$file) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'File not found or you do not have permission.',
                ], 404);
            }

            if (!$file->is_archived) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'File is not archived.',
                ], 422);
            }

            if (File::restoreWindowPassed($file->archived_at)) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'The ' . File::retentionDays() . '-day restore period for this file has ended.',
                ], 410);
            }

            $values = ['is_archived' => false, 'archived_at' => null];

            // If its folder is still archived (or gone), restore the file to the top level.
            if ($file->folder_id) {
                $folder = Folder::find($file->folder_id);
                if (!$folder || $folder->is_archived) {
                    $values['folder_id'] = null;
                }
            }

            $file->update($values);
            ActivityLog::record('restore_file', $file);
            $file->file_url = asset('storage/' . $file->file_path);

            return response()->json([
                'isSuccess' => true,
                'message' => 'File restored successfully.',
                'data' => $file,
            ]);
        } catch (Exception $e) {
            Log::error('Error restoring file: ' . $e->getMessage());
            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to restore file.',
            ], 500);
        }
    }

    /**
     * 🗄 Archive a folder with everything inside it (restorable for 30 days)
     */
    public function archiveFolder($folderId)
    {
        try {
            $user = auth()->user();

            $folder = Folder::where('id', $folderId)->where('user_id', $user->id)->first();

            if (!$folder) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'Folder not found or you do not have permission.',
                ], 404);
            }

            if ($folder->is_archived) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'Folder is already archived.',
                ], 422);
            }

            DB::transaction(function () use ($folder) {
                $folder->archiveTree();
            });
            ActivityLog::record('archive_folder', $folder);

            return response()->json([
                'isSuccess' => true,
                'message' => 'Folder archived. You can restore it within ' . File::retentionDays() . ' days.',
                'data' => $this->addArchiveInfo($folder),
            ]);
        } catch (Exception $e) {
            Log::error('Error archiving folder: ' . $e->getMessage());
            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to archive folder.',
            ], 500);
        }
    }

    /**
     * ♻️ Restore an archived folder with everything archived along with it
     */
    public function restoreFolder($folderId)
    {
        try {
            $user = auth()->user();

            $folder = Folder::where('id', $folderId)->where('user_id', $user->id)->first();

            if (!$folder) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'Folder not found or you do not have permission.',
                ], 404);
            }

            if (!$folder->is_archived) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'Folder is not archived.',
                ], 422);
            }

            if (File::restoreWindowPassed($folder->archived_at)) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'The ' . File::retentionDays() . '-day restore period for this folder has ended.',
                ], 410);
            }

            DB::transaction(function () use ($folder) {
                $folder->restoreTree();
            });
            ActivityLog::record('restore_folder', $folder);

            return response()->json([
                'isSuccess' => true,
                'message' => 'Folder restored successfully.',
                'data' => $folder,
            ]);
        } catch (Exception $e) {
            Log::error('Error restoring folder: ' . $e->getMessage());
            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to restore folder.',
            ], 500);
        }
    }

    /**
     * Add restore deadline fields to an archived file or folder.
     */
    private function addArchiveInfo($item)
    {
        $deadline = File::restoreDeadline($item->archived_at);

        $item->restore_until = $deadline ? $deadline->toIso8601String() : null;
        $item->days_left = $deadline ? max(0, (int) ceil(now()->diffInSeconds($deadline, false) / 86400)) : null;

        return $item;
    }

    /**
     *  Create a new folder
     */
    public function createFolder(Request $request)
    {
        try {
            $user = auth()->user();

            $validated = $request->validate([
                'folder_name' => 'required|string|max:255',
                'parent_id' => 'nullable|exists:folders,id',
            ]);

            if (!empty($validated['parent_id'])) {
                $parent = Folder::find($validated['parent_id']);
                if (!$parent || (int) $parent->user_id !== (int) $user->id) {
                    return response()->json([
                        'isSuccess' => false,
                        'message' => 'You can only create folders inside your own folders.',
                    ], 403);
                }
            }

            // Create folder in database
            $folder = Folder::create([
                'user_id' => $user->id,
                'folder_name' => $validated['folder_name'],
                'parent_id' => $validated['parent_id'] ?? null,
                'is_archived' => false,
            ]);

            // Make user name and folder name URL-safe
            $safeUserName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $user->full_name);
            $safeFolderName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $validated['folder_name']);
            $path = 'user_' . $safeUserName . '/' . $safeFolderName;



            Storage::disk('public')->makeDirectory($path);

            $folder->update(['path' => $path]);
            ActivityLog::record('create_folder', $folder);

            return response()->json([
                'isSuccess' => true,
                'message' => 'Folder created successfully.',
                'data' => $folder,
            ]);
        } catch (\Exception $e) {
            Log::error('Error creating folder: ' . $e->getMessage());
            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to create folder.',
            ], 500);
        }
    }



    /**
     * ⬆ Upload a file
     */
    public function uploadFile(Request $request)
    {
        try {
            $user = auth()->user();

            $validated = $request->validate([
                'folder_id' => 'nullable|exists:folders,id',
                'file' => 'required|file|max:10240', // 10MB limit
                // Optional id the frontend makes per upload, so it can cancel it
                'upload_id' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_\-]+$/'],
            ]);

            $file = $request->file('file');
            $uploadId = $validated['upload_id'] ?? null;

            // Cancelled before the file finished arriving: save nothing
            if ($uploadId && $this->uploadWasCancelled($user->id, $uploadId)) {
                return $this->uploadCancelledResponse($uploadId);
            }

            // The file belongs to whoever owns the folder: the uploader, or the folder's
            // owner when an editor uploads into a folder shared with them.
            $owner = $user;
            $folder = null;

            if (!empty($validated['folder_id'])) {
                $folder = Folder::find($validated['folder_id']);

                if ($folder && $folder->is_archived) {
                    return response()->json([
                        'isSuccess' => false,
                        'message' => 'This folder is archived. Restore it before uploading files to it.',
                    ], 422);
                }

                if (!$folder || !FileShare::allows($folder->permissionFor($user), FileShare::EDITOR)) {
                    return response()->json([
                        'isSuccess' => false,
                        'message' => 'You do not have permission to upload to this folder.',
                    ], 403);
                }

                if ((int) $folder->user_id !== (int) $user->id) {
                    $owner = User::find($folder->user_id);
                }
            }

            // Always sanitize user name
            $safeUserName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $owner->full_name);
            $folderPath = 'user_' . $safeUserName; // default to the owner's root folder

            if ($folder) {
                // Make sure we include the subfolder name
                $safeFolderName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $folder->folder_name);
                $folderPath = ($folder->path ?? $folderPath) . '/' . $safeFolderName;
            }

            $fileSize = (int) $file->getSize();

            // Check the quota and save inside one transaction. Locking the user row
            // stops two uploads at the same time from both passing the check.
            // The file counts against the owner's storage.
            $newFile = DB::transaction(function () use ($user, $owner, $file, $fileSize, $folderPath, $validated) {
                User::whereKey($owner->id)->lockForUpdate()->first();

                if ($owner->storageUsedBytes() + $fileSize > $owner->storageLimitBytes()) {
                    return null;
                }

                // Ensure the folder exists in storage
                Storage::disk('public')->makeDirectory($folderPath);

                // Store the file inside the correct folder
                $filePath = $file->store($folderPath, 'public');

                // Save file info in DB
                return File::create([
                    'user_id' => $owner->id,
                    'uploaded_by' => $user->id,
                    'folder_id' => $validated['folder_id'] ?? null,
                    'file_name' => $file->getClientOriginalName(),
                    'file_path' => $filePath,
                    'file_type' => $file->getClientMimeType(),
                    'file_size' => $fileSize,
                    'is_archived' => false,
                ]);
            });

            if (!$newFile) {
                $storage = $owner->storageUsage();
                $whose = (int) $owner->id === (int) $user->id ? 'You have ' : 'The folder owner has ';
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'Storage limit reached. ' . $whose . $storage['remaining_readable']
                        . ' left of the ' . $storage['limit_readable'] . ' limit, and this file is '
                        . User::formatBytes($fileSize) . '.',
                    'storage' => $storage,
                ], 422);
            }

            if ($uploadId) {
                // Remember which file this upload made, so a late cancel can remove it
                Cache::put($this->uploadFileKey($user->id, $uploadId), $newFile->id, now()->addMinutes(self::UPLOAD_CANCEL_MINUTES));

                // Cancelled while the file was being saved: remove it again
                if ($this->uploadWasCancelled($user->id, $uploadId)) {
                    $newFile->deletePermanently();
                    Cache::forget($this->uploadFileKey($user->id, $uploadId));
                    return $this->uploadCancelledResponse($uploadId);
                }
            }

            ActivityLog::record('upload', $newFile, $folder ? ['to' => $folder->folder_name] : []);

            // Add public asset URL for frontend
            $newFile->file_url = asset('storage/' . $newFile->file_path);

            return response()->json([
                'isSuccess' => true,
                'message' => 'File uploaded successfully.',
                'upload_id' => $uploadId,
                'data' => $newFile,
                'storage' => $user->storageUsage(),
            ]);
        } catch (Exception $e) {
            Log::error('Error uploading file: ' . $e->getMessage());
            return response()->json([
                'isSuccess' => false,
                'message' => 'File upload failed.',
            ], 500);
        }
    }

        /**
         * ✋ Cancel an upload by the upload_id the frontend sent with it.
         * Stops it from being saved, or permanently deletes it if it was already saved.
         */
        public function cancelUpload($uploadId)
        {
            try {
                $user = auth()->user();

                if (!preg_match('/^[A-Za-z0-9_\-]{1,100}$/', $uploadId)) {
                    return response()->json([
                        'isSuccess' => false,
                        'message' => 'Invalid upload id.',
                    ], 422);
                }

                // Flag first, so an upload still being saved sees it and removes itself
                Cache::put($this->uploadCancelKey($user->id, $uploadId), true, now()->addMinutes(self::UPLOAD_CANCEL_MINUTES));

                $deletedFileId = null;
                $fileId = Cache::get($this->uploadFileKey($user->id, $uploadId));

                if ($fileId) {
                    $file = File::where('id', $fileId)
                        ->where(function ($q) use ($user) {
                            $q->where('user_id', $user->id)->orWhere('uploaded_by', $user->id);
                        })
                        ->first();
                    if ($file) {
                        ActivityLog::record('cancel_upload', $file);
                        $file->deletePermanently();
                        $deletedFileId = (int) $fileId;
                    }
                    Cache::forget($this->uploadFileKey($user->id, $uploadId));
                }

                return response()->json([
                    'isSuccess' => true,
                    'message' => $deletedFileId
                        ? 'Upload cancelled. The file that was already saved has been deleted.'
                        : 'Upload cancelled.',
                    'data' => [
                        'upload_id' => $uploadId,
                        'deleted_file_id' => $deletedFileId,
                    ],
                    'storage' => $user->storageUsage(),
                ]);
            } catch (Exception $e) {
                Log::error('Error cancelling upload: ' . $e->getMessage());
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'Failed to cancel upload.',
                ], 500);
            }
        }

        /** Minutes an upload can still be cancelled after it was sent. */
        private const UPLOAD_CANCEL_MINUTES = 10;

        private function uploadCancelKey($userId, $uploadId)
        {
            return "upload_cancel:{$userId}:{$uploadId}";
        }

        private function uploadFileKey($userId, $uploadId)
        {
            return "upload_file:{$userId}:{$uploadId}";
        }

        private function uploadWasCancelled($userId, $uploadId)
        {
            return (bool) Cache::get($this->uploadCancelKey($userId, $uploadId));
        }

        private function uploadCancelledResponse($uploadId)
        {
            return response()->json([
                'isSuccess' => false,
                'cancelled' => true,
                'message' => 'Upload was cancelled.',
                'upload_id' => $uploadId,
            ], 409);
        }

    /**
     * 📦 Move a file into another of your folders (folder_id empty = top level). Owner only.
     */
    public function moveFile(Request $request, $fileId)
    {
        try {
            $user = auth()->user();
            $validated = $request->validate([
                'folder_id' => 'nullable|integer',
            ]);
            $targetId = $validated['folder_id'] ?? null;

            $file = File::find($fileId);
            if (!$file || (int) $file->user_id !== (int) $user->id) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'File not found or you do not have permission.',
                ], 404);
            }

            if ($file->is_archived) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'This file is archived. Restore it before moving it.',
                ], 422);
            }

            if ($targetId) {
                $target = Folder::find($targetId);
                if (!$target || (int) $target->user_id !== (int) $user->id) {
                    return response()->json([
                        'isSuccess' => false,
                        'message' => 'Destination folder not found or you do not have permission.',
                    ], 404);
                }
                if ($target->is_archived) {
                    return response()->json([
                        'isSuccess' => false,
                        'message' => 'The destination folder is archived. Restore it first.',
                    ], 422);
                }
            }

            // Only the folder changes; the stored file stays where it is on disk
            $fromFolderId = $file->folder_id;
            $file->update(['folder_id' => $targetId]);
            ActivityLog::record('move_file', $file, [
                'from' => $this->folderLabel($fromFolderId),
                'to' => $this->folderLabel($targetId),
            ]);

            return response()->json([
                'isSuccess' => true,
                'message' => 'File moved successfully.',
                'data' => $file,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'isSuccess' => false,
                'message' => 'Please check your inputs.',
                'errors' => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            Log::error('Error moving file: ' . $e->getMessage());
            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to move file.',
            ], 500);
        }
    }

    /**
     * 📦 Move a folder (with everything in it) into another of your folders
     * (parent_id empty = top level). Owner only.
     */
    public function moveFolder(Request $request, $folderId)
    {
        try {
            $user = auth()->user();
            $validated = $request->validate([
                'parent_id' => 'nullable|integer',
            ]);
            $parentId = $validated['parent_id'] ?? null;

            $folder = Folder::find($folderId);
            if (!$folder || (int) $folder->user_id !== (int) $user->id) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'Folder not found or you do not have permission.',
                ], 404);
            }

            if ($folder->is_archived) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'This folder is archived. Restore it before moving it.',
                ], 422);
            }

            if ($error = $this->folderMoveError($folder, $parentId, $user)) {
                return $error;
            }

            $fromParentId = $folder->parent_id;
            $folder->update(['parent_id' => $parentId]);
            ActivityLog::record('move_folder', $folder, [
                'from' => $this->folderLabel($fromParentId),
                'to' => $this->folderLabel($parentId),
            ]);

            return response()->json([
                'isSuccess' => true,
                'message' => 'Folder moved successfully.',
                'data' => $folder,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'isSuccess' => false,
                'message' => 'Please check your inputs.',
                'errors' => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            Log::error('Error moving folder: ' . $e->getMessage());
            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to move folder.',
            ], 500);
        }
    }

    /**
     * Why $folder cannot move under $parentId (an error response), or null if it can.
     */
    private function folderMoveError(Folder $folder, $parentId, $user)
    {
        if (!$parentId) {
            return null; // top level is always fine
        }

        $ownTree = array_map('intval', $folder->treeIds());
        if (in_array((int) $parentId, $ownTree, true)) {
            return response()->json([
                'isSuccess' => false,
                'message' => 'You cannot move a folder into itself or one of its subfolders.',
            ], 422);
        }

        $parent = Folder::find($parentId);
        if (!$parent || (int) $parent->user_id !== (int) $user->id) {
            return response()->json([
                'isSuccess' => false,
                'message' => 'Destination folder not found or you do not have permission.',
            ], 404);
        }

        if ($parent->is_archived) {
            return response()->json([
                'isSuccess' => false,
                'message' => 'The destination folder is archived. Restore it first.',
            ], 422);
        }

        return null;
    }

    /**
     * 🗑 Delete a file
     */
    public function deleteFile($fileId)
    {
        try {
            $user = auth()->user();

            $file = File::where('id', $fileId)
                ->where('user_id', $user->id)
                ->first();

            if (!$file) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'File not found or you do not have permission.',
                ], 404);
            }

            $filePath = public_path($file->file_path);

            // Delete the file from public folder
            if (file_exists($filePath)) {
                unlink($filePath);
            }

            ActivityLog::record('delete_file', $file);

            // Delete the file record from DB
            $file->delete();

            return response()->json([
                'isSuccess' => true,
                'message' => 'File deleted successfully.',
            ]);
        } catch (Exception $e) {
            Log::error('Error deleting file: ' . $e->getMessage());
            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to delete file.',
            ], 500);
        }
    }
    /**
     * 🗑 Delete a folder (and all its children + files)
     */
    public function deleteFolder($folderId)
    {
        try {
            $user = auth()->user();

            $folder = Folder::where('id', $folderId)
                ->where('user_id', $user->id)
                ->first();

            if (!$folder) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'Folder not found or you do not have permission.',
                ], 404);
            }

            // Recursive function to delete folder contents
            $deleteFolderRecursively = function ($folder) use (&$deleteFolderRecursively) {
                // Delete child folders
                foreach ($folder->children as $child) {
                    $deleteFolderRecursively($child);
                }

                // Delete files in this folder
                foreach ($folder->files as $file) {
                    $filePath = public_path($file->file_path);
                    if (file_exists($filePath)) {
                        unlink($filePath);
                    }
                    $file->delete();
                }

                // Delete folder from public folder
                if ($folder->path && file_exists(public_path($folder->path))) {
                    rmdir($folder->path);
                }

                // Delete folder from DB
                $folder->delete();
            };

            ActivityLog::record('delete_folder', $folder);

            // Load children and files before deleting
            $folder->load(['children', 'files']);
            $deleteFolderRecursively($folder);

            return response()->json([
                'isSuccess' => true,
                'message' => 'Folder deleted successfully.',
            ]);
        } catch (Exception $e) {
            Log::error('Error deleting folder: ' . $e->getMessage());
            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to delete folder.',
            ], 500);
        }
    }

    /**
     * ✏️ Update file name
     */
    public function updateFile(Request $request, $fileId)
    {
        try {
            $user = auth()->user();

            $file = File::find($fileId);
            $permission = $file ? $file->permissionFor($user) : null;

            if (!$file || $permission === null) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'File not found or you do not have permission.',
                ], 404);
            }

            if (!FileShare::allows($permission, FileShare::EDITOR)) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'You can only view this file. Ask the owner for editor access to rename it.',
                ], 403);
            }

            $validated = $request->validate([
                'file_name' => 'required|string|max:255',
            ]);

            $disk = Storage::disk('public');
            $directory = dirname($file->file_path);
            $extension = pathinfo($file->file_path, PATHINFO_EXTENSION);

            // Generate safe new file name
            $safeFileName = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $validated['file_name']);
            if ($extension) {
                $safeFileName .= '.' . $extension;
            }

            // Path relative to storage/app/public
            $relativePath = ($directory === '.' ? '' : $directory . '/') . $safeFileName;

            // Rename the stored file (never over another file)
            if ($relativePath !== $file->file_path && $disk->exists($file->file_path)) {
                if ($disk->exists($relativePath)) {
                    return response()->json([
                        'isSuccess' => false,
                        'message' => 'A file with that name already exists in this folder.',
                    ], 422);
                }
                $disk->move($file->file_path, $relativePath);
            }

            $oldName = $file->file_name;
            $file->update([
                'file_name' => $validated['file_name'],
                'file_path' => $relativePath,
            ]);
            if ($oldName !== $file->file_name) {
                ActivityLog::record('rename_file', $file, ['from' => $oldName]);
            }

            // Add file URL for frontend
            $file->file_url = asset('storage/' . $file->file_path);

            return response()->json([
                'isSuccess' => true,
                'message' => 'File updated successfully.',
                'data' => $file,
            ]);
        } catch (Exception $e) {
            Log::error('Error updating file: ' . $e->getMessage());
            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to update file.',
            ], 500);
        }
    }

    /**
     * ✏️ Update an existing folder
     */
    public function updateFolder(Request $request, $folderId)
    {
        try {
            $user = auth()->user();

            $folder = Folder::find($folderId);
            $permission = $folder ? $folder->permissionFor($user) : null;

            if (!$folder || $permission === null) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'Folder not found or you do not have permission.',
                ], 404);
            }

            // Editors of a shared folder can rename it, but not move it
            if ($permission === FileShare::EDITOR) {
                $validated = $request->validate([
                    'folder_name' => 'required|string|max:255',
                ]);

                $oldName = $folder->folder_name;
                $folder->update(['folder_name' => $validated['folder_name']]);
                if ($oldName !== $folder->folder_name) {
                    ActivityLog::record('rename_folder', $folder, ['from' => $oldName]);
                }

                return response()->json([
                    'isSuccess' => true,
                    'message' => 'Folder renamed successfully.',
                    'data' => $folder,
                ]);
            }

            if ($permission !== FileShare::OWNER) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'You can only view this folder. Ask the owner for editor access to rename it.',
                ], 403);
            }

            $validated = $request->validate([
                'folder_name' => 'required|string|max:255',
                'parent_id' => 'nullable|exists:folders,id',
            ]);

            // Keep the folder where it is unless parent_id is sent; a move gets the same checks as folders/{id}/move
            $parentId = $request->has('parent_id') ? ($validated['parent_id'] ?? null) : $folder->parent_id;
            if ((int) $parentId !== (int) $folder->parent_id && ($error = $this->folderMoveError($folder, $parentId, $user))) {
                return $error;
            }

            // Determine prefix path
            $safeUserName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $user->full_name);
            $userFolderPrefix = 'user_' . $safeUserName;

            if (!empty($validated['parent_id'])) {
                $parentFolder = Folder::find($validated['parent_id']);
                if ($parentFolder) {
                    $userFolderPrefix = $parentFolder->path; // relative path
                }
            }

            $safeFolderName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $validated['folder_name']);
            $newFolderPath = $userFolderPrefix . '/' . $safeFolderName;

            $oldFullPath = $folder->path
                ? storage_path('app/public/' . $folder->path)
                : storage_path('app/public/user_' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $user->full_name) . '/' . $safeFolderName);

            $newFullPath = storage_path('app/public/' . $newFolderPath);

            // Only rename if the old folder exists
            if ($folder->path && $folder->path !== $newFolderPath && file_exists($oldFullPath)) {
                if (!rename($oldFullPath, $newFullPath)) {
                    throw new \Exception("Failed to rename folder. Check folder permissions.");
                }
            } else {
                // Ensure folder exists
                if (!file_exists($newFullPath)) {
                    mkdir($newFullPath, 0755, true);
                }
            }


            $oldName = $folder->folder_name;
            $oldParentId = $folder->parent_id;

            // Save relative path
            $folder->update([
                'folder_name' => $validated['folder_name'],
                'parent_id' => $parentId,
                'path' => $newFolderPath,
            ]);

            if ($oldName !== $folder->folder_name) {
                ActivityLog::record('rename_folder', $folder, ['from' => $oldName]);
            }
            if ((int) $oldParentId !== (int) $folder->parent_id) {
                ActivityLog::record('move_folder', $folder, [
                    'from' => $this->folderLabel($oldParentId),
                    'to' => $this->folderLabel($folder->parent_id),
                ]);
            }

            return response()->json([
                'isSuccess' => true,
                'message' => 'Folder updated successfully.',
                'data' => $folder,
            ]);
        } catch (\Exception $e) {
            Log::error('Error updating folder: ' . $e->getMessage());
            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to update folder. ' . $e->getMessage(),
            ], 500);
        }
    }


    /**
     * 👀 View file in browser (inline)
     */
    public function viewFile(Request $request, $fileId)
    {
        try {
            $file = File::find($fileId);

            if (!$file) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'File not found or you do not have permission.',
                ], 404);
            }

            if ($denied = $this->fileAccessDenied($request, $file)) {
                return $denied;
            }

            $filePath = Storage::disk('public')->path($file->file_path);

            if (!file_exists($filePath)) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'File not found.',
                ], 404);
            }

            // Return the file inline (not download)
            return response()->file($filePath, [
                'Content-Type' => $file->file_type,
                'Content-Disposition' => 'inline; filename="' . $file->file_name . '"'
            ]);
        } catch (Exception $e) {
            Log::error('Error viewing file: ' . $e->getMessage());

            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to view file.',
            ], 500);
        }
    }






    /**
     * ⬇ Download a file
     */
    public function downloadFile(Request $request, $fileId)
    {
        try {
            $file = File::find($fileId);

            if (!$file) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'File not found or you do not have permission.',
                ], 404);
            }

            if ($denied = $this->fileAccessDenied($request, $file)) {
                return $denied;
            }

            $filePath = Storage::disk('public')->path($file->file_path);

            if (!file_exists($filePath)) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'File not found.',
                ], 404);
            }

            // Who downloaded: the token's user, or the user the signed link was made for
            $actor = auth('sanctum')->user();
            if (!$actor && $request->hasValidSignature() && $request->query('by')) {
                $actor = User::find($request->query('by'));
            }
            ActivityLog::record('download', $file, [], $actor);

            // Serve file
            return response()->download($filePath, $file->file_name);
        } catch (Exception $e) {
            Log::error('Error downloading file: ' . $e->getMessage());
            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to download file.',
            ], 500);
        }
    }

    /**
     * Preview and download need a valid signed link (preview_url / download_url),
     * or a Bearer token for a user who can see the file. Returns an error response, or null if allowed.
     */
    private function folderLabel($folderId)
    {
        if (!$folderId) {
            return 'top level';
        }
        return optional(Folder::find($folderId))->folder_name ?? 'a deleted folder';
    }

    private function fileAccessDenied(Request $request, File $file)
    {
        if ($request->hasValidSignature()) {
            return null;
        }

        $user = auth('sanctum')->user();

        if (!$user) {
            return response()->json([
                'isSuccess' => false,
                'message' => 'Login required, or the link has expired. Reload the page to get a fresh link.',
            ], 401);
        }

        if ($file->permissionFor($user) === null) {
            return response()->json([
                'isSuccess' => false,
                'message' => 'File not found or you do not have permission.',
            ], 404);
        }

        return null;
    }
}
