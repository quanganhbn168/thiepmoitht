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

    public function mount(int|string $record): void
    {
        // Truy vấn của resource đã giới hạn theo chủ thiệp nên thiệp của người khác sẽ là 404.
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Khách mời';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return implode(' · ', array_filter([
            $this->gathering()->title,
            $this->gathering()->event_time?->format('H:i d/m/Y'),
        ]));
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    #[On('guests-updated')]
    public function refreshStats(): void
    {
        // Chỉ cần nhận sự kiện là trang tự vẽ lại với số mới.
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open')
                ->label('Xem thiệp')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn (): string => $this->gathering()->publicUrl())
                ->openUrlInNewTab()
                ->visible(fn (): bool => $this->gathering()->isPublic()),
            Action::make('guide')
                ->label('Hướng dẫn')
                ->icon('heroicon-o-question-mark-circle')
                ->color('gray')
                ->modalHeading('Cách gửi thiệp')
                ->modalWidth('lg')
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Đã hiểu')
                ->modalContent(fn () => view('filament.customer.components.guest-guide')),
        ];
    }

    public function gathering(): Gathering
    {
        /** @var Gathering $record */
        $record = $this->getRecord();

        return $record;
    }
}
