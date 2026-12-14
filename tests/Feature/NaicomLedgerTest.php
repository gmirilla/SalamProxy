<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\SubmissionStatus;
use App\Filament\Resources\NaicomSubmissions\Pages\ListNaicomSubmissions;
use App\Jobs\SubmitToNaicomJob;
use App\Models\NaicomSubmission;
use App\Models\User;
use App\Services\Naicom\SubmissionProcessor;
use App\Support\PiiMasker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class NaicomLedgerTest extends TestCase
{
    use RefreshDatabase;

    private function submission(array $o = []): NaicomSubmission
    {
        return NaicomSubmission::create($o + [
            'type' => 'policy', 'idempotency_key' => uniqid('k'), 'status' => 'failed',
            'method' => 'POST', 'endpoint' => 'v1/client/check-exist',
            'payload' => ['category' => 'NIN', 'value' => '12345678901'],
        ]);
    }

    private function userWith(Role $r): User
    {
        $u = User::factory()->create();
        $u->role = $r;
        $u->save();

        return $u;
    }

    public function test_success_records_identifiers_and_status(): void
    {
        config(['naicom.client_id' => 'id', 'naicom.client_secret' => 's']);
        Cache::flush();
        Http::fake([
            '*/auth/login' => Http::response(['token' => 't']),
            '*/check-exist' => Http::response(['data' => ['regClientPin' => 'PIN1']]),
        ]);

        $s = app(SubmissionProcessor::class)->process($this->submission());

        $this->assertSame(SubmissionStatus::Submitted, $s->status);
        $this->assertSame('PIN1', $s->identifiers()->first()->value);
        $this->assertSame(1, $s->attempts);
    }

    public function test_failure_is_recorded(): void
    {
        config(['naicom.client_id' => 'id', 'naicom.client_secret' => 's']);
        Cache::flush();
        Http::fake([
            '*/auth/login' => Http::response(['token' => 't']),
            '*/check-exist' => Http::response(['message' => 'bad nin'], 400),
        ]);

        $s = app(SubmissionProcessor::class)->process($this->submission(['status' => 'pending']));

        $this->assertSame(SubmissionStatus::Failed, $s->status);
        $this->assertSame('bad nin', $s->error_message);
    }

    public function test_http_200_with_an_error_code_is_a_failure(): void
    {
        config(['naicom.client_id' => 'id', 'naicom.client_secret' => 's']);
        Cache::flush();
        Http::fake([
            '*/auth/login' => Http::response(['token' => 't']),
            '*/check-exist' => Http::response(['code' => '99', 'message' => 'rejected']),
        ]);

        $s = app(SubmissionProcessor::class)->process($this->submission(['status' => 'pending']));

        $this->assertSame(SubmissionStatus::Failed, $s->status);
        $this->assertSame('rejected', $s->error_message);
    }

    public function test_bulk_counts_decide_the_status(): void
    {
        config(['naicom.client_id' => 'id', 'naicom.client_secret' => 's']);
        Cache::flush();
        $bulk = fn (int $ok, int $fail) => Http::response(['totalProcessed' => 1, 'totalSuccess' => $ok, 'totalFail' => $fail]);
        Http::fake([
            '*/auth/login' => Http::response(['token' => 't']),
            '*/check-exist' => Http::sequence()->pushResponse($bulk(1, 0))->pushResponse($bulk(0, 1))->pushResponse($bulk(0, 0)),
        ]);

        foreach ([SubmissionStatus::Submitted, SubmissionStatus::Failed, SubmissionStatus::Unconfirmed] as $expected) {
            $this->assertSame($expected, app(SubmissionProcessor::class)->process($this->submission(['status' => 'pending']))->status);
        }
    }

    public function test_only_operations_and_it_can_retry(): void
    {
        foreach ([Role::Operations, Role::It] as $r) {
            $this->assertTrue($this->userWith($r)->canRetrySubmissions());
        }
        foreach ([Role::Audit, Role::Compliance] as $r) {
            $this->assertFalse($this->userWith($r)->canRetrySubmissions());
        }
    }

    public function test_panel_requires_login_and_lists_for_every_role(): void
    {
        $this->get('/admin/naicom-submissions')->assertRedirect();
        $this->submission();
        foreach (Role::cases() as $r) {
            $this->actingAs($this->userWith($r))->get('/admin/naicom-submissions')->assertOk();
        }
    }

    public function test_retry_is_hidden_for_audit_and_dispatches_for_operations(): void
    {
        Queue::fake();
        $s = $this->submission();

        $this->actingAs($this->userWith(Role::Audit));
        Livewire::test(ListNaicomSubmissions::class)->assertTableActionHidden('retry', $s);
        Queue::assertNothingPushed();

        $this->actingAs($this->userWith(Role::Operations));
        Livewire::test(ListNaicomSubmissions::class)->callTableAction('retry', $s);
        Queue::assertPushed(SubmitToNaicomJob::class);
    }

    public function test_masker_hides_values_but_keeps_shape(): void
    {
        $m = PiiMasker::mask(['nin' => '12345678901', 'n' => ['a' => 5]]);
        $this->assertStringStartsWith('12', $m['nin']);
        $this->assertStringNotContainsString('345', $m['nin']);
        $this->assertSame('••••', $m['n']['a']);
    }
}
