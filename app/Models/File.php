<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class File extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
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

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function folder()
    {
        return $this->belongsTo(Folder::class);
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
