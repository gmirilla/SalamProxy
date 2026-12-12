<?php

namespace App\Services\Naicom\Mapping;

/**
 * Maps an Elite res_partner row to NAICOM's client shape. Pure: no I/O.
 * Code-list values (gender, state, clientType) are provisional until the
 * NAICOM code lists are mapped; see docs/naicom-sync-plan.md.
 */
class ClientMapper
{
    public static function normalizePhone(?string $raw): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $raw);
        if ($d === '') {
            return null;
        }
        if (str_starts_with($d, '234') && strlen($d) === 13) {
            $d = '0'.substr($d, 3);
        } elseif (strlen($d) === 10 && $d[0] !== '0') {
            $d = '0'.$d;
        }

        return $d;
    }

    /** @param object|array $p partner row */
    public function map(object|array $p): array
    {
        $p = (object) $p;
        $corporate = (bool) ($p->is_company ?? false);
        $clean = fn ($v) => ($v = trim((string) $v)) === '' ? null : $v;
        $first = $clean($p->firstname ?? null);
        $last = $clean($p->lastname ?? null);
        $name = $clean($p->name ?? null);
        $gender = strtolower((string) ($p->gender ?? ''));

        return [
            'clientType' => $corporate ? 'C' : 'I',
            'firstName' => $corporate ? null : $first,
            'surname' => $corporate ? null : $last,
            'fullName' => $name ?? trim("$first $last"),
            'gender' => in_array($gender, ['male', 'female'], true) ? strtoupper($gender) : null,
            'birthday' => $corporate ? null : ($clean($p->dob ?? null)),
            'nin' => $clean($p->x_national_Id_number ?? null),
            'bvn' => $clean($p->bvn ?? null),
            'cacRegNo' => $clean($p->x_cac ?? null),
            'clientEmail' => $clean($p->email ?? null),
            'clientPhoneNo' => self::normalizePhone($p->phone ?? $p->mobile ?? null),
            // Need NAICOM code lists (NIGERIAN_STATES, SECTOR) - not mapped yet, so preflight blocks until they are.
            'addressState' => null,
            'sector' => null,
            'primaryCompany' => config('naicom.company_code'),
        ];
    }
}
