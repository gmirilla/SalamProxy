<?php

namespace App\Filament\Resources\NaicomSubmissions;

use App\Enums\SubmissionStatus;
use App\Filament\Resources\NaicomSubmissions\Pages\ListNaicomSubmissions;
use App\Filament\Resources\NaicomSubmissions\Pages\ViewNaicomSubmission;
use App\Jobs\SubmitToNaicomJob;
use App\Models\NaicomSubmission;
use App\Support\PiiMasker;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class NaicomSubmissionResource extends Resource
{
    protected static ?string $model = NaicomSubmission::class;

    protected static ?string $navigationLabel = 'NAICOM submissions';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaperAirplane;

    public static function canCreate(): bool
    {
        return false; // ledger rows are written by sync jobs only
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function retryAction(): Action
    {
        return Action::make('retry')
            ->label('Retry')
            ->icon(Heroicon::OutlinedArrowPath)
            ->requiresConfirmation()
            ->visible(fn (NaicomSubmission $r) => $r->status === SubmissionStatus::Failed
                && auth()->user()?->canRetrySubmissions())
            ->authorize(fn () => (bool) auth()->user()?->canRetrySubmissions())
            ->action(function (NaicomSubmission $r) {
                $r->update(['status' => SubmissionStatus::Pending]);
                SubmitToNaicomJob::dispatch($r->id, auth()->id(), 'retried');
            });
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Submission')->columns(3)->schema([
                TextEntry::make('type')->badge(),
                TextEntry::make('status')->badge()->color(fn ($state) => $state->color()),
                TextEntry::make('reference')->placeholder('—'),
                TextEntry::make('subject_table')->label('Elite table')->placeholder('—'),
                TextEntry::make('subject_id')->label('Elite id')->placeholder('—'),
                TextEntry::make('attempts'),
                TextEntry::make('http_status')->label('HTTP')->placeholder('—'),
                TextEntry::make('last_attempt_at')->dateTime()->placeholder('—'),
                TextEntry::make('submitted_at')->dateTime()->placeholder('—'),
                TextEntry::make('error_message')->columnSpanFull()->placeholder('—'),
                TextEntry::make('identifiers')->label('NAICOM identifiers')->columnSpanFull()
                    ->state(fn (NaicomSubmission $r) => $r->identifiers->map(fn ($i) => "{$i->kind}: {$i->value}")->all())
                    ->listWithLineBreaks()->placeholder('—'),
            ]),
            Section::make('Payload (masked)')->collapsed()->schema([
                TextEntry::make('payload')->hiddenLabel()->fontFamily('mono')
                    ->state(fn (NaicomSubmission $r) => json_encode(PiiMasker::mask($r->payload), JSON_PRETTY_PRINT))
                    ->extraAttributes(['style' => 'white-space: pre-wrap']),
            ]),
            Section::make('History')->collapsed()->schema([
                TextEntry::make('history')->hiddenLabel()
                    ->state(fn (NaicomSubmission $r) => $r->events()->with('user')->latest('id')->get()
                        ->map(fn ($e) => $e->created_at->format('Y-m-d H:i').' · '.$e->event.' · '.($e->user?->name ?? 'system'))->all())
                    ->listWithLineBreaks()->placeholder('—'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('type')->badge()->sortable(),
                TextColumn::make('reference')->searchable(),
                TextColumn::make('status')->badge()->color(fn ($state) => $state->color())->sortable(),
                IconColumn::make('dry_run')->label('Dry run')->boolean(),
                TextColumn::make('attempts')->numeric()->sortable(),
                TextColumn::make('error_message')->limit(50)->toggleable(),
                TextColumn::make('last_attempt_at')->dateTime()->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(collect(SubmissionStatus::cases())->mapWithKeys(fn ($c) => [$c->value => ucfirst($c->value)])),
                SelectFilter::make('type')->options(fn () => NaicomSubmission::query()->distinct()->pluck('type', 'type')->all()),
            ])
            ->recordActions([ViewAction::make(), static::retryAction()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNaicomSubmissions::route('/'),
            'view' => ViewNaicomSubmission::route('/{record}'),
        ];
    }
}
