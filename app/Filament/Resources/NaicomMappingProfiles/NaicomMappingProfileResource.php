<?php

namespace App\Filament\Resources\NaicomMappingProfiles;

use App\Enums\MappingStatus;
use App\Filament\Resources\NaicomCodeMaps\NaicomCodeMapResource;
use App\Filament\Resources\NaicomMappingProfiles\Pages\EditNaicomMappingProfile;
use App\Filament\Resources\NaicomMappingProfiles\Pages\ListNaicomMappingProfiles;
use App\Filament\Resources\NaicomMappingProfiles\Pages\ViewNaicomMappingProfile;
use App\Models\NaicomMappingProfile;
use App\Services\Naicom\Mapping\MappingEngine;
use App\Services\Naicom\Mapping\MappingRules;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Which Elite field feeds which NAICOM field. IT edits, Compliance approves, everyone can read. */
class NaicomMappingProfileResource extends Resource
{
    protected static ?string $model = NaicomMappingProfile::class;

    protected static ?string $navigationLabel = 'Field mappings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    public static function canCreate(): bool
    {
        return false; // drafts are started from the list page
    }

    public static function canEdit($record): bool
    {
        return $record->status === MappingStatus::Draft && (bool) auth()->user()?->canEditMappings();
    }

    public static function canDelete($record): bool
    {
        return false; // history is kept
    }

    public static function describe(array $row): string
    {
        $rule = ($row['rule'] ?? null) ? ' ('.(MappingRules::options()[$row['rule']] ?? $row['rule']).')' : '';
        $only = ($row['applies_to'] ?? null) ? ' [only '.($row['applies_to'] === 'I' ? 'individuals' : 'companies').']' : '';
        $elite = config('naicom_fields.client.elite_fields');
        $label = fn ($k) => $elite[$k] ?? $k;

        return match ($row['source'] ?? 'none') {
            'elite' => 'Elite: '.$label($row['key'] ?? '').(($row['fallback_key'] ?? null) ? ', else '.$label($row['fallback_key']) : '').$rule.$only,
            'constant' => 'Fixed value: '.($row['constant'] ?? '').$only,
            'codemap' => 'Code map '.($row['list'] ?? '').' of '.$label($row['key'] ?? '').$only,
            'config' => 'Setting: '.(config('naicom_fields.client.config_values')[$row['key'] ?? ''] ?? $row['key']),
            default => 'Not sent',
        };
    }

    public static function form(Schema $schema): Schema
    {
        $elite = config('naicom_fields.client.elite_fields');

        return $schema->components([
            Repeater::make('definition')->label('NAICOM client fields')->addable(false)->deletable(false)->reorderable(false)
                ->itemLabel(fn (array $state) => (config('naicom_fields.client.api_fields')[$state['api_field'] ?? '']['label'] ?? $state['api_field'] ?? '').' ('.($state['api_field'] ?? '').')')
                ->columns(3)
                ->schema([
                    TextInput::make('api_field')->hidden()->dehydratedWhenHidden(),
                    Select::make('source')->label('Take it from')->options(MappingEngine::SOURCES)->required()->live(),
                    Select::make('key')->label('Elite field')->options($elite)
                        ->visible(fn ($get) => in_array($get('source'), ['elite', 'codemap'], true)),
                    Select::make('fallback_key')->label('If empty, use')->options($elite)->placeholder('nothing')
                        ->visible(fn ($get) => $get('source') === 'elite'),
                    Select::make('rule')->label('Then')->options(MappingRules::options())->placeholder('leave as is')
                        ->visible(fn ($get) => $get('source') === 'elite'),
                    Select::make('list')->label('Code map list')->options(NaicomCodeMapResource::LISTS)
                        ->visible(fn ($get) => $get('source') === 'codemap'),
                    TextInput::make('constant')->label('Fixed value')->maxLength(120)
                        ->visible(fn ($get) => $get('source') === 'constant'),
                    Select::make('key')->label('Setting')->options(config('naicom_fields.client.config_values'))
                        ->visible(fn ($get) => $get('source') === 'config')->disabled(fn ($get) => $get('source') !== 'config'),
                    Select::make('applies_to')->label('Send for')->options(['I' => 'Individuals only', 'C' => 'Companies only'])->placeholder('Everyone'),
                ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Mapping')->columns(3)->schema([
                TextEntry::make('payload_type')->label('Payload')->badge(),
                TextEntry::make('version'),
                TextEntry::make('status')->badge()->color(fn ($state) => $state->color()),
                TextEntry::make('submitter.name')->label('Submitted by')->placeholder('—'),
                TextEntry::make('approver.name')->label('Approved by')->placeholder('—'),
                TextEntry::make('approved_at')->dateTime()->placeholder('—'),
                TextEntry::make('note')->label('Last note')->columnSpanFull()->placeholder('—'),
            ]),
            Section::make('Checks')->schema([
                TextEntry::make('checks')->hiddenLabel()->listWithLineBreaks()->placeholder('No problems found.')
                    ->state(function (NaicomMappingProfile $r) {
                        $v = app(MappingEngine::class)->validate($r->definition, $r->payload_type);

                        return array_merge(array_map(fn ($e) => "ERROR: $e", $v['errors']), array_map(fn ($w) => "Warning: $w", $v['warnings']));
                    }),
            ]),
            Section::make('Fields')->schema([
                TextEntry::make('fields')->hiddenLabel()->listWithLineBreaks()
                    ->state(fn (NaicomMappingProfile $r) => array_map(
                        fn ($row) => (config('naicom_fields.client.api_fields')[$row['api_field']]['label'] ?? $row['api_field']).' ('.$row['api_field'].')  ←  '.self::describe($row),
                        $r->definition)),
            ]),
            Section::make('History')->collapsed()->schema([
                TextEntry::make('history')->hiddenLabel()->listWithLineBreaks()->placeholder('—')
                    ->state(fn (NaicomMappingProfile $r) => $r->events()->with('user')->latest('id')->get()
                        ->map(fn ($e) => $e->created_at->format('Y-m-d H:i').' · '.$e->event.' · '.($e->user?->name ?? 'system').($e->note ? ' · '.$e->note : ''))->all()),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('payload_type')->label('Payload')->badge(),
                TextColumn::make('version')->sortable(),
                TextColumn::make('status')->badge()->color(fn ($state) => $state->color()),
                TextColumn::make('submitter.name')->label('Submitted by')->placeholder('—'),
                TextColumn::make('approver.name')->label('Approved by')->placeholder('—'),
                TextColumn::make('updated_at')->dateTime()->sortable(),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNaicomMappingProfiles::route('/'),
            'view' => ViewNaicomMappingProfile::route('/{record}'),
            'edit' => EditNaicomMappingProfile::route('/{record}/edit'),
        ];
    }
}
