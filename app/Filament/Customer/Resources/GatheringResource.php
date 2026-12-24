<?php

namespace App\Filament\Customer\Resources;

use App\Filament\Customer\Concerns\LimitsCreation;
use App\Filament\Customer\Concerns\PreventsDeletion;
use App\Filament\Customer\Resources\GatheringResource\Pages;
use App\Filament\Resources\GatheringResource as BaseGatheringResource;
use App\Models\Gathering;
use Filament\Navigation\NavigationItem;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class GatheringResource extends BaseGatheringResource
{
    use LimitsCreation;
    use PreventsDeletion;

    protected static ?string $navigationGroup = null;

    protected static ?string $navigationLabel = 'Thiệp của tôi';

    protected static ?string $modelLabel = 'thiệp sự kiện';

    protected static ?string $pluralModelLabel = 'Thiệp sự kiện';

    protected static bool $hasTitleCaseModelLabel = false;

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->isCustomer() ?? false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('user_id', auth()->id());
    }

    /**
     * Đa số khách chỉ có một thiệp: đưa thẳng hai việc họ cần lên menu, khỏi đi qua trang danh sách.
     *
     * @return array<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        $gatherings = static::getEloquentQuery()->limit(2)->get();

        if ($gatherings->isEmpty()) {
            return [];
        }

        if ($gatherings->count() > 1) {
            return parent::getNavigationItems();
        }

        $base = static::getRouteBaseName(panel: 'customer');

        return [
            NavigationItem::make('Khách mời')
                ->icon('heroicon-o-user-group')
                ->sort(1)
                ->isActiveWhen(fn (): bool => request()->routeIs($base.'.guests'))
                ->url(static::getUrl('guests', ['record' => $gatherings->first()], panel: 'customer')),
            NavigationItem::make('Nội dung thiệp')
                ->icon('heroicon-o-pencil-square')
                ->sort(2)
                ->isActiveWhen(fn (): bool => request()->routeIs($base.'.edit'))
                ->url(static::getUrl('edit', ['record' => $gatherings->first()], panel: 'customer')),
        ];
    }

    /**
     * Khách mời có trang riêng, không lặp lại dưới form sửa thiệp.
     */
    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGatherings::route('/'),
            'create' => Pages\CreateGathering::route('/create'),
            'edit' => Pages\EditGathering::route('/{record}/edit'),
            'guests' => Pages\ManageGuests::route('/{record}/khach-moi'),
        ];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)
            ->columns([
                TextColumn::make('title')->label('Tên thiệp')->searchable()->weight('bold')->wrap()
                    ->description(fn (Gathering $record): ?string => $record->event_time?->format('H:i d/m/Y')),
                TextColumn::make('guests_count')->counts('guests')->label('Khách mời')->visibleFrom('md'),
                TextColumn::make('status')->label('Trạng thái')->badge()->visibleFrom('md')
                    ->state(fn (Gathering $record): string => $record->isPublic() ? 'Đang mở' : 'Chưa mở')
                    ->color(fn (string $state): string => $state === 'Đang mở' ? 'success' : 'gray'),
            ])
            ->actions([
                Action::make('guests')
                    ->label('Khách mời')
                    ->icon('heroicon-o-user-group')
                    ->url(fn (Gathering $record): string => static::getUrl('guests', ['record' => $record], panel: 'customer')),
                EditAction::make()->label('Sửa thiệp')->color('gray'),
            ])
            ->recordUrl(fn (Gathering $record): string => static::getUrl('guests', ['record' => $record], panel: 'customer'));
    }
}
