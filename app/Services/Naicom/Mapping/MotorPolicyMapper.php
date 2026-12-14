<?php

namespace App\Services\Naicom\Mapping;

use App\Models\NaicomCodeMap;
use App\Services\Naicom\Codes\CodeMatcher;
use App\Services\Naicom\Preflight\ClientPreflight;
use Illuminate\Support\Facades\DB;

/**
 * One Elite motor risk (vehicle) -> one item of NAICOM's bulk motor `data` array, plus the list of
 * what is missing. "error" = must be fixed; "warning" = code list or rule not yet known.
 * Reads only the app DB (code maps); Elite rows are passed in.
 */
class MotorPolicyMapper
{
    public function __construct(private ClientMapper $clients, private ClientPreflight $preflight) {}

    public static function registration(?string $riskName): ?string
    {
        $r = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $riskName));

        return $r === '' ? null : $r;
    }

    /**
     * @param  object  $policy  policy_no, product_code, date_from, date_to, create_date, business_type, referral_partner, currency
     * @param  object  $risk  name, chassis_no, year_of_make, make, model, type_name, color_name, total_si_currency, total_premium_currency
     * @param  object  $partner  insured res_partner row, plus state_code
     * @param  iterable<object>  $covers  cover_id, cover_name, si_lc, premium_lc
     * @return array{payload: array, issues: list<array{field:string,code:string,severity:string}>}
     */
    public function map(object $policy, object $risk, object $partner, iterable $covers): array
    {
        $issues = [];
        $add = function (string $field, string $code = 'missing', string $severity = 'error') use (&$issues) {
            $issues[] = compact('field', 'code', 'severity');
        };
        $date = fn ($d) => $d ? substr((string) $d, 0, 10).'T00:00:00Z' : null;

        $client = $this->clients->map($partner);
        $client['addressState'] = NaicomCodeMap::lookup('NIGERIAN_STATES', $partner->state_code ?? null);
        $client['addressCountry'] = $client['addressState'] ? 'NGA' : null;
        foreach ($this->preflight->check($client) as $i) {
            $issues[] = ['field' => 'client.'.$i['field'], 'code' => $i['code'], 'severity' => $i['severity']];
        }

        $productCode = NaicomCodeMap::lookup('PRODUCT', $policy->product_code ?? null);
        $productCode || $add('policy.productCode', 'unmapped');

        // Elite "make" is NAICOM "brand"; Elite "model" is NAICOM "make".
        $brandKey = CodeMatcher::normalise($risk->make ?? null);
        $brand = NaicomCodeMap::lookup('VEHICLE_BRAND', $brandKey);
        $brand || $add('assetMotor.vehicleBrand', 'unmapped');
        $make = $brand ? $this->makeCode($brand, $risk->model ?? null) : null;
        $make || $add('assetMotor.vehicleMake', 'unmapped');

        $reg = self::registration($risk->name ?? null);
        // Plates are short; anything long is a chassis number typed into the name field.
        $reg && strlen($reg) <= 10 || $add('assetMotor.vehicleRedgNo', $reg ? 'invalid' : 'missing');
        blank($risk->chassis_no ?? null) && $add('assetMotor.vin');
        blank($policy->policy_no ?? null) && $add('policy.policyNo');
        (empty($policy->date_from) || empty($policy->date_to)) && $add('policy.coverDates');

        $usage = NaicomCodeMap::lookup('VEHICLE_USAGE', $policy->product_code ?? null);
        $usage || $add('assetMotor.vehicleUsage', 'unmapped');
        $type = NaicomCodeMap::lookup('VEHICLE_TYPE', trim((string) ($risk->type_name ?? '')));
        $type || $add('assetMotor.vehicleType', 'code_list_needed', 'warning');
        // UAT rejects the item without these two. Their codes are not published, so they come from code maps.
        $frequency = NaicomCodeMap::lookup('PREMIUM_FREQUENCY', $policy->product_code ?? null);
        $frequency || $add('policy.premiumFrequency', 'unmapped');
        $scope = NaicomCodeMap::lookup('COVER_SCOPE', $policy->product_code ?? null);
        $scope || $add('policyMotor.coverScope', 'unmapped');

        $broker = str_starts_with((string) ($policy->business_type ?? ''), 'broker');
        $intermediary = $broker ? NaicomCodeMap::lookup('INTERMEDIARY', (string) ($policy->referral_partner ?? '')) : null;
        $broker && ! $intermediary && $add('policy.intermediaryCode', 'broker_code_needed');

        $benefits = [];
        foreach ($covers as $c) {
            $code = NaicomCodeMap::lookup('BENEFIT', (string) $c->cover_id);
            $code || $add('policyBenefitList.benefitCode', 'unmapped');
            $benefits[] = [
                'benefitCode' => $code,
                'benefitDescription' => $c->cover_name,
                'benefitPremium' => (float) $c->premium_lc,
                'sumAssured' => (float) $c->si_lc,
                'coverStartOn' => $date($policy->date_from ?? null),
                'coverEndOn' => $date($policy->date_to ?? null),
            ];
        }
        $benefits || $add('policyBenefitList', 'no_covers');

        $premium = (float) ($risk->total_premium_currency ?? 0);
        $sum = (float) ($risk->total_si_currency ?? 0);
        $premium > 0 || $add('policy.totalPeriodicPremium', 'zero');

        $payload = [
            'assetMotor' => [
                'vehicleRedgNo' => $reg,
                'vin' => $risk->chassis_no ?? null,
                'vehicleManufYr' => (int) ($risk->year_of_make ?? 0) ?: null,
                // For third party the sum insured is a liability limit, not the vehicle's value.
                'vehicleValue' => $productCode === 'PR419' && $sum > 0 ? (string) $sum : null,
                'vehicleBrand' => $brand,
                'brandDescription' => $risk->make ?? null,
                'vehicleMake' => $make,
                'makeDescription' => $risk->model ?? null,
                'vehicleType' => $type,
                'typeDescription' => $risk->type_name ?? null,
                'vehicleUsage' => $usage,
                'colourDescription' => $risk->color_name ?? null,
                'ownerName' => $client['fullName'],
            ],
            'client' => $client,
            'policy' => [
                'companyCode' => config('naicom.company_code'),
                'policyNo' => $policy->policy_no ?? null,
                'productCode' => $productCode,
                'currency' => $policy->currency ?? null,
                'premiumFrequency' => $frequency,
                'policyStatus' => 'A', // only approved policies are read; 'A' as seen on UAT records
                'coverStartOn' => $date($policy->date_from ?? null),
                'coverEndOn' => $date($policy->date_to ?? null),
                'createdOn' => $date($policy->create_date ?? null),
                'coInsured' => str_contains((string) ($policy->business_type ?? ''), 'coinsurance'),
                'intermediaryType' => $broker ? 'B' : 'D', // D = direct, as seen on UAT records
                'intermediaryCode' => $intermediary,
                'sumAtRisk' => $sum,
                'totalPeriodicPremium' => $premium,
                'totalPremiumExpectedCurrentYear' => $premium,
            ],
            // NAICOM rejects the item without this block. motorAssetNo = registration is an assumption.
            'policyMotor' => ['motorAssetNo' => $reg, 'coverScope' => $scope],
            'policyBenefitList' => $benefits,
        ];

        return ['payload' => $this->prune($payload), 'issues' => array_values(array_unique($issues, SORT_REGULAR))];
    }

    private function makeCode(string $brand, ?string $model): ?string
    {
        $key = CodeMatcher::normalise($model);
        if ($key === '') {
            return null;
        }
        static $cache = [];
        $cache[$brand] ??= DB::table('naicom_codes')->where('list', 'VEHICLE_MAKE')->where('parent_code', $brand)->get(['code', 'name'])->all();
        foreach ($cache[$brand] as $row) {
            if (CodeMatcher::normalise($row->name) === $key) {
                return $row->code;
            }
        }

        return null;
    }

    private function prune(array $a): array
    {
        foreach ($a as $k => $v) {
            if (is_array($v)) {
                $a[$k] = $this->prune($v);
            } elseif ($v === null || $v === '') {
                unset($a[$k]);
            }
        }

        return $a;
    }
}
