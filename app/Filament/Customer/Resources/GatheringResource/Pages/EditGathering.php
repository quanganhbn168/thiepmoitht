<?php

namespace App\Filament\Customer\Resources\GatheringResource\Pages;

use App\Filament\Customer\Resources\GatheringResource;
use App\Filament\Resources\GatheringResource\Pages\EditGathering as BaseEditGathering;
use App\Models\Gathering;
use Filament\Actions\Action;
use Illuminate\Contracts\Support\Htmlable;

class EditGathering extends BaseEditGathering
{
    protected static string $resource = GatheringResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Nội dung thiệp';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->getRecord()->title;
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open')
                ->label('Xem thiệp')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->url(fn (Gathering $record): string => $record->publicUrl())
                ->openUrlInNewTab()
                ->visible(fn (Gathering $record): bool => $record->isPublic()),
            Action::make('guests')
                ->label('Khách mời')
                ->icon('heroicon-o-user-group')
                ->color('gray')
                ->url(fn (Gathering $record): string => GatheringResource::getUrl('guests', ['record' => $record], panel: 'customer')),
            ...parent::getHeaderActions(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var Gathering $record */
        $record = $this->getRecord();
        $data['user_id'] = $record->user_id;

        // Form của khách giấu bớt vài mục (vd bố cục mẫu khác): giữ nguyên nội dung cũ của các mục đó.
        $data['content'] = array_merge($record->content ?? [], $data['content'] ?? []);

        return $data;
    }
}
