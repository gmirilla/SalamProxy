<?php

namespace App\Filament\Resources\NaicomMappingProfiles\Pages;

use App\Enums\MappingStatus;
use App\Filament\Resources\NaicomMappingProfiles\NaicomMappingProfileResource;
use App\Models\NaicomMappingProfile;
use App\Services\Naicom\Mapping\EliteClientSource;
use App\Services\Naicom\Mapping\MappingEngine;
use App\Services\Naicom\Mapping\MappingWorkflow;
use App\Services\Naicom\Preflight\ClientPreflight;
use App\Support\PiiMasker;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Throwable;

class ViewNaicomMappingProfile extends ViewRecord
{
    protected static string $resource = NaicomMappingProfileResource::class;

    /** Run a workflow step; show the refusal reason instead of an error page. */
    private function step(Closure $do, string $done): void
    {
        try {
            $do(app(MappingWorkflow::class), auth()->user());
        } catch (Throwable $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            return;
        }
        Notification::make()->success()->title($done)->send();
        $this->record->refresh();
    }

    protected function getHeaderActions(): array
    {
        $status = fn (MappingStatus $s) => fn (NaicomMappingProfile $r) => $r->status === $s;

        return [
            Action::make('preview')->label('Preview on a customer')->icon(Heroicon::OutlinedEye)
                ->schema([TextInput::make('partner_id')->label('Odoo customer ID')->numeric()->required()])
                ->modalSubmitActionLabel('Preview')
                ->modalHeading('Preview (values are masked)')
                ->action(function (array $data, NaicomMappingProfile $record) {
                    try {
                        $row = app(EliteClientSource::class)->find((int) $data['partner_id']);
                        if (! $row) {
                            Notification::make()->warning()->title('No such customer in Elite')->send();

                            return;
                        }
                        $client = app(MappingEngine::class)->apply($record->definition, $row);
                        $issues = collect(app(ClientPreflight::class)->check($client))->map(fn ($i) => "{$i['field']}: {$i['code']}")->all();
                    } catch (Throwable $e) {
                        report($e);
                        Notification::make()->danger()->title('Could not read from Elite')->send();

                        return;
                    }
                    Notification::make()->success()->title('Preview')->persistent()
                        ->body(new HtmlString('<pre style="white-space:pre-wrap;font-size:.8rem">'.e(json_encode(PiiMasker::mask(array_filter($client, fn ($v) => $v !== null)), JSON_PRETTY_PRINT))
                            .'</pre>'.($issues ? '<b>Would be blocked:</b> '.e(implode(', ', $issues)) : '<b>Passes the pre-flight checks.</b>')))->send();
                }),
            Action::make('submit')->label('Submit for approval')->icon(Heroicon::OutlinedPaperAirplane)->requiresConfirmation()
                ->visible(fn (NaicomMappingProfile $r) => $r->status === MappingStatus::Draft && auth()->user()?->canEditMappings())
                ->action(fn (NaicomMappingProfile $record) => $this->step(fn ($wf, $u) => $wf->submit($record, $u), 'Submitted for approval')),
            Action::make('approve')->label('Approve and activate')->icon(Heroicon::OutlinedCheck)->color('success')
                ->schema([Textarea::make('note')->label('Note (optional)')])
                ->modalDescription('This replaces the active mapping for every future submission.')
                ->visible(fn (NaicomMappingProfile $r) => $r->status === MappingStatus::Pending && auth()->user()?->canApproveMappings())
                ->action(fn (array $data, NaicomMappingProfile $record) => $this->step(fn ($wf, $u) => $wf->approve($record, $u, $data['note'] ?? null), 'Approved and active')),
            Action::make('reject')->label('Reject')->icon(Heroicon::OutlinedXMark)->color('danger')
                ->schema([Textarea::make('note')->label('Reason')->required()])
                ->visible(fn (NaicomMappingProfile $r) => $r->status === MappingStatus::Pending && auth()->user()?->canApproveMappings())
                ->action(fn (array $data, NaicomMappingProfile $record) => $this->step(fn ($wf, $u) => $wf->reject($record, $u, $data['note']), 'Sent back to draft')),
            Action::make('restore')->label('Start a new draft from this version')->icon(Heroicon::OutlinedArrowUturnLeft)
                ->visible(fn (NaicomMappingProfile $r) => in_array($r->status, [MappingStatus::Retired, MappingStatus::Active], true) && auth()->user()?->canEditMappings())
                ->action(function (NaicomMappingProfile $record) {
                    try {
                        $draft = app(MappingWorkflow::class)->newDraft(auth()->user(), $record->payload_type, $record);
                    } catch (Throwable $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();

                        return;
                    }

                    return redirect(NaicomMappingProfileResource::getUrl('edit', ['record' => $draft]));
                }),
        ];
    }
}
