<?php

namespace App\Filament\Customer\Resources\GatheringResource\Pages;

use App\Filament\Customer\Concerns\ExplainsCreationLimit;
use App\Filament\Customer\Resources\GatheringResource;
use App\Filament\Resources\GatheringResource\Pages\CreateGathering as BaseCreateGathering;

class CreateGathering extends BaseCreateGathering
{
    use ExplainsCreationLimit;

    protected static string $resource = GatheringResource::class;

    protected static bool $canCreateAnother = false;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data = parent::mutateFormDataBeforeCreate($data);
        $data['user_id'] = auth()->id();

        return $data;
    }
}
