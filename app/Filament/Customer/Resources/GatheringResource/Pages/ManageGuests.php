<?php

namespace App\Filament\Customer\Resources\GatheringResource\Pages;

use App\Filament\Customer\Resources\GatheringResource;
use App\Models\Gathering;
use Filament\Actions\Action;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\On;

/**
 * Trang gọn cho khách hàng: chỉ danh sách khách mời và tình hình phản hồi, không lẫn form chỉnh thiệp.
 */
class ManageGuests extends Page
{
    use InteractsWithRecord;

    protected static string $resource = GatheringResource::class;

    protected static string $view = 'filament.customer.resources.manage-guests';

    protected static ?string $breadcrumb = 'Khách mời';

    public function mount(int|string $record): void
    {
        // Truy vấn của resource đã giới hạn theo chủ thiệp nên thiệp của người khác sẽ là 404.
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Khách mời: '.$this->gathering()->title;
    }

    #[On('guests-updated')]
    public function refreshStats(): void
    {
        // Chỉ cần nhận sự kiện là trang tự vẽ lại với số mới.
    }

    /**
     * @return array<string, int>
     */
    public function getStats(): array
    {
        $guests = $this->gathering()->guests()->get(['rsvp_status', 'guest_count']);
        $attending = $guests->where('rsvp_status', 'attending');

        return [
            'Khách trong danh sách' => $guests->count(),
            'Đã gửi thiệp' => $this->gathering()->guests()->whereNotNull('invited_at')->count(),
            'Chưa gửi' => $this->gathering()->guests()->awaitingInvitation()->count(),
            'Báo có mặt' => $attending->count(),
            'Tổng số người đến' => (int) $attending->sum('guest_count'),
            'Báo vắng' => $guests->where('rsvp_status', 'declined')->count(),
            'Chưa phản hồi' => $guests->whereNotIn('rsvp_status', ['attending', 'declined'])->count(),
            'Cần kiểm tra' => $this->gathering()->guests()->whereNotNull('review_note')->count(),
        ];
    }

    public function isPublic(): bool
    {
        return $this->gathering()->status === 'published' && $this->gathering()->is_active;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open')
                ->label('Xem thiệp')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->url(fn (): string => $this->gathering()->publicUrl())
                ->openUrlInNewTab()
                ->visible(fn (): bool => $this->isPublic()),
            Action::make('edit')
                ->label('Sửa nội dung thiệp')
                ->icon('heroicon-o-pencil-square')
                ->color('gray')
                ->url(fn (): string => GatheringResource::getUrl('edit', ['record' => $this->gathering()], panel: 'customer')),
        ];
    }

    private function gathering(): Gathering
    {
        /** @var Gathering $record */
        $record = $this->getRecord();

        return $record;
    }
}
