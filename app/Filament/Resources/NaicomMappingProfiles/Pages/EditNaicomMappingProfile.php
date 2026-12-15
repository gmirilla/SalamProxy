<?php

namespace App\Filament\Resources\NaicomMappingProfiles\Pages;

use App\Filament\Resources\NaicomMappingProfiles\NaicomMappingProfileResource;
use App\Services\Naicom\Mapping\MappingWorkflow;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditNaicomMappingProfile extends EditRecord
{
    protected static string $resource = NaicomMappingProfileResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        // Goes through the workflow so only IT, and only on drafts, can save.
        return app(MappingWorkflow::class)->save($record, $data['definition'], auth()->user());
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
