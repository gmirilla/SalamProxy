<?php

namespace App\Services\Naicom\Preflight;

/**
 * Checks a mapped client before anything is sent to NAICOM.
 * Rules come from the NAICOM collection (createClient):
 *  - always: addressState, clientType, primaryCompany
 *  - individual (I): birthday, firstName, surname, gender, nin
 *  - corporate (C): cacRegNo, sector
 *
 * @return list<array{field:string,code:string,severity:string}>
 */
class ClientPreflight
{
    public function check(array $c): array
    {
        $issues = [];
        $err = function (string $field, string $code) use (&$issues) {
            $issues[] = ['field' => $field, 'code' => $code, 'severity' => 'error'];
        };
        $missing = fn (string $f) => blank($c[$f] ?? null);

        $type = $c['clientType'] ?? null;
        if (! in_array($type, ['I', 'C'], true)) {
            $err('clientType', 'invalid');
        }
        foreach (['addressState', 'primaryCompany'] as $f) {
            $missing($f) && $err($f, 'missing');
        }

        if ($type === 'I') {
            foreach (['firstName', 'surname', 'birthday', 'gender', 'nin'] as $f) {
                $missing($f) && $err($f, 'missing');
            }
        } elseif ($type === 'C') {
            foreach (['cacRegNo', 'sector'] as $f) {
                $missing($f) && $err($f, 'missing');
            }
        }

        if (! $missing('nin') && ! preg_match('/^\d{11}$/', $c['nin'])) {
            $err('nin', 'invalid');
        }
        if (! $missing('bvn') && ! preg_match('/^\d{11}$/', $c['bvn'])) {
            $err('bvn', 'invalid');
        }
        if (! $missing('clientPhoneNo') && ! preg_match('/^0\d{10}$/', $c['clientPhoneNo'])) {
            $err('clientPhoneNo', 'invalid');
        }
        if (! $missing('clientEmail') && ! filter_var($c['clientEmail'], FILTER_VALIDATE_EMAIL)) {
            $err('clientEmail', 'invalid');
        }

        return $issues;
    }

    public function hasErrors(array $issues): bool
    {
        return (bool) array_filter($issues, fn ($i) => $i['severity'] === 'error');
    }
}
