<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FileShare extends Model
{
    public const VIEWER = 'viewer';
    public const EDITOR = 'editor';
    public const OWNER = 'owner';

    private const RANK = [self::VIEWER => 1, self::EDITOR => 2, self::OWNER => 3];

    protected $fillable = [
        'owner_id',
        'shared_with_id',
        'file_id',
        'folder_id',
        'permission',
    ];

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function sharedWith()
    {
        return $this->belongsTo(User::class, 'shared_with_id');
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
     * The stronger of two access levels (null = no access).
     */
    public static function stronger(?string $a, ?string $b): ?string
    {
        if ($a === null) {
            return $b;
        }
        if ($b === null) {
            return $a;
        }
        return (self::RANK[$a] ?? 0) >= (self::RANK[$b] ?? 0) ? $a : $b;
    }

    /**
     * True when $have is at least $need (e.g. editor covers viewer).
     */
    public static function allows(?string $have, string $need): bool
    {
        return $have !== null && (self::RANK[$have] ?? 0) >= (self::RANK[$need] ?? 99);
    }
}
