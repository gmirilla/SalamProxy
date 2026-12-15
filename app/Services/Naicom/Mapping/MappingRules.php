<?php

namespace App\Services\Naicom\Mapping;

/** The only transformations the mapping screen can apply. Add a rule here to offer a new one. */
class MappingRules
{
    /** @return array<string,string> name => label */
    public static function options(): array
    {
        return [
            'trim' => 'Trim spaces',
            'upper' => 'Upper case',
            'phone_ng' => 'Nigerian phone, 11 digits',
            'date_iso' => 'Date as YYYY-MM-DD',
            'gender_mf' => 'Male/female to MALE/FEMALE',
            'client_type' => 'Company flag to I / C',
        ];
    }

    public static function exists(?string $rule): bool
    {
        return $rule === null || $rule === '' || array_key_exists($rule, self::options());
    }

    public static function apply(?string $rule, mixed $value): mixed
    {
        return match ($rule) {
            'trim' => is_string($value) ? trim($value) : $value,
            'upper' => is_string($value) ? strtoupper(trim($value)) : $value,
            'phone_ng' => ClientMapper::normalizePhone(is_scalar($value) ? (string) $value : null),
            'date_iso' => $value ? substr((string) ($value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value), 0, 10) : null,
            'gender_mf' => in_array($g = strtolower(trim((string) $value)), ['male', 'female'], true) ? strtoupper($g) : null,
            'client_type' => $value ? 'C' : 'I',
            default => $value,
        };
    }
}
