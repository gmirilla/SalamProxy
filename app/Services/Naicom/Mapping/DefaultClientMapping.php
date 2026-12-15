<?php

namespace App\Services\Naicom\Mapping;

/** Version 1: exactly what the code did before the mapping screen existed. */
class DefaultClientMapping
{
    /** @return list<array<string,mixed>> */
    public static function rows(): array
    {
        return [
            self::row('clientType', 'elite', ['key' => 'partner.is_company', 'rule' => 'client_type']),
            self::row('firstName', 'elite', ['key' => 'partner.firstname', 'rule' => 'trim', 'applies_to' => 'I']),
            self::row('surname', 'elite', ['key' => 'partner.lastname', 'rule' => 'trim', 'applies_to' => 'I']),
            self::row('fullName', 'elite', ['key' => 'partner.name', 'rule' => 'trim']),
            self::row('gender', 'elite', ['key' => 'partner.gender', 'rule' => 'gender_mf', 'applies_to' => 'I']),
            self::row('birthday', 'elite', ['key' => 'partner.dob', 'rule' => 'date_iso', 'applies_to' => 'I']),
            self::row('nin', 'elite', ['key' => 'partner.x_national_Id_number', 'rule' => 'trim']),
            self::row('bvn', 'elite', ['key' => 'partner.bvn', 'rule' => 'trim']),
            self::row('cacRegNo', 'elite', ['key' => 'partner.x_cac', 'rule' => 'trim']),
            self::row('clientEmail', 'elite', ['key' => 'partner.email', 'rule' => 'trim']),
            self::row('clientPhoneNo', 'elite', ['key' => 'partner.phone', 'fallback_key' => 'partner.mobile', 'rule' => 'phone_ng']),
            self::row('addressState', 'codemap', ['key' => 'partner.state_code', 'list' => 'NIGERIAN_STATES']),
            self::row('sector', 'none'),
            self::row('primaryCompany', 'config', ['key' => 'naicom.company_code']),
        ];
    }

    public static function row(string $apiField, string $source, array $o = []): array
    {
        return $o + ['api_field' => $apiField, 'source' => $source, 'key' => null, 'fallback_key' => null,
            'rule' => null, 'constant' => null, 'list' => null, 'applies_to' => null];
    }
}
