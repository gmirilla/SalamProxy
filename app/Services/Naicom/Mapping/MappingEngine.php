<?php

namespace App\Services\Naicom\Mapping;

use App\Models\NaicomCodeMap;

/** Turns a mapping definition (list of field rows) plus one Elite row into a NAICOM payload fragment. */
class MappingEngine
{
    public const SOURCES = ['elite' => 'Elite field', 'constant' => 'Fixed value', 'codemap' => 'Code map', 'config' => 'Setting', 'none' => 'Not sent'];

    /** @var array<string,?string> */
    private array $memo = [];

    /** @param list<array<string,mixed>> $rows */
    public function apply(array $rows, object|array $source): array
    {
        $src = (object) $source;
        $out = [];
        foreach ($rows as $row) {
            $out[$row['api_field']] = $this->blankToNull($this->value($row, $src));
        }
        // "applies to" is judged after clientType is known, whatever order the rows are in.
        foreach ($rows as $row) {
            if (! empty($row['applies_to']) && ($out['clientType'] ?? null) !== $row['applies_to']) {
                $out[$row['api_field']] = null;
            }
        }

        return $out;
    }

    private function value(array $row, object $src): mixed
    {
        switch ($row['source'] ?? 'none') {
            case 'constant':
                return $row['constant'] ?? null;
            case 'config':
                return in_array($row['key'] ?? '', array_keys(config('naicom_fields.client.config_values')), true) ? config($row['key']) : null;
            case 'elite':
                return MappingRules::apply($row['rule'] ?? null, $this->read($row, $src));
            case 'codemap':
                $raw = trim((string) $this->read($row, $src));

                return $raw === '' ? null : $this->lookup((string) ($row['list'] ?? ''), $raw);
            default:
                return null;
        }
    }

    private function read(array $row, object $src): mixed
    {
        $get = fn (?string $key) => $key ? ($src->{preg_replace('/^partner\./', '', $key)} ?? null) : null;
        $v = $get($row['key'] ?? null);

        return $this->blankToNull($v) === null ? $get($row['fallback_key'] ?? null) : $v;
    }

    private function lookup(string $list, string $local): ?string
    {
        return $this->memo["$list|$local"] ??= NaicomCodeMap::lookup($list, $local);
    }

    private function blankToNull(mixed $v): mixed
    {
        return is_string($v) && trim($v) === '' ? null : $v;
    }

    /**
     * @param  list<array<string,mixed>>  $rows
     * @return array{errors: list<string>, warnings: list<string>}
     */
    public function validate(array $rows, string $type = 'client'): array
    {
        $cfg = config("naicom_fields.$type");
        $errors = $warnings = [];
        $seen = [];
        foreach ($rows as $row) {
            $f = $row['api_field'] ?? '';
            if (! isset($cfg['api_fields'][$f])) {
                $errors[] = "Unknown NAICOM field: $f";

                continue;
            }
            $seen[$f] = $row;
            $source = $row['source'] ?? 'none';
            if (! isset(self::SOURCES[$source])) {
                $errors[] = "$f: unknown source";
            }
            foreach (['key', 'fallback_key'] as $k) {
                if (($source === 'elite' || $source === 'codemap') && ! empty($row[$k]) && ! isset($cfg['elite_fields'][$row[$k]])) {
                    $errors[] = "$f: Elite field not allowed ({$row[$k]})";
                }
            }
            if (in_array($source, ['elite', 'codemap'], true) && empty($row['key'])) {
                $errors[] = "$f: choose an Elite field";
            }
            if ($source === 'config' && ! isset($cfg['config_values'][$row['key'] ?? ''])) {
                $errors[] = "$f: setting not allowed";
            }
            if ($source === 'constant' && blank($row['constant'] ?? null)) {
                $errors[] = "$f: enter the fixed value";
            }
            if ($source === 'codemap' && ! array_key_exists($row['list'] ?? '', \App\Filament\Resources\NaicomCodeMaps\NaicomCodeMapResource::LISTS)) {
                $errors[] = "$f: choose a code map list";
            }
            if (! MappingRules::exists($row['rule'] ?? null)) {
                $errors[] = "$f: unknown rule";
            }
            if (! in_array($row['applies_to'] ?? null, [null, '', 'I', 'C'], true)) {
                $errors[] = "$f: bad 'applies to'";
            }
        }
        foreach ($cfg['api_fields'] as $f => $meta) {
            if (! isset($seen[$f])) {
                $errors[] = "Missing row for $f";
            } elseif ($meta['required'] && ($seen[$f]['source'] ?? 'none') === 'none') {
                $who = ['always' => 'every client', 'I' => 'individual clients', 'C' => 'corporate clients'][$meta['required']];
                $warnings[] = "{$meta['label']} is required for $who but is not mapped";
            }
        }

        return compact('errors', 'warnings');
    }
}
