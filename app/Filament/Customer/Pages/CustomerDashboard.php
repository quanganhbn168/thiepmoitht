<?php

namespace App\Filament\Customer\Pages;

use App\Filament\Customer\Resources\GatheringResource;
use App\Filament\Customer\Resources\WeddingResource;
use App\Models\Gathering;
use App\Models\Wedding;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;

class CustomerDashboard extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-home';

    protected static ?int $navigationSort = -2;

    protected static ?string $navigationLabel = 'Trang chủ';

    protected static ?string $title = 'Thiệp của tôi';

    protected static string $view = 'filament.customer.pages.dashboard';

    public static function canAccess(): bool
    {
        return auth()->user()?->isCustomer() ?? false;
    }

    /**
     * @return Collection<int, Gathering>
     */
    public function getGatherings(): Collection
    {
        return GatheringResource::getEloquentQuery()->latest()->get();
    }

    /**
     * @return Collection<int, Wedding>
     */
    public function getWeddings(): Collection
    {
        return WeddingResource::getEloquentQuery()->latest()->get();
    }

    public function gatheringUrl(string $page, ?Gathering $gathering = null): string
    {
        return GatheringResource::getUrl($page, $gathering ? ['record' => $gathering] : [], panel: 'customer');
    }

    public function weddingUrl(string $page, ?Wedding $wedding = null): string
    {
        return WeddingResource::getUrl($page, $wedding ? ['record' => $wedding] : [], panel: 'customer');
    }
}
