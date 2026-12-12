<?php

namespace App\Services\Naicom\Codes;

use App\Models\NaicomCodeMap;
use Illuminate\Support\Facades\DB;

/**
 * Builds Elite -> NAICOM mappings where the match is unambiguous; everything else is stored with a
 * null NAICOM code for a person to resolve. Never overwrites an existing row (manual edits win).
 */
class CodeMatcher
{
    private const STATE_ALIASES = [
        'abuja' => 'FCT', 'fct' => 'FCT', 'federalcapitalterritory' => 'FCT',
        'borno' => 'BOR', 'jos' => 'PLA', // Jos is the capital of Plateau, entered as a state in Elite
    ];

    public static function normalise(?string $s): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower((string) $s));
    }

    /** Product code -> usage, taken from the product names. NAICOM's usage codes are still to be confirmed. */
    public const USAGE_BY_PRODUCT = [
        '010101' => 'PRIVATE', '010102' => 'PRIVATE', '010401' => 'PRIVATE', '010402' => 'PRIVATE',
        '010201' => 'COMMERCIAL', '010202' => 'COMMERCIAL', '010403' => 'COMMERCIAL', '010404' => 'COMMERCIAL',
        '010501' => 'COMMERCIAL', '010502' => 'COMMERCIAL',
    ];

    public function usage(): void
    {
        foreach (self::USAGE_BY_PRODUCT as $product => $usage) {
            $this->add('VEHICLE_USAGE', (string) $product, $usage, 'Product '.$product, 'Derived from product code; code provisional');
        }
    }

    /** @param iterable<object{code:string,name:string}> $states Elite states */
    public function states(iterable $states): array
    {
        $byName = DB::table('naicom_codes')->where('list', 'NIGERIAN_STATES')->get()
            ->filter(fn ($r) => $r->parent_code === 'NGA')
            ->mapWithKeys(fn ($r) => [self::normalise($r->name) => $r->code]);
        $result = ['matched' => 0, 'unresolved' => 0];
        foreach ($states as $s) {
            $n = self::normalise($s->name);
            $code = $byName[$n] ?? self::STATE_ALIASES[$n] ?? null;
            $result[$code ? 'matched' : 'unresolved']++;
            $this->add('NIGERIAN_STATES', (string) $s->code, $code, (string) $s->name);
        }

        return $result;
    }

    /** @param array<string,int> $brands Elite brand text => number of risks */
    public function brands(array $brands): array
    {
        $byName = DB::table('naicom_codes')->where('list', 'VEHICLE_BRAND')->get()
            ->mapWithKeys(fn ($r) => [self::normalise($r->name) => $r->code]);
        $merged = [];
        foreach ($brands as $text => $n) {
            $key = self::normalise((string) $text);
            if ($key === '') {
                continue;
            }
            $merged[$key]['label'] ??= trim((string) $text);
            $merged[$key]['n'] = ($merged[$key]['n'] ?? 0) + $n;
        }
        $result = ['matched' => 0, 'unresolved' => 0];
        foreach ($merged as $key => $m) {
            $code = $byName[$key] ?? null;
            $result[$code ? 'matched' : 'unresolved'] += $m['n'];
            $this->add('VEHICLE_BRAND', mb_substr((string) $key, 0, 120), $code, mb_substr($m['label'], 0, 255), $m['n'].' motor risks');
        }

        return $result; // counts are motor risks, not distinct texts
    }

    private function add(string $list, string $local, ?string $naicom, string $label, ?string $notes = null): void
    {
        NaicomCodeMap::firstOrCreate(
            ['list' => $list, 'local_value' => $local],
            ['naicom_value' => $naicom, 'local_label' => $label, 'notes' => $notes]
        );
    }
}
