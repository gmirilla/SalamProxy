<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\NaicomCodeMap;
use App\Models\User;
use Database\Seeders\NaicomUatProductMapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NaicomCodeMapTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(Role $r): User
    {
        $u = User::factory()->create();
        $u->role = $r;
        $u->save();

        return $u;
    }

    public function test_uat_seed_and_lookup(): void
    {
        $this->seed(NaicomUatProductMapSeeder::class);
        $this->assertSame('PR418', NaicomCodeMap::lookup('PRODUCT', '010101'));
        $this->assertSame('PR419', NaicomCodeMap::lookup('PRODUCT', '010102'));
        $this->assertNull(NaicomCodeMap::lookup('PRODUCT', '999999'));
        $this->assertNull(NaicomCodeMap::lookup('PRODUCT', null));
    }

    public function test_everyone_can_view_only_it_can_create(): void
    {
        foreach (Role::cases() as $r) {
            $u = $this->userWith($r);
            $this->actingAs($u)->get('/admin/naicom-code-maps')->assertOk();
            $this->actingAs($u)->get('/admin/naicom-code-maps/create')->assertStatus($r === Role::It ? 200 : 403);
        }
    }
}
