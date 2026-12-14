<?php

namespace App\Services\Naicom;

use App\Models\NaicomCodeMap;
use App\Models\NaicomCustomerGap;
use App\Services\Naicom\Mapping\ClientMapper;
use App\Services\Naicom\Preflight\ClientPreflight;

class CustomerGapBuilder
{
    public function __construct(private ClientMapper $mapper, private ClientPreflight $preflight) {}

    /**
     * Replaces the queue with the gaps in $rows.
     *
     * @param  iterable<object>  $rows  insured partner rows, plus state_code, policies, vehicles, classes, next_expiry
     * @return int customers with at least one gap
     */
    public function rebuild(iterable $rows): int
    {
        $states = NaicomCodeMap::query()->where('list', 'NIGERIAN_STATES')->pluck('naicom_value', 'local_value');
        $now = now();
        $gaps = [];
        foreach ($rows as $row) {
            $client = $this->mapper->map($row);
            $client['addressState'] = $states[$row->state_code ?? ''] ?? null;
            $missing = [];
            foreach ($this->preflight->check($client) as $issue) {
                // Only things the customer (or their record) can fix; company code etc. is ours.
                if (isset(NaicomCustomerGap::FIELDS[$issue['field']])) {
                    $missing[$issue['field']] = true;
                }
            }
            if (! $missing) {
                continue;
            }
            $gaps[] = [
                'partner_id' => $row->id,
                'client_type' => $client['clientType'],
                'name' => mb_substr((string) $client['fullName'], 0, 255),
                'phone' => mb_substr((string) ($row->phone ?? $row->mobile ?? ''), 0, 40) ?: null,
                'email' => mb_substr((string) ($row->email ?? ''), 0, 190) ?: null,
                'missing' => ','.implode(',', array_keys($missing)).',',
                'vehicles' => (int) ($row->vehicles ?? 0),
                'policies' => (int) ($row->policies ?? 0),
                'classes' => ','.mb_substr((string) ($row->classes ?? ''), 0, 498).',',
                'next_expiry' => isset($row->next_expiry) ? substr((string) $row->next_expiry, 0, 10) : null,
                'refreshed_at' => $now,
            ];
        }

        NaicomCustomerGap::query()->getConnection()->transaction(function () use ($gaps) {
            NaicomCustomerGap::query()->delete();
            foreach (array_chunk($gaps, 500) as $chunk) {
                NaicomCustomerGap::query()->insert($chunk);
            }
        });

        return count($gaps);
    }
}
