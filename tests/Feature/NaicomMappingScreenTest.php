<?php

namespace Tests\Feature;

use App\Enums\MappingStatus;
use App\Enums\Role;
use App\Filament\Resources\NaicomMappingProfiles\Pages\EditNaicomMappingProfile;
use App\Filament\Resources\NaicomMappingProfiles\Pages\ListNaicomMappingProfiles;
use App\Filament\Resources\NaicomMappingProfiles\Pages\ViewNaicomMappingProfile;
use App\Models\NaicomMappingProfile;
use App\Models\User;
use App\Services\Naicom\Mapping\MappingWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class NaicomMappingScreenTest extends TestCase
{
    use RefreshDatabase;

    private function user(Role $r): User
    {
        $u = User::factory()->create();
        $u->role = $r;
        $u->save();

        return $u;
    }

    public function test_every_role_can_open_the_list_and_the_active_mapping(): void
    {
        $active = NaicomMappingProfile::active();
        foreach (Role::cases() as $r) {
            $this->actingAs($this->user($r))->get('/admin/naicom-mapping-profiles')->assertOk();
            $this->actingAs($this->user($r))->get("/admin/naicom-mapping-profiles/{$active->id}")->assertOk()->assertSee('Mapping');
        }
    }

    public function test_only_it_can_start_a_draft_and_edit_it(): void
    {
        $this->actingAs($this->user(Role::Operations));
        Livewire::test(ListNaicomMappingProfiles::class)->assertActionHidden('new_draft');

        $it = $this->user(Role::It);
        $this->actingAs($it);
        Livewire::test(ListNaicomMappingProfiles::class)->callAction('new_draft');
        $draft = NaicomMappingProfile::where('status', 'draft')->firstOrFail();

        $this->get("/admin/naicom-mapping-profiles/{$draft->id}/edit")->assertOk();
        $this->actingAs($this->user(Role::Compliance))->get("/admin/naicom-mapping-profiles/{$draft->id}/edit")->assertForbidden();
        $this->actingAs($this->user(Role::Audit))->get("/admin/naicom-mapping-profiles/{$draft->id}/edit")->assertForbidden();
    }

    public function test_saving_the_edit_form_keeps_every_field_and_a_change_sticks(): void
    {
        $this->actingAs($it = $this->user(Role::It));
        $draft = app(MappingWorkflow::class)->newDraft($it);
        $before = count($draft->definition);

        $state = $draft->definition;
        foreach ($state as &$row) {
            if ($row['api_field'] === 'sector') {
                $row = ['api_field' => 'sector', 'source' => 'constant', 'constant' => 'S9'];
            }
        }
        Livewire::test(EditNaicomMappingProfile::class, ['record' => $draft->id])
            ->fillForm(['definition' => $state])->call('save')->assertHasNoFormErrors();

        $saved = collect($draft->fresh()->definition);
        $this->assertCount($before, $saved);
        $this->assertSame('S9', $saved->firstWhere('api_field', 'sector')['constant']);
        $this->assertNotNull($saved->firstWhere('api_field', 'firstName')['api_field']);
    }

    public function test_compliance_sees_approve_only_when_pending_and_it_never_does(): void
    {
        $it = $this->user(Role::It);
        $draft = app(MappingWorkflow::class)->newDraft($it);

        $this->actingAs($comp = $this->user(Role::Compliance));
        Livewire::test(ViewNaicomMappingProfile::class, ['record' => $draft->id])->assertActionHidden('approve')->assertActionHidden('submit');

        app(MappingWorkflow::class)->submit($draft, $it);
        Livewire::test(ViewNaicomMappingProfile::class, ['record' => $draft->id])->assertActionVisible('approve')->assertActionVisible('reject')
            ->callAction('approve', ['note' => 'looks right']);
        $this->assertSame(MappingStatus::Active, $draft->fresh()->status);

        $this->actingAs($it);
        Livewire::test(ViewNaicomMappingProfile::class, ['record' => $draft->id])->assertActionHidden('approve')->assertActionVisible('restore');
    }
}
