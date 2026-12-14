<?php

namespace App\Filament\Resources\NaicomCodeMaps;

use App\Enums\Role;
use App\Filament\Resources\NaicomCodeMaps\Pages\CreateNaicomCodeMap;
use App\Filament\Resources\NaicomCodeMaps\Pages\EditNaicomCodeMap;
use App\Filament\Resources\NaicomCodeMaps\Pages\ListNaicomCodeMaps;
use App\Models\NaicomCodeMap;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Unique;

/** Elite value -> NAICOM code. Everyone can read; only IT can change. */
class NaicomCodeMapResource extends Resource
{
    protected static ?string $model = NaicomCodeMap::class;

    protected static ?string $navigationLabel = 'NAICOM code maps';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    public const LISTS = ['PRODUCT' => 'Product', 'NIGERIAN_STATES' => 'Nigerian states', 'GENDER' => 'Gender',
        'NATIONALITY' => 'Nationality', 'VEHICLE_BRAND' => 'Vehicle brand',
        'VEHICLE_USAGE' => 'Vehicle usage', 'SECTOR' => 'Sector', 'BENEFIT' => 'Benefit (Elite cover id)', 'COVER_SCOPE' => 'Cover scope (by product code)',
        'PREMIUM_FREQUENCY' => 'Premium frequency (by product code)', 'VEHICLE_TYPE' => 'Vehicle type', 'INTERMEDIARY' => 'Broker (Elite partner id)', 'CLIENT_TYPE' => 'Client type'];

    private static function isIt(): bool
    {
        return auth()->user()?->role === Role::It;
    }

    public static function canCreate(): bool
    {
        return self::isIt();
    }

    public static function canEdit($record): bool
    {
        return self::isIt();
    }

    public static function canDelete($record): bool
    {
        return self::isIt();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('list')->options(self::LISTS)->required(),
            TextInput::make('local_value')->label('Elite value')->required()->maxLength(120)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, $get) => $rule->where('list', $get('list'))),
            TextInput::make('naicom_value')->label('NAICOM code')->maxLength(120)
                // UAT accepts invalid codes (e.g. a wrong state), so check against the published list here.
                ->rule(fn ($get) => function (string $attribute, $value, \Closure $fail) use ($get) {
                    $codes = DB::table('naicom_codes')->where('list', $get('list'));
                    if ($codes->clone()->exists() && ! $codes->where('code', $value)->exists()) {
                        $fail('Not a code in the NAICOM list.');
                    }
                }),
            TextInput::make('local_label')->label('Elite description')->maxLength(255),
            TextInput::make('notes')->maxLength(255),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('list')
            ->columns([
                TextColumn::make('list')->badge()->sortable(),
                TextColumn::make('local_value')->label('Elite value')->searchable()->sortable(),
                TextColumn::make('local_label')->label('Elite description')->searchable(),
                TextColumn::make('naicom_value')->label('NAICOM code')->searchable()->sortable()->placeholder('needs review'),
                TextColumn::make('notes')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('list')->options(self::LISTS),
                Filter::make('unresolved')->label('Needs review')->query(fn ($query) => $query->whereNull('naicom_value')),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNaicomCodeMaps::route('/'),
            'create' => CreateNaicomCodeMap::route('/create'),
            'edit' => EditNaicomCodeMap::route('/{record}/edit'),
        ];
    }
}
