<?php

namespace App\Filament\Resources\GatheringResource\Pages;

use App\Filament\Resources\GatheringResource;
use Filament\Resources\Pages\CreateRecord;

class CreateGathering extends CreateRecord
{
    protected static string $resource = GatheringResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Để trống thì model tự sinh slug không trùng (kể cả slug hệ thống và thiệp họp lớp).
        if (blank($data['slug'] ?? null)) {
            unset($data['slug']);
        }

        return $data;
    }
}
