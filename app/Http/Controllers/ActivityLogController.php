<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\File;
use App\Models\FileShare;
use App\Models\Folder;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ActivityLogController extends Controller
{
    /**
     * 📜 Activity I did, plus activity on my files and folders by anyone.
     * The Principal can pass ?scope=all to see everyone's activity.
     * Filters: ?action=upload  ?user_id=  ?from=2026-12-01  ?to=2026-12-31  ?per_page=20  ?page=1
     */
    public function getActivityLogs(Request $request)
    {
        try {
            $user = auth()->user();
            $query = ActivityLog::query();

            if (!($request->query('scope') === 'all' && $user->isPrincipal())) {
                $query->where(function ($q) use ($user) {
                    $q->where('user_id', $user->id)->orWhere('owner_id', $user->id);
                });
            }

            if ($request->filled('user_id')) {
                $query->where('user_id', (int) $request->query('user_id'));
            }

            return $this->respond($query, $request);
        } catch (Exception $e) {
            Log::error('Error loading activity logs: ' . $e->getMessage());
            return $this->failed();
        }
    }

    /**
     * 📜 History of one file. Anyone who can open the file can see it; who-has-access
     * changes (share actions) are only shown to the owner and the Principal.
     */
    public function getFileActivity(Request $request, $fileId)
    {
        try {
            $user = auth()->user();
            $file = File::find($fileId);
            $permission = $file ? $file->permissionFor($user) : null;

            if (!$file || $permission === null) {
                return $this->notFound('File not found or you do not have permission.');
            }

            $query = ActivityLog::where('file_id', $file->id);
            $this->hideShareActionsUnlessOwner($query, $permission, $user);

            return $this->respond($query, $request);
        } catch (Exception $e) {
            Log::error('Error loading file activity: ' . $e->getMessage());
            return $this->failed();
        }
    }

    /**
     * 📜 History of one folder: the folder itself and files added, moved or changed in it.
     */
    public function getFolderActivity(Request $request, $folderId)
    {
        try {
            $user = auth()->user();
            $folder = Folder::find($folderId);
            $permission = $folder ? $folder->permissionFor($user) : null;

            if (!$folder || $permission === null) {
                return $this->notFound('Folder not found or you do not have permission.');
            }

            $query = ActivityLog::where('folder_id', $folder->id);
            $this->hideShareActionsUnlessOwner($query, $permission, $user);

            return $this->respond($query, $request);
        } catch (Exception $e) {
            Log::error('Error loading folder activity: ' . $e->getMessage());
            return $this->failed();
        }
    }

    // ---------------------------------------------------------------------

    private function hideShareActionsUnlessOwner($query, string $permission, $user)
    {
        if ($permission !== FileShare::OWNER && !$user->isPrincipal()) {
            $query->whereNotIn('action', ActivityLog::SHARE_ACTIONS);
        }
    }

    private function respond($query, Request $request)
    {
        if ($request->filled('action')) {
            $query->whereIn('action', explode(',', $request->query('action')));
        }
        if ($request->filled('from')) {
            $query->where('created_at', '>=', $request->query('from') . ' 00:00:00');
        }
        if ($request->filled('to')) {
            $query->where('created_at', '<=', $request->query('to') . ' 23:59:59');
        }

        $perPage = max(1, min(100, (int) $request->query('per_page', 20)));

        $page = $query->with('user:id,full_name,email')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', max(1, (int) $request->query('page', 1)));

        $logs = collect($page->items())->map(function (ActivityLog $log) {
            return [
                'id' => $log->id,
                'action' => $log->action,
                'description' => $log->description,
                'actor' => $log->user ? [
                    'id' => $log->user->id,
                    'full_name' => $log->user->full_name,
                    'email' => $log->user->email,
                ] : null,
                'owner_id' => $log->owner_id,
                'file_id' => $log->file_id,
                'folder_id' => $log->folder_id,
                'item_name' => $log->item_name,
                'details' => $log->details,
                'created_at' => optional($log->created_at)->toIso8601String(),
            ];
        });

        return response()->json([
            'isSuccess' => true,
            'message' => 'Activity loaded successfully.',
            'data' => [
                'logs' => $logs,
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    private function notFound(string $message)
    {
        return response()->json(['isSuccess' => false, 'message' => $message], 404);
    }

    private function failed()
    {
        return response()->json(['isSuccess' => false, 'message' => 'Failed to load activity.'], 500);
    }
}
