<?php

namespace App\Filament\Customer\Resources;

use App\Filament\Customer\Concerns\LimitsCreation;
use App\Filament\Customer\Concerns\PreventsDeletion;
use App\Filament\Customer\Resources\WeddingResource\Pages;
use App\Filament\Resources\WeddingResource as BaseWeddingResource;
use Illuminate\Database\Eloquent\Builder;

class WeddingResource extends BaseWeddingResource
{
    use LimitsCreation;
    use PreventsDeletion;

    protected static ?string $navigationGroup = null;

    protected static ?string $navigationLabel = 'Thiệp cưới';

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'thiệp cưới';

    protected static ?string $pluralModelLabel = 'Thiệp cưới';

    protected static bool $hasTitleCaseModelLabel = false;

    /** Chưa có thiệp cưới thì không chiếm chỗ trên menu; tạo mới ở trang chủ. */
    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess() && static::getEloquentQuery()->exists();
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
            'index' => Pages\ListWeddings::route('/'),
            'create' => Pages\CreateWedding::route('/create'),
            'edit' => Pages\EditWedding::route('/{record}/edit'),
        ];
    }
}
