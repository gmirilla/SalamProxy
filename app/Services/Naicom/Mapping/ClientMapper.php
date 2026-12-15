<?php

namespace App\Services\Naicom\Mapping;

use App\Models\NaicomMappingProfile;

/**
 * Maps an Elite res_partner row to NAICOM's client shape using the ACTIVE mapping profile
 * (edited and approved in the admin panel). Code-list values still come from the code maps.
 */
class ClientMapper
{
    /** @param list<array<string,mixed>>|null $definition null = the active profile, read once */
    public function __construct(private ?array $definition = null, private ?MappingEngine $engine = null)
    {
        $this->engine ??= new MappingEngine;
    }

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

    public function definition(): array
    {
        return $this->definition ??= NaicomMappingProfile::active('client')->definition;
    }

    /** @param object|array $p partner row */
    public function map(object|array $p): array
    {
        return $this->engine->apply($this->definition(), $p);
    }
}
