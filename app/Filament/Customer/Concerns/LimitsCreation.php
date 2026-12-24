<?php

namespace App\Filament\Customer\Concerns;

/**
 * Khách đã có thiệp (được giao hoặc tự tạo) thì không tạo thêm: trang tạo mở ra cả kho mẫu.
 * Cần thêm thiệp thì admin tạo rồi gán. Trang chủ vẫn để nút tạo, bấm vào thì báo đã tới giới hạn
 * (ExplainsCreationLimit) để khách biết là có dịch vụ này.
 */
trait LimitsCreation
{
    public static function canCreate(): bool
    {
        $user = auth()->user();

        return $user !== null && ! $user->gatherings()->exists() && ! $user->weddings()->exists();
    }
}
