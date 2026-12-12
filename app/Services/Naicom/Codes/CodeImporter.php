<?php

namespace App\Services\Naicom\Codes;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader;

/** Loads NAICOM's published code lists into `naicom_codes`. Each list is replaced as a whole. */
class CodeImporter
{
    /** sheet name => [list, code column (null = prefix of name), name column, parent column] */
    private const SHEETS = [
        'COUNTRIES' => ['NATIONALITY', null, 0, null],
        'STATE CODES' => ['NIGERIAN_STATES', null, 1, 2],
        'TOWN CODES' => ['TOWN', null, 1, 4],
        'VEHICLE BRANDS' => ['VEHICLE_BRAND', 0, 1, null],
        'VEHICLE MAKE' => ['VEHICLE_MAKE', 0, 1, 2],
        'VEHICLE MODELS' => ['VEHICLE_MODEL', 0, 1, 2],
    ];

    /** @return array<string,int> rows imported per list */
    public function importWorkbook(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);
        $counts = [];
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                [$list, $codeCol, $nameCol, $parentCol] = self::SHEETS[strtoupper(trim($sheet->getName()))] ?? [null, null, null, null];
                if ($list === null) {
                    continue;
                }
                $rows = [];
                $header = true;
                foreach ($sheet->getRowIterator() as $row) {
                    if ($header) {
                        $header = false;

                        continue;
                    }
                    $v = array_map(fn ($c) => $c instanceof DateTimeInterface ? '' : trim((string) $c), $row->toArray());
                    $name = $v[$nameCol] ?? '';
                    // State/town/country codes are the text before " - " (the sheet's CODE column is a formula).
                    [$code, $label] = $codeCol === null
                        ? array_pad(array_map('trim', explode(' - ', $name, 2)), 2, '')
                        : [$v[$codeCol] ?? '', $name];
                    if ($code === '' || $label === '' || $label === 'NEW ONE') {
                        continue; // blank, junk, or a name Excel turned into a date
                    }
                    $parent = $parentCol === null ? null : ($v[$parentCol] ?? null);
                    $rows[] = ['list' => $list, 'code' => $code, 'name' => mb_substr($label, 0, 255), 'parent_code' => $parent ?: null];
                }
                $counts[$list] = $this->replace($list, $rows);
            }
        } finally {
            $reader->close();
        }

        return $counts;
    }

    /** CSV with header "Currency Code,Description". */
    public function importCurrencies(string $path): int
    {
        $h = fopen($path, 'r');
        fgetcsv($h, escape: '');
        $rows = [];
        while (($r = fgetcsv($h, escape: '')) !== false) {
            if (trim((string) ($r[0] ?? '')) !== '') {
                $rows[] = ['list' => 'CURRENCY', 'code' => trim($r[0]), 'name' => trim($r[1] ?? $r[0]), 'parent_code' => null];
            }
        }
        fclose($h);

        return $this->replace('CURRENCY', $rows);
    }

    private function replace(string $list, array $rows): int
    {
        DB::transaction(function () use ($list, $rows) {
            DB::table('naicom_codes')->where('list', $list)->delete();
            foreach (array_chunk($rows, 1000) as $chunk) {
                DB::table('naicom_codes')->insert($chunk);
            }
        });

        return count($rows);
    }
}
