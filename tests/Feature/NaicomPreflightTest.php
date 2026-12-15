<?php

namespace Tests\Feature;

use App\Services\Naicom\Mapping\ClientMapper;
use App\Services\Naicom\Mapping\DefaultClientMapping;
use App\Services\Naicom\Preflight\ClientPreflight;
use Tests\TestCase;

class NaicomPreflightTest extends TestCase
{
    private function individual(array $o = []): array
    {
        return $o + ['clientType' => 'I', 'firstName' => 'A', 'surname' => 'B', 'birthday' => '1990-01-01',
            'gender' => 'MALE', 'nin' => '12345678901', 'addressState' => 'LA', 'primaryCompany' => 'X1',
            'clientPhoneNo' => '08031234567', 'clientEmail' => 'a@b.ng'];
    }

    public function test_phone_normalisation(): void
    {
        $this->assertSame('08031234567', ClientMapper::normalizePhone('+234 803 123 4567'));
        $this->assertSame('08031234567', ClientMapper::normalizePhone('8031234567'));
        $this->assertSame('08031234567', ClientMapper::normalizePhone('0803-123-4567'));
        $this->assertNull(ClientMapper::normalizePhone(''));
    }

    public function test_mapping_uses_naicom_client_type_codes(): void
    {
        $m = new ClientMapper(DefaultClientMapping::rows());
        $this->assertSame('I', $m->map((object) ['name' => 'A B', 'is_company' => false, 'gender' => 'male'])['clientType']);
        $this->assertSame('C', $m->map((object) ['name' => 'Acme', 'is_company' => true])['clientType']);
    }

    public function test_complete_individual_passes(): void
    {
        $pre = new ClientPreflight;
        $this->assertSame([], $pre->check($this->individual()));
    }

    public function test_required_individual_fields_block(): void
    {
        $pre = new ClientPreflight;
        foreach (['firstName', 'surname', 'birthday', 'gender', 'nin', 'addressState', 'primaryCompany'] as $f) {
            $issues = $pre->check($this->individual([$f => null]));
            $this->assertTrue($pre->hasErrors($issues), "$f should block");
            $this->assertContains($f, array_column($issues, 'field'));
        }
    }

    public function test_corporate_requires_cac_and_sector(): void
    {
        $pre = new ClientPreflight;
        $fields = array_column($pre->check(['clientType' => 'C', 'addressState' => 'LA', 'primaryCompany' => 'X1']), 'field');
        $this->assertContains('cacRegNo', $fields);
        $this->assertContains('sector', $fields);
    }

    public function test_format_errors(): void
    {
        $pre = new ClientPreflight;
        foreach (['nin' => '123', 'clientPhoneNo' => '12345', 'clientEmail' => 'bad'] as $f => $v) {
            $this->assertContains($f, array_column($pre->check($this->individual([$f => $v])), 'field'));
        }
        $this->assertTrue($pre->hasErrors($pre->check($this->individual(['clientType' => 'X']))));
    }
}
