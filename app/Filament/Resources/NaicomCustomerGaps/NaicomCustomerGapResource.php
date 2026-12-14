<?php

namespace App\Filament\Resources\NaicomCustomerGaps;

use App\Filament\Resources\NaicomCustomerGaps\Pages\ListNaicomCustomerGaps;
use App\Models\NaicomCustomerGap;
use App\Models\PiiAccessLog;
use App\Services\Naicom\CustomerPolicies;
use App\Support\PiiMasker;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Throwable;

/** Customers NAICOM would reject. All roles can view; PII is masked until revealed (logged). */
class NaicomCustomerGapResource extends Resource
{
    protected static ?string $model = NaicomCustomerGap::class;

    protected static ?string $navigationLabel = 'Needs customer data';

    protected static ?string $modelLabel = 'customer';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserPlus;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false; // data is corrected in Odoo, then the queue is refreshed
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('policies', 'desc')
            ->columns([
                TextColumn::make('partner_id')->label('Odoo ID')->searchable(),
                TextColumn::make('name')->formatStateUsing(fn ($state) => PiiMasker::mask($state))->placeholder('—'),
                TextColumn::make('phone')->formatStateUsing(fn ($state) => PiiMasker::mask($state))->placeholder('—'),
                TextColumn::make('client_type')->label('Type')->formatStateUsing(fn ($state) => $state === 'C' ? 'Corporate' : 'Individual'),
                TextColumn::make('missing')->label('Needed')->badge()->state(fn (NaicomCustomerGap $r) => $r->missingLabels()),
                TextColumn::make('classes')->label('Classes')->state(fn (NaicomCustomerGap $r) => $r->classList())->badge()->color('gray'),
                TextColumn::make('policies')->sortable(),
                TextColumn::make('vehicles')->sortable(),
                TextColumn::make('next_expiry')->label('Next expiry')->date()->sortable()->placeholder('expired'),
            ])
            ->filters([
                SelectFilter::make('field')->label('Needs')->options(NaicomCustomerGap::FIELDS)
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->where('missing', 'like', "%,{$data['value']},%") : $query),
                SelectFilter::make('class')->label('Product class')
                    ->options(fn () => NaicomCustomerGap::query()->distinct()->pluck('classes')
                        ->flatMap(fn ($c) => explode(',', $c))->filter()->unique()->sort()->mapWithKeys(fn ($c) => [$c => $c])->all())
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->where('classes', 'like', "%,{$data['value']},%") : $query),
                Filter::make('current')->label('Has unexpired policy')->query(fn (Builder $query) => $query->whereNotNull('next_expiry')),
            ])
            ->recordActions([
                Action::make('policies')
                    ->label('Policies')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->modalHeading(fn (NaicomCustomerGap $record) => "Approved policies, Odoo customer {$record->partner_id}")
                    ->modalWidth(Width::SevenExtraLarge)
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->mountUsing(fn (NaicomCustomerGap $record) => PiiAccessLog::create([
                        'user_id' => auth()->id(), 'action' => 'view_policies', 'partner_id' => $record->partner_id,
                    ]))
                    ->modalContent(function (NaicomCustomerGap $record) {
                        try {
                            $policies = app(CustomerPolicies::class)->approved($record->partner_id);
                        } catch (Throwable $e) {
                            report($e);

                            return view('filament.customer-policies', ['policies' => [], 'failed' => true]);
                        }

                        return view('filament.customer-policies', ['policies' => $policies, 'failed' => false]);
                    }),
                Action::make('reveal')
                    ->icon(Heroicon::OutlinedEye)
                    ->modalHeading('Customer contact')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->mountUsing(fn (NaicomCustomerGap $record) => PiiAccessLog::create([
                        'user_id' => auth()->id(), 'action' => 'reveal', 'partner_id' => $record->partner_id,
                    ]))
                    ->modalContent(fn (NaicomCustomerGap $record) => new HtmlString(
                        '<p>'.e($record->name).'<br>'.e($record->phone ?? 'no phone').'<br>'.e($record->email ?? 'no email').'</p>'
                    )),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListNaicomCustomerGaps::route('/')];
    }
}
