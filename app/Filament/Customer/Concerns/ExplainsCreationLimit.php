<?php

namespace App\Filament\Customer\Concerns;

use App\Filament\Customer\Pages\CustomerDashboard;
use Filament\Notifications\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;

/**
 * Trang tạo thiệp của khách: hết lượt thì đưa về trang chủ kèm lời báo, thay vì trang lỗi 403.
 * Trang tạo không được dựng ra nên khách không thấy kho mẫu, kể cả khi gõ thẳng đường dẫn.
 */
trait ExplainsCreationLimit
{
    protected function authorizeAccess(): void
    {
        if (static::getResource()::canCreate()) {
            return;
        }

        // Bấm lưu từ một trang tạo mở sẵn trước đó: chặn hẳn.
        abort_if(request()->hasHeader('X-Livewire'), 403);

        Notification::make()
            ->title('Tài khoản của quý khách đã tới giới hạn tạo thiệp')
            ->body('Quý khách muốn làm thêm thiệp, vui lòng liên hệ 0375 433 678.')
            ->actions([
                Action::make('zalo')->label('Nhắn Zalo')->button()->url('https://zalo.me/0375433678', shouldOpenInNewTab: true),
            ])
            ->warning()
            ->persistent()
            ->send();

        // Không dùng redirect(): Livewire thay nó bằng bản riêng, không dừng được việc dựng trang tạo.
        abort(new RedirectResponse(CustomerDashboard::getUrl(panel: 'customer')));
    }
}
