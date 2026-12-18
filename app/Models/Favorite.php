<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Favorite extends Model
{
    protected $fillable = [
        'user_id',
        'file_id',
        'folder_id',
    ];

    /** Starred ids per user, loaded once per request: [userId => ['files' => [...], 'folders' => [...]]] */
    private static $cache = [];

    protected static function booted()
    {
        // Keep the per-request lookup in step when stars change
        static::saved(function ($favorite) {
            unset(self::$cache[$favorite->user_id]);
        });
        static::deleted(function ($favorite) {
            unset(self::$cache[$favorite->user_id]);
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function file()
    {
        return $this->belongsTo(File::class);
    }

    public function folder()
    {
        return $this->belongsTo(Folder::class);
    }

    /**
     * Whether the logged-in user has starred this file or folder.
     */
    public static function isStarred(string $type, $id): bool
    {
        $user = auth()->user();
        if (!$user || !$id) {
            return false;
        }

        if (!isset(self::$cache[$user->id])) {
            $rows = self::where('user_id', $user->id)->get(['file_id', 'folder_id']);
            self::$cache[$user->id] = [
                'files' => array_flip(array_map('intval', $rows->pluck('file_id')->filter()->all())),
                'folders' => array_flip(array_map('intval', $rows->pluck('folder_id')->filter()->all())),
            ];
        }

        return isset(self::$cache[$user->id][$type === 'file' ? 'files' : 'folders'][(int) $id]);
    }

    public static function forgetCache(): void
    {
        self::$cache = [];
    }
}
