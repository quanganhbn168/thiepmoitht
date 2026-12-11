<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class CustomDomain extends Model
{
    /** Tên miền hợp lệ (đã chuẩn hoá): chữ thường, có ít nhất một dấu chấm, không cổng, không đường dẫn. */
    public const HOST_PATTERN = '/^(?=.{4,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/';

    protected $guarded = [];

    protected $casts = [
        'verified_at' => 'datetime',
        'last_checked_at' => 'datetime',
    ];

    public function domainable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Khách hay dán cả link (https://15nam.abc.com/...) hoặc viết hoa: chỉ giữ lại tên miền.
     */
    public static function normalizeHost(?string $value): string
    {
        $host = strtolower(trim((string) $value));
        $host = (string) preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $host);
        $host = (string) preg_replace('#[/?\#].*$#', '', $host);
        $host = (string) preg_replace('#:\d+$#', '', $host);

        return rtrim($host, '.');
    }

    public static function isAppHost(string $host): bool
    {
        return in_array(static::normalizeHost($host), config('custom_domains.app_hosts', []), true);
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    /**
     * Link trên tên miền riêng tương ứng với một đường dẫn của thiệp trên tên miền hệ thống.
     */
    public function urlFor(string $path, string $basePath): string
    {
        return config('custom_domains.scheme', 'https').'://'.$this->host.static::stripBasePath($path, $basePath);
    }

    /**
     * /hoi-ngo/{slug}/abc → /abc ; /hoi-ngo/{slug} → / ; đường dẫn khác giữ nguyên.
     */
    public static function stripBasePath(string $path, string $basePath): string
    {
        $path = '/'.ltrim($path, '/');
        $basePath = '/'.trim($basePath, '/');

        if ($path === $basePath) {
            return '/';
        }

        return str_starts_with($path, $basePath.'/') ? substr($path, strlen($basePath)) : $path;
    }

    protected function host(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): string => static::normalizeHost($value),
        );
    }

    protected static function booted(): void
    {
        // Đổi tên miền thì kết quả kiểm tra DNS cũ không còn giá trị.
        static::saving(function (CustomDomain $domain): void {
            if ($domain->exists && $domain->isDirty('host')) {
                $domain->verified_at = null;
                $domain->last_checked_at = null;
                $domain->last_check_message = null;
            }
        });
    }
}
