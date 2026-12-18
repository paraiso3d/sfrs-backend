<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class ActivityLog extends Model
{
    const UPDATED_AT = null;

    /** Actions about who has access; only the owner (and the Principal) sees these on an item's history. */
    public const SHARE_ACTIONS = ['share', 'update_share', 'remove_share', 'leave_share'];

    protected $fillable = [
        'user_id',
        'owner_id',
        'action',
        'file_id',
        'folder_id',
        'item_name',
        'description',
        'details',
        'ip_address',
    ];

    protected $casts = [
        'details' => 'array',
        'created_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Write one log entry for a file or folder. Never throws: a logging problem
     * must not stop the action itself.
     *
     * @param  File|Folder  $item
     * @param  User|null  $actor  defaults to the logged-in user; null = system
     */
    public static function record(string $action, $item, array $details = [], $actor = 'auth')
    {
        try {
            if ($actor === 'auth') {
                $actor = auth()->user();
            }

            $isFile = $item instanceof File;
            $name = $isFile ? $item->file_name : $item->folder_name;

            return self::create([
                'user_id' => $actor ? $actor->id : null,
                'owner_id' => $item->user_id,
                'action' => $action,
                'file_id' => $isFile ? $item->id : null,
                'folder_id' => $isFile ? $item->folder_id : $item->id,
                'item_name' => $name,
                'description' => mb_substr(self::describe($action, $actor, $name, $details), 0, 500),
                'details' => $details ?: null,
                'ip_address' => optional(request())->ip(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Activity log not written (' . $action . '): ' . $e->getMessage());
            return null;
        }
    }

    /**
     * A sentence a person can read, e.g. "Ann Owner renamed a.pdf to b.pdf".
     */
    private static function describe(string $action, $actor, ?string $name, array $d): string
    {
        $who = $actor ? $actor->full_name : 'Someone';
        $email = $d['email'] ?? 'someone';
        $permission = $d['permission'] ?? '';

        switch ($action) {
            case 'upload':
                return "$who uploaded $name" . (isset($d['to']) ? ' to ' . $d['to'] : '');
            case 'cancel_upload':
                return "$who cancelled the upload of $name";
            case 'create_folder':
                return "$who created folder $name";
            case 'rename_file':
            case 'rename_folder':
                return "$who renamed " . ($d['from'] ?? 'it') . " to $name";
            case 'move_file':
            case 'move_folder':
                return "$who moved $name from " . ($d['from'] ?? 'top level') . ' to ' . ($d['to'] ?? 'top level');
            case 'archive_file':
            case 'archive_folder':
                return "$who archived $name";
            case 'restore_file':
            case 'restore_folder':
                return "$who restored $name";
            case 'delete_file':
            case 'delete_folder':
                return "$who deleted $name for good";
            case 'purge':
                return "$name was deleted for good after " . ($d['days'] ?? 30) . ' days in the archive';
            case 'download':
                return ($actor ? $who : 'Someone with a download link') . " downloaded $name";
            case 'share':
                return "$who shared $name with $email as $permission";
            case 'update_share':
                return "$who changed $email's access to $name to $permission";
            case 'remove_share':
                return "$who removed $email's access to $name";
            case 'leave_share':
                return "$who left the shared $name";
            default:
                return "$who: $action $name";
        }
    }
}
