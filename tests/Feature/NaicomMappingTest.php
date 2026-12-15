<?php

namespace Tests\Feature;

use App\Enums\MappingStatus;
use App\Enums\Role;
use App\Models\NaicomCodeMap;
use App\Models\NaicomMappingProfile;
use App\Models\User;
use App\Services\Naicom\Mapping\ClientMapper;
use App\Services\Naicom\Mapping\DefaultClientMapping;
use App\Services\Naicom\Mapping\MappingEngine;
use App\Services\Naicom\Mapping\MappingWorkflow;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NaicomMappingTest extends TestCase
{
    use RefreshDatabase;

    private function user(Role $r): User
    {
        $u = User::factory()->create();
        $u->role = $r;
        $u->save();

        return $u;
    }

    private function row(array $o = []): object
    {
        return (object) ($o + ['name' => ' Ada Obi ', 'firstname' => 'Ada', 'lastname' => 'Obi', 'is_company' => false, 'gender' => 'Female',
            'dob' => '1990-05-04', 'x_national_Id_number' => '12345678901', 'phone' => '+234 803 123 4567', 'state_code' => 'LAG']);
    }

    public function test_default_mapping_gives_the_expected_client(): void
    {
        config(['naicom.company_code' => 'C01']);
        NaicomCodeMap::create(['list' => 'NIGERIAN_STATES', 'local_value' => 'LAG', 'naicom_value' => 'LAG']);

        $c = (new MappingEngine)->apply(DefaultClientMapping::rows(), $this->row());

        $this->assertSame(['I', 'Ada', 'Obi', 'Ada Obi', 'FEMALE', '1990-05-04', '12345678901', '08031234567', 'LAG', 'C01'],
            [$c['clientType'], $c['firstName'], $c['surname'], $c['fullName'], $c['gender'], $c['birthday'], $c['nin'], $c['clientPhoneNo'], $c['addressState'], $c['primaryCompany']]);
        $this->assertNull($c['sector']);
    }

    public function test_applies_to_hides_individual_fields_for_companies(): void
    {
        $c = (new MappingEngine)->apply(DefaultClientMapping::rows(), $this->row(['is_company' => true, 'x_cac' => 'RC123']));

        $this->assertSame('C', $c['clientType']);
        $this->assertNull($c['firstName']);
        $this->assertNull($c['birthday']);
        $this->assertSame('RC123', $c['cacRegNo']);
    }

    public function test_phone_falls_back_to_mobile_and_a_fixed_value_can_replace_a_field(): void
    {
        $rows = array_map(fn ($r) => $r['api_field'] === 'sector' ? DefaultClientMapping::row('sector', 'constant', ['constant' => 'S9']) : $r, DefaultClientMapping::rows());
        $c = (new MappingEngine)->apply($rows, $this->row(['phone' => '  ', 'mobile' => '08099999999']));

        $this->assertSame('08099999999', $c['clientPhoneNo']);
        $this->assertSame('S9', $c['sector']);
    }

    public function test_validation_rejects_anything_outside_the_catalogue(): void
    {
        $engine = new MappingEngine;
        $bad = DefaultClientMapping::rows();
        $bad[1] = DefaultClientMapping::row('firstName', 'elite', ['key' => 'res_users.password']);
        $bad[2] = DefaultClientMapping::row('surname', 'elite', ['key' => 'partner.lastname', 'rule' => 'run_this']);
        $bad[3] = DefaultClientMapping::row('fullName', 'config', ['key' => 'database.connections.Elite.password']);

        $errors = implode(' | ', $engine->validate($bad)['errors']);
        $this->assertStringContainsString('Elite field not allowed', $errors);
        $this->assertStringContainsString('unknown rule', $errors);
        $this->assertStringContainsString('setting not allowed', $errors);
        $this->assertSame([], $engine->validate(DefaultClientMapping::rows())['errors']);
    }

    public function test_unmapped_required_fields_are_warnings_not_errors(): void
    {
        $r = (new MappingEngine)->validate(DefaultClientMapping::rows());
        $this->assertSame([], $r['errors']);
        $this->assertNotEmpty(array_filter($r['warnings'], fn ($w) => str_contains($w, 'Sector')));
    }

    public function test_approved_mapping_changes_what_the_client_mapper_returns(): void
    {
        $wf = app(MappingWorkflow::class);
        $it = $this->user(Role::It);
        $comp = $this->user(Role::Compliance);

        $this->assertSame(1, NaicomMappingProfile::active()->version);
        $draft = $wf->newDraft($it);
        $def = array_map(fn ($r) => $r['api_field'] === 'sector' ? DefaultClientMapping::row('sector', 'constant', ['constant' => 'S9']) : $r, $draft->definition);

        $wf->save($draft, $def, $it);
        $this->assertNull((new ClientMapper)->map($this->row())['sector'], 'a draft changes nothing');
        $wf->submit($draft, $it);
        $this->assertNull((new ClientMapper)->map($this->row())['sector'], 'a pending mapping changes nothing');
        $wf->approve($draft, $comp, 'ok');

        $this->assertSame('S9', (new ClientMapper)->map($this->row())['sector']);
        $this->assertSame([2, MappingStatus::Active], [$draft->fresh()->version, $draft->fresh()->status]);
        $this->assertSame(MappingStatus::Retired, NaicomMappingProfile::where('version', 1)->first()->status);
        $this->assertSame(['created', 'edited', 'submitted', 'approved'], $draft->events()->pluck('event')->all());
    }

    public function test_only_it_edits_only_compliance_approves_and_not_their_own(): void
    {
        $wf = app(MappingWorkflow::class);
        $it = $this->user(Role::It);

        foreach ([Role::Operations, Role::Audit, Role::Compliance] as $r) {
            try {
                $wf->newDraft($this->user($r));
                $this->fail("$r->value must not edit");
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }

        $draft = $wf->newDraft($it);
        $wf->submit($draft, $it);
        foreach ([$it, $this->user(Role::Operations)] as $u) {
            try {
                $wf->approve($draft, $u);
                $this->fail('must not approve');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }

        // Compliance who also submitted: make a draft submitted by a second user holding the compliance role.
        $draft->update(['submitted_by' => ($c = $this->user(Role::Compliance))->id]);
        $this->expectException(AuthorizationException::class);
        $wf->approve($draft, $c);
    }

    public function test_rejection_returns_it_to_draft_with_a_reason_and_one_draft_at_a_time(): void
    {
        $wf = app(MappingWorkflow::class);
        $it = $this->user(Role::It);
        $comp = $this->user(Role::Compliance);
        $draft = $wf->newDraft($it);

        try {
            $wf->newDraft($it);
            $this->fail('second draft');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }

        $wf->submit($draft, $it);
        try {
            $wf->reject($draft, $comp, ' ');
            $this->fail('reason required');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }
        $wf->reject($draft, $comp, 'NIN rule missing');

        $this->assertSame(MappingStatus::Draft, $draft->fresh()->status);
        $this->assertSame('NIN rule missing', $draft->fresh()->note);
        $this->assertSame(1, NaicomMappingProfile::active()->version);
    }

    public function test_submit_is_blocked_by_errors(): void
    {
        $wf = app(MappingWorkflow::class);
        $it = $this->user(Role::It);
        $draft = $wf->newDraft($it);
        $wf->save($draft, [DefaultClientMapping::row('firstName', 'elite', ['key' => 'partner.password'])], $it);

        $this->expectException(DomainException::class);
        $wf->submit($draft, $it);
    }
}
