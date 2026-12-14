<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Resources\NaicomCustomerGaps\Pages\ListNaicomCustomerGaps;
use App\Models\NaicomCodeMap;
use App\Models\NaicomCustomerGap;
use App\Models\PiiAccessLog;
use App\Models\User;
use App\Services\Naicom\CustomerGapBuilder;
use App\Services\Naicom\CustomerPolicies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class NaicomCustomerGapTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(Role $r): User
    {
        $u = User::factory()->create();
        $u->role = $r;
        $u->save();

        return $u;
    }

    private function build(): void
    {
        NaicomCodeMap::create(['list' => 'NIGERIAN_STATES', 'local_value' => 'LAG', 'naicom_value' => 'LAG']);
        $complete = ['id' => 1, 'name' => 'Full Person', 'firstname' => 'Full', 'lastname' => 'Person', 'is_company' => false,
            'gender' => 'male', 'dob' => '1990-01-01', 'x_national_Id_number' => '12345678901', 'phone' => '08031234567',
            'state_code' => 'LAG', 'vehicles' => 1, 'policies' => 2, 'classes' => 'Fire,Motor', 'next_expiry' => null];
        app(CustomerGapBuilder::class)->rebuild([
            (object) $complete,
            (object) (['id' => 2, 'name' => 'Zed Quux', 'firstname' => 'Zed', 'lastname' => 'Quux', 'x_national_Id_number' => null, 'vehicles' => 3] + $complete),
        ]);
    }

    public function test_only_customers_with_gaps_are_queued_and_rebuild_replaces(): void
    {
        $this->build();
        $this->assertSame([2], NaicomCustomerGap::pluck('partner_id')->all());
        $this->assertSame(['NIN'], NaicomCustomerGap::first()->missingLabels());

        app(CustomerGapBuilder::class)->rebuild([]);
        $this->assertSame(0, NaicomCustomerGap::count());
    }

    public function test_every_role_sees_a_masked_list_and_reveal_is_logged(): void
    {
        $this->build();
        foreach (Role::cases() as $r) {
            $this->actingAs($this->userWith($r))->get('/admin/naicom-customer-gaps')->assertOk()->assertDontSee('Zed Quux');
        }

        Livewire::test(ListNaicomCustomerGaps::class)->mountTableAction('reveal', NaicomCustomerGap::first());
        $this->assertSame(['reveal'], PiiAccessLog::pluck('action')->all());
    }

    public function test_export_is_limited_to_operations_and_it_and_logged(): void
    {
        $this->build();
        $this->actingAs($this->userWith(Role::Compliance));
        Livewire::test(ListNaicomCustomerGaps::class)->assertActionHidden('export');

        $this->actingAs($this->userWith(Role::Operations));
        Livewire::test(ListNaicomCustomerGaps::class)->callAction('export')->assertFileDownloaded();
        $this->assertSame(1, PiiAccessLog::where('action', 'export')->value('records'));
    }

    public function test_refresh_button_is_limited_and_keeps_the_list_when_odoo_is_unreachable(): void
    {
        $this->build();
        $this->actingAs($this->userWith(Role::Audit));
        Livewire::test(ListNaicomCustomerGaps::class)->assertActionHidden('refresh');

        // An empty SQLite stands in for a broken Odoo, so the test never touches a real database.
        config(['database.connections.Elite' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::purge('Elite');
        $this->actingAs($this->userWith(Role::Operations));
        Livewire::test(ListNaicomCustomerGaps::class)->callAction('refresh')->assertNotified('Refresh failed');
        $this->assertSame(1, NaicomCustomerGap::count());
    }

    public function test_any_role_can_view_a_customers_policies_and_it_is_logged(): void
    {
        $this->build();
        $policy = (object) [
            'policy_no' => 'POL/FIRE/1', 'class' => 'Fire', 'product' => '{"en_US":"Fire and Perils"}', 'date_from' => '2026-01-01',
            'date_to' => '2026-12-31', 'currency' => 'NGN', 'premium' => 1500, 'vehicles' => 0,
        ];
        $this->mock(CustomerPolicies::class)->shouldReceive('approved')->atLeast()->once()->with(2)->andReturn([$policy]);
        $html = view('filament.customer-policies', ['policies' => [$policy], 'failed' => false])->render();
        foreach (['POL/FIRE/1', 'Fire and Perils', '1,500.00'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->actingAs($this->userWith(Role::Audit));

        Livewire::test(ListNaicomCustomerGaps::class)
            ->mountTableAction('policies', NaicomCustomerGap::first());
        $this->assertSame(['view_policies'], PiiAccessLog::pluck('action')->all());
    }

    public function test_classes_are_stored_for_filtering(): void
    {
        $this->build();
        $this->assertSame(['Fire', 'Motor'], NaicomCustomerGap::first()->classList());
        Livewire::test(ListNaicomCustomerGaps::class);
        $this->actingAs($this->userWith(Role::It));
        Livewire::test(ListNaicomCustomerGaps::class)
            ->filterTable('class', 'Fire')->assertCanSeeTableRecords(NaicomCustomerGap::all())
            ->filterTable('class', 'Marine')->assertCanNotSeeTableRecords(NaicomCustomerGap::all());
    }

    public function test_csv_cells_cannot_start_a_formula(): void
    {
        $this->assertSame("'=1+1", ListNaicomCustomerGaps::safeCell('=1+1'));
        $this->assertSame('Ada', ListNaicomCustomerGaps::safeCell('Ada'));
    }
}
