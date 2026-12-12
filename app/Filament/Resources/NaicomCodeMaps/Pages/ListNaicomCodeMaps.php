<?php

namespace App\Filament\Resources\NaicomCodeMaps\Pages;

use App\Filament\Resources\NaicomCodeMaps\NaicomCodeMapResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListNaicomCodeMaps extends ListRecords
{
    protected static string $resource = NaicomCodeMapResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
