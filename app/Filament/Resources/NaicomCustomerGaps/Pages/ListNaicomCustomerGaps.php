<?php

namespace App\Filament\Resources\NaicomCustomerGaps\Pages;

use App\Filament\Resources\NaicomCustomerGaps\NaicomCustomerGapResource;
use App\Models\NaicomCustomerGap;
use App\Models\PiiAccessLog;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

class ListNaicomCustomerGaps extends ListRecords
{
    protected static string $resource = NaicomCustomerGapResource::class;

    public function getSubheading(): ?string
    {
        $at = NaicomCustomerGap::query()->max('refreshed_at');

        return $at ? 'Last refreshed from Odoo: '.Carbon::parse($at)->format('d M Y H:i') : 'Not yet refreshed from Odoo.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refresh')
                ->label('Refresh from Odoo')
                ->icon(Heroicon::OutlinedArrowPath)
                ->visible(fn () => (bool) auth()->user()?->canRefreshCustomerData())
                ->authorize(fn () => (bool) auth()->user()?->canRefreshCustomerData())
                ->action(fn () => $this->refreshFromOdoo()),
            // Bulk PII leaves the system here, so only Operations and IT, and it is logged.
            Action::make('export')
                ->label('Export CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->requiresConfirmation()
                ->modalDescription('The file contains customer names and contact details for the rows matching your filters. The download is logged.')
                ->visible(fn () => (bool) auth()->user()?->canExportCustomerData())
                ->authorize(fn () => (bool) auth()->user()?->canExportCustomerData())
                ->action(function () {
                    $query = $this->getFilteredSortedTableQuery();
                    PiiAccessLog::create(['user_id' => auth()->id(), 'action' => 'export', 'records' => (clone $query)->count()]);

                    return response()->streamDownload(function () use ($query) {
                        $out = fopen('php://output', 'w');
                        fputcsv($out, ['Odoo ID', 'Name', 'Phone', 'Email', 'Type', 'Needed', 'Classes', 'Policies', 'Vehicles', 'Next expiry'], escape: '');
                        foreach ($query->lazy() as $r) {
                            fputcsv($out, array_map(self::safeCell(...), [
                                $r->partner_id, $r->name, $r->phone, $r->email, $r->client_type,
                                implode('; ', $r->missingLabels()), implode('; ', $r->classList()), $r->policies, $r->vehicles, $r->next_expiry?->format('Y-m-d'),
                            ]), escape: '');
                        }
                        fclose($out);
                    }, 'customers-needing-data-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
                }),
        ];
    }

    private function refreshFromOdoo(): void
    {
        // One refresh at a time: two clicks must not rebuild the table concurrently.
        $lock = Cache::lock('naicom.refresh-data-gaps', 300);
        if (! $lock->get()) {
            Notification::make()->warning()->title('A refresh is already running')->send();

            return;
        }

        try {
            set_time_limit(180);
            if (Artisan::call('naicom:refresh-data-gaps') !== 0) {
                throw new RuntimeException('Refresh command failed.');
            }
            $this->resetTable();
            Notification::make()->success()->title('Queue refreshed')
                ->body(number_format(NaicomCustomerGap::query()->count()).' customers need data.')->send();
        } catch (Throwable $e) {
            report($e); // details go to the log, not the screen
            Notification::make()->danger()->title('Refresh failed')
                ->body('The existing list is unchanged. Check the connection to Odoo, or ask IT.')->send();
        } finally {
            $lock->release();
        }
    }

    /** Stop spreadsheet programs from running a cell as a formula. */
    public static function safeCell(mixed $v): string
    {
        $v = (string) $v;

        return $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$v : $v;
    }
}
