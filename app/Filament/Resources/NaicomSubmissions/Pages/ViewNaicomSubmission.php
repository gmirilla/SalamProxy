<?php

namespace App\Filament\Resources\NaicomSubmissions\Pages;

use App\Filament\Resources\NaicomSubmissions\NaicomSubmissionResource;
use App\Models\NaicomSubmission;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\HtmlString;

class ViewNaicomSubmission extends ViewRecord
{
    protected static string $resource = NaicomSubmissionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            NaicomSubmissionResource::retryAction(),
            // All four roles may see PII; every reveal is written to the event log.
            Action::make('reveal')
                ->label('Reveal payload (PII)')
                ->icon('heroicon-o-eye')
                ->modalHeading('Unmasked payload')
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Close')
                ->mountUsing(fn (NaicomSubmission $record) => $record->logEvent('pii_revealed', auth()->id()))
                ->modalContent(fn (NaicomSubmission $record) => new HtmlString(
                    '<pre style="white-space:pre-wrap;font-size:.8rem">'
                    .e(json_encode($record->payload, JSON_PRETTY_PRINT)).'</pre>'
                )),
        ];
    }
}
