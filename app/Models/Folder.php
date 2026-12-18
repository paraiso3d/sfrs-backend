<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Folder extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'folder_name',
        'parent_id',
        'is_archived',
        'archived_at',
    ];

    protected $casts = [
        'archived_at' => 'datetime',
    ];

    protected $appends = ['is_favorite'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function parent()
    {
        return $this->belongsTo(Folder::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Folder::class, 'parent_id');
    }

    public function files()
    {
        return $this->hasMany(File::class);
    }

    public function favorites()
    {
        return $this->hasMany(Favorite::class);
    }

    /**
     * Whether the logged-in user starred this folder.
     */
    public function getIsFavoriteAttribute()
    {
        return Favorite::isStarred('folder', $this->id);
    }

    public function shares()
    {
        return $this->hasMany(FileShare::class);
    }

    /**
     * What $user may do with this folder and everything in it: owner, editor, viewer, or null.
     * A share on this folder or any folder above it counts. Archived folders are for the owner only.
     * With $principalFallback false, the Principal's view-all access is left out, and an archived
     * folder on the way up returns false so callers can tell "archived" from "not shared".
     */
    public function permissionFor(User $user, bool $principalFallback = true)
    {
        if ((int) $this->user_id === (int) $user->id) {
            return FileShare::OWNER;
        }

        $permission = null;
        $folder = $this;
        $seen = [];

        while ($folder && !in_array($folder->id, $seen, true)) {
            $seen[] = $folder->id;

            if ($folder->is_archived) {
                return $principalFallback ? null : false;
            }

            $share = FileShare::where('folder_id', $folder->id)
                ->where('shared_with_id', $user->id)
                ->value('permission');
            $permission = FileShare::stronger($permission, $share);

            $folder = $folder->parent_id ? Folder::find($folder->parent_id) : null;
        }

        if ($permission === null && $principalFallback && $user->isPrincipal()) {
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

    /**
     * IDs of this folder and every folder under it, parents before children.
     */
    public function treeIds(): array
    {
        $ids = [$this->id];
        $frontier = [$this->id];

        while (!empty($frontier)) {
            $children = Folder::whereIn('parent_id', $frontier)->pluck('id')->all();
            $frontier = array_values(array_diff($children, $ids)); // guards against loops
            $ids = array_merge($ids, $frontier);
        }

        return $ids;
    }

    /**
     * Archive this folder and everything in it. Items that were already archived
     * keep their own date, so their 30 days are not reset.
     */
    public function archiveTree(): void
    {
        $now = now();
        $ids = $this->treeIds();
        $values = ['is_archived' => true, 'archived_at' => $now];

        Folder::whereIn('id', $ids)->active()->update($values);
        File::whereIn('folder_id', $ids)->active()->update($values);

        $this->refresh();
    }

    /**
     * Restore this folder and everything that was archived together with it.
     * Items archived on their own earlier stay archived.
     */
    public function restoreTree(): void
    {
        $archivedAt = $this->archived_at;
        $ids = $this->treeIds();
        $values = ['is_archived' => false, 'archived_at' => null];

        Folder::whereIn('id', $ids)->archived()->where('archived_at', $archivedAt)->update($values);
        File::whereIn('folder_id', $ids)->archived()->where('archived_at', $archivedAt)->update($values);

        // If the parent folder is still archived (or gone), bring this folder back at the top level.
        if ($this->parent_id) {
            $parent = Folder::find($this->parent_id);
            if (!$parent || $parent->is_archived) {
                Folder::whereKey($this->id)->update(['parent_id' => null]);
            }
        }

        $this->refresh();
    }

    /**
     * Delete this folder, every folder under it and all their files for good.
     */
    public function deleteTreePermanently(): void
    {
        $ids = $this->treeIds();

        File::whereIn('folder_id', $ids)->get()->each(function (File $file) {
            $file->deletePermanently();
        });

        // Children first, so a parent is never removed before what is inside it.
        foreach (array_reverse($ids) as $id) {
            $folder = Folder::find($id);
            if (!$folder) {
                continue;
            }

            // Two folders can share a path, so only remove the directory once it is empty.
            $disk = Storage::disk('public');
            if ($folder->path && $disk->exists($folder->path)
                && empty($disk->files($folder->path)) && empty($disk->directories($folder->path))) {
                $disk->deleteDirectory($folder->path);
            }

            $folder->delete();
        }
    }
}
