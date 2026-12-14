<?php

namespace Tests\Feature;

use App\Models\NaicomCodeMap;
use App\Services\Naicom\Codes\CodeMatcher;
use App\Services\Naicom\Mapping\MotorPolicyMapper;
use Database\Seeders\NaicomUatProductMapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NaicomMotorMapperTest extends TestCase
{
    use RefreshDatabase;

    private function run_map(array $risk = [], array $policy = []): array
    {
        config(['naicom.company_code' => 'C01']);
        $this->seed(NaicomUatProductMapSeeder::class);
        app(CodeMatcher::class)->usage();
        foreach (['BENEFIT' => ['5', 'MTP'], 'COVER_SCOPE' => ['010101', 'TP'], 'PREMIUM_FREQUENCY' => ['010101', '7']] as $list => [$local, $naicom]) {
            NaicomCodeMap::create(['list' => $list, 'local_value' => $local, 'naicom_value' => $naicom]);
        }
        NaicomCodeMap::create(['list' => 'NIGERIAN_STATES', 'local_value' => 'LAG', 'naicom_value' => 'LAG']);
        NaicomCodeMap::create(['list' => 'VEHICLE_BRAND', 'local_value' => 'toyota', 'naicom_value' => '1']);
        DB::table('naicom_codes')->insert(['list' => 'VEHICLE_MAKE', 'code' => '77', 'name' => 'Corolla', 'parent_code' => '1']);

        return app(MotorPolicyMapper::class)->map(
            (object) ($policy + ['policy_no' => 'P1', 'product_code' => '010101', 'date_from' => '2026-01-01', 'date_to' => '2026-12-31',
                'create_date' => '2026-01-01 10:00:00', 'business_type' => 'direct', 'referral_partner' => null, 'currency' => 'NGN']),
            (object) ($risk + ['name' => '[ABC 123 DE]', 'chassis_no' => 'VIN1', 'year_of_make' => '2015', 'make' => 'TOYOTA', 'model' => 'corolla',
                'type_name' => 'Car', 'color_name' => null, 'total_si_currency' => 3000000, 'total_premium_currency' => 15000]),
            (object) ['name' => 'A B', 'firstname' => 'A', 'lastname' => 'B', 'is_company' => false, 'gender' => 'male', 'dob' => '1990-01-01',
                'x_national_Id_number' => '12345678901', 'phone' => '08031234567', 'state_code' => 'LAG'],
            [(object) ['cover_id' => 5, 'cover_name' => 'Third party', 'si_lc' => 3000000, 'premium_lc' => 15000]],
        );
    }

    public function test_complete_vehicle_has_no_errors(): void
    {
        ['payload' => $p, 'issues' => $issues] = $this->run_map();

        $this->assertSame([], array_values(array_filter($issues, fn ($i) => $i['severity'] === 'error')));
        $this->assertSame('ABC123DE', $p['assetMotor']['vehicleRedgNo']);
        $this->assertSame(['1', '77', 'PRIVATE'], [$p['assetMotor']['vehicleBrand'], $p['assetMotor']['vehicleMake'], $p['assetMotor']['vehicleUsage']]);
        $this->assertSame('PR418', $p['policy']['productCode']);
        $this->assertSame('LAG', $p['client']['addressState']);
        $this->assertSame('2026-12-31T00:00:00Z', $p['policy']['coverEndOn']);
        $this->assertArrayNotHasKey('vehicleValue', $p['assetMotor'], 'third party sum insured is not a vehicle value');
        $this->assertSame(['D', 'A', '7'], [$p['policy']['intermediaryType'], $p['policy']['policyStatus'], $p['policy']['premiumFrequency']]);
        $this->assertSame('TP', $p['policyMotor']['coverScope']);
        $this->assertSame('MTP', $p['policyBenefitList'][0]['benefitCode']);
    }

    public function test_gaps_are_reported_not_guessed(): void
    {
        ['payload' => $p, 'issues' => $issues] = $this->run_map(
            ['make' => 'Howo', 'name' => '[LVBV4PBB1NE000001]'],
            ['business_type' => 'broker', 'product_code' => '999999']
        );
        $fields = array_column(array_filter($issues, fn ($i) => $i['severity'] === 'error'), 'field');

        foreach (['policy.productCode', 'assetMotor.vehicleBrand', 'assetMotor.vehicleMake', 'assetMotor.vehicleRedgNo',
            'assetMotor.vehicleUsage', 'policy.intermediaryCode'] as $f) {
            $this->assertContains($f, $fields);
        }
        $this->assertArrayNotHasKey('vehicleBrand', $p['assetMotor']);
    }
}
