<?php

namespace App\Filament\Resources\NaicomMappingProfiles\Pages;

use App\Filament\Resources\NaicomMappingProfiles\NaicomMappingProfileResource;
use App\Models\NaicomMappingProfile;
use App\Services\Naicom\Mapping\MappingWorkflow;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Throwable;

class ListNaicomMappingProfiles extends ListRecords
{
    protected static string $resource = NaicomMappingProfileResource::class;

    public function mount(): void
    {
        NaicomMappingProfile::active('client'); // make sure version 1 exists
        parent::mount();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('new_draft')->label('New draft from the active mapping')->icon(Heroicon::OutlinedPlus)
                ->visible(fn () => (bool) auth()->user()?->canEditMappings())
                ->action(function () {
                    try {
                        $draft = app(MappingWorkflow::class)->newDraft(auth()->user());
                    } catch (Throwable $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();

                        return;
                    }

                    return redirect(NaicomMappingProfileResource::getUrl('edit', ['record' => $draft]));
                }),
        ];
    }
}
