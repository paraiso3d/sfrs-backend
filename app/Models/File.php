<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class File extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'uploaded_by',
        'folder_id',
        'file_name',
        'file_path',
        'file_type',
        'file_size',
        'is_archived',
        'archived_at',
    ];

    protected $casts = [
        'archived_at' => 'datetime',
    ];

    /** Minutes a signed preview/download link keeps working. */
    public const SIGNED_URL_MINUTES = 60;

    protected $appends = ['preview_url', 'download_url', 'is_favorite'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function folder()
    {
        return $this->belongsTo(Folder::class);
    }

    public function shares()
    {
        return $this->hasMany(FileShare::class);
    }

    public function favorites()
    {
        return $this->hasMany(Favorite::class);
    }

    /**
     * Whether the logged-in user starred this file.
     */
    public function getIsFavoriteAttribute()
    {
        return Favorite::isStarred('file', $this->id);
    }

    /**
     * Short-lived link that opens the file in the browser without a token.
     */
    public function getPreviewUrlAttribute()
    {
        return $this->id
            ? URL::temporarySignedRoute('files.preview', now()->addMinutes(self::SIGNED_URL_MINUTES), ['fileId' => $this->id])
            : null;
    }

    /**
     * Short-lived link that downloads the file without a token.
     */
    public function getDownloadUrlAttribute()
    {
        return $this->id
            ? URL::temporarySignedRoute('files.download', now()->addMinutes(self::SIGNED_URL_MINUTES), array_filter([
                'fileId' => $this->id,
                'by' => auth()->id(), // so the activity log knows who downloaded
            ]))
            : null;
    }

    /**
     * What $user may do with this file: owner, editor, viewer, or null (no access).
     * Access comes from owning it, a share on the file, a share on any folder above it,
     * or being the Principal (view only). Archived files are for the owner only.
     */
    public function permissionFor(User $user): ?string
    {
        if ((int) $this->user_id === (int) $user->id) {
            return FileShare::OWNER;
        }

        if ($this->is_archived) {
            return null;
        }

        $permission = FileShare::where('file_id', $this->id)
            ->where('shared_with_id', $user->id)
            ->value('permission');

        if ($this->folder_id) {
            $folder = Folder::find($this->folder_id);
            if ($folder) {
                $folderPermission = $folder->permissionFor($user, false);
                if ($folderPermission === false) {
                    return null; // inside an archived folder
                }
                $permission = FileShare::stronger($permission, $folderPermission);
            }
        }

        if ($permission === null && $user->isPrincipal()) {
            $permission = FileShare::VIEWER;
        }

        return $permission;
    }

    public function scopeActive($query)
    {
        return $query->where('is_archived', false);
    }

    public function scopeArchived($query)
    {
        return $query->where('is_archived', true);
    }

    public static function retentionDays(): int
    {
        return (int) config('filesystems.archive_retention_days', 30);
    }

    /**
     * Last moment an archived item can still be restored.
     */
    public static function restoreDeadline($archivedAt)
    {
        return $archivedAt ? $archivedAt->copy()->addDays(self::retentionDays()) : null;
    }

    public static function restoreWindowPassed($archivedAt): bool
    {
        $deadline = self::restoreDeadline($archivedAt);
        return $deadline !== null && $deadline->isPast();
    }

    /**
     * Remove the stored file and its database record for good.
     */
    public function deletePermanently(): void
    {
        if ($this->file_path && Storage::disk('public')->exists($this->file_path)) {
            Storage::disk('public')->delete($this->file_path);
        }

        $this->delete();
    }
}
