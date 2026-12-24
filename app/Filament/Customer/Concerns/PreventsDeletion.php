<?php

namespace App\Filament\Customer\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Tài khoản khách có thể được nhiều người dùng chung nên không cho xoá thiệp; chỉ admin xoá được.
 * Filament vừa ẩn nút vừa chặn lệnh xoá dựa trên hai hàm này.
 */
trait PreventsDeletion
{
    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }
}
