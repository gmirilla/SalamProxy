<?php

namespace Tests\Feature;

use App\Services\Naicom\EndpointAllowlist;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NaicomProxyTest extends TestCase
{
    private const LOGIN = 'user-service-uat.naicom.gov.ng/*';
    private const GATEWAY = 'gateway-service-uat.naicom.gov.ng/*';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'proxy.secret'          => 'test-secret',
            'naicom.client_id'      => 'cid',
            'naicom.client_secret'  => 'csecret',
            'naicom.user_service_url' => 'https://user-service-uat.naicom.gov.ng/naicom-user-service/api',
            'naicom.gateway_url'    => 'https://gateway-service-uat.naicom.gov.ng/naicom-gateway-service/api',
        ]);
        Cache::flush();
    }

    private function api(string $method, string $uri, array $data = [])
    {
        return $this->withHeaders(['X-Proxy-Secret' => 'test-secret'])->json($method, $uri, $data);
    }

    public function test_requires_proxy_secret(): void
    {
        $this->getJson('/api/naicom/v1/policy/search')->assertStatus(401);
    }

    public function test_logs_in_once_and_caches_token(): void
    {
        Http::fake([
            self::LOGIN   => Http::response(['token' => 'tok1', 'tokenValidityInSeconds' => 3600]),
            self::GATEWAY => Http::response(['content' => []]),
        ]);

        $this->api('GET', '/api/naicom/v1/policy/search?regPolicyNo=ABC')->assertOk();
        $this->api('GET', '/api/naicom/v1/claim/search')->assertOk();

        Http::assertSentCount(3); // 1 login + 2 gateway calls
        Http::assertSent(fn ($r) => str_contains($r->url(), '/v1/policy/search?regPolicyNo=ABC')
            && $r->hasHeader('Authorization', 'Bearer tok1'));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/client/auth/login')
            && $r['clientId'] === 'cid' && $r['clientSecret'] === 'csecret');
    }

    public function test_relogs_in_and_retries_once_on_401(): void
    {
        Http::fake([
            self::LOGIN   => Http::sequence()
                ->push(['token' => 'old'])
                ->push(['token' => 'new']),
            self::GATEWAY => Http::sequence()
                ->push(['message' => 'expired'], 401)
                ->push(['ok' => true], 200),
        ]);

        $this->api('GET', '/api/naicom/v1/policy/search')
            ->assertOk()->assertJson(['ok' => true]);

        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer new'));
    }

    public function test_forwards_json_body_for_post(): void
    {
        Http::fake([
            self::LOGIN   => Http::response(['token' => 't']),
            self::GATEWAY => Http::response(['unique' => true]),
        ]);

        $this->api('POST', '/api/naicom/v1/client/check-exist', ['category' => 'NIN', 'value' => '123'])
            ->assertOk()->assertJson(['unique' => true]);

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/client/check-exist')
            && $r['category'] === 'NIN' && $r['value'] === '123');
    }

    public function test_passes_through_upstream_error_status(): void
    {
        Http::fake([
            self::LOGIN   => Http::response(['token' => 't']),
            self::GATEWAY => Http::response(['error' => 'bad'], 422),
        ]);

        $this->api('POST', '/api/naicom/v1/client', ['x' => 1])->assertStatus(422);
    }

    public function test_login_failure_returns_502_without_leaking_secret(): void
    {
        Http::fake([self::LOGIN => Http::response(['message' => 'bad creds'], 401)]);

        $res = $this->api('GET', '/api/naicom/v1/policy/search')->assertStatus(502);
        $this->assertStringNotContainsString('csecret', $res->getContent());
    }

    public function test_missing_credentials_returns_502(): void
    {
        config(['naicom.client_secret' => null]);
        Http::fake();

        $this->api('GET', '/api/naicom/v1/policy/search')->assertStatus(502);
        Http::assertNothingSent();
    }

    public function test_blocks_unlisted_endpoints_and_wrong_methods(): void
    {
        Http::fake();

        $this->api('GET', '/api/naicom/v1/admin/secret')->assertStatus(404);
        $this->api('PUT', '/api/naicom/v1/policy/search')->assertStatus(404);
        $this->api('GET', '/api/naicom/v1/client/auth/login')->assertStatus(404);
        Http::assertNothingSent();
    }

    public function test_allowlist_matches_path_params_and_rejects_traversal(): void
    {
        $a = new EndpointAllowlist();

        $this->assertTrue($a->allows('PUT', 'v1/client/42'));
        $this->assertTrue($a->allows('POST', 'v2/policy/bulk/motor/REQ-1'));
        $this->assertFalse($a->allows('PUT', 'v1/client/42/extra'));
        $this->assertFalse($a->allows('GET', 'v1/client/../../etc'));
        $this->assertFalse($a->allows('GET', 'v1/client/search?x=1'));
        $this->assertFalse($a->allows('GET', ''));
    }
}
