<?php

namespace App\Filament\Resources\NaicomCodeMaps\Pages;

use App\Filament\Resources\NaicomCodeMaps\NaicomCodeMapResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditNaicomCodeMap extends EditRecord
{
    protected static string $resource = NaicomCodeMapResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
