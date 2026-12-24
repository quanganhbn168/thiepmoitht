<?php

namespace App\Filament\Customer\Resources;

use App\Filament\Customer\Concerns\PreventsDeletion;
use App\Filament\Customer\Resources\GatheringResource\Pages;
use App\Filament\Resources\GatheringResource as BaseGatheringResource;
use App\Models\Gathering;
use Filament\Tables\Actions\Action;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class GatheringResource extends BaseGatheringResource
{
    use PreventsDeletion;

    protected static ?string $navigationGroup = 'Thiệp của tôi';

    protected static ?string $navigationLabel = 'Thiệp Hội ngộ';

    protected static ?string $pluralModelLabel = 'Thiệp Hội ngộ của tôi';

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
            ->pushActions([
                Action::make('guests')
                    ->label('Khách mời')
                    ->icon('heroicon-o-user-group')
                    ->color('success')
                    ->url(fn (Gathering $record): string => static::getUrl('guests', ['record' => $record], panel: 'customer')),
            ]);
    }
}
