<?php

namespace App\Filament\Customer\Resources\WeddingResource\Pages;

use App\Filament\Customer\Concerns\ExplainsCreationLimit;
use App\Filament\Customer\Resources\WeddingResource;
use App\Filament\Resources\WeddingResource\Pages\CreateWedding as BaseCreateWedding;

class CreateWedding extends BaseCreateWedding
{
    use ExplainsCreationLimit;

    protected static string $resource = WeddingResource::class;

    protected static bool $canCreateAnother = false;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['user_id'] = auth()->id();

        return $data;
    }
}
