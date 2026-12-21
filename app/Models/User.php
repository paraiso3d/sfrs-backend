<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * ✅ The attributes that are mass assignable.
     */
    protected $fillable = [
        'full_name',
        'email',
        'role',
        'password',
        'is_active',
        'is_archived',
        'is_approved',
        'must_change_password',
    ];

    protected $casts = [
        'must_change_password' => 'boolean',
    ];

    /**
     * 🫣 The attributes that should be hidden when serializing.
     */
    protected $hidden = [
        'password',
    ];

    public function files()
    {
        return $this->hasMany(File::class);
    }

    public function isPrincipal(): bool
    {
        return strcasecmp((string) $this->role, 'Principal') === 0;
    }

    /**
     * Storage limit for this user, in bytes.
     */
    public function storageLimitBytes(): int
    {
        return (int) round(config('filesystems.user_storage_limit_gb', 5) * 1024 * 1024 * 1024);
    }

    /**
     * Total bytes currently used by this user's files (archived files included).
     */
    public function storageUsedBytes(): int
    {
        return (int) $this->files()->sum('file_size');
    }

    /**
     * Storage summary for API responses.
     */
    public function storageUsage(): array
    {
        $limit = $this->storageLimitBytes();
        $used = $this->storageUsedBytes();
        $remaining = max(0, $limit - $used);

        return [
            'used_bytes' => $used,
            'limit_bytes' => $limit,
            'remaining_bytes' => $remaining,
            'used_percent' => $limit > 0 ? round($used / $limit * 100, 2) : 100,
            'used_readable' => self::formatBytes($used),
            'limit_readable' => self::formatBytes($limit),
            'remaining_readable' => self::formatBytes($remaining),
        ];
    }

    public static function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        $size = (float) $bytes;
        while ($size >= 1024 && $i < count($units) - 1) {
            $size /= 1024;
            $i++;
        }
        return round($size, 2) . ' ' . $units[$i];
    }
}
