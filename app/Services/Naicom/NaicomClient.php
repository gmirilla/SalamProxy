<?php

namespace App\Services\Naicom;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Thin client for the NAICOM gateway.
 *
 * - Logs in with the company Client ID / Secret and caches the bearer token.
 * - On a 401 it clears the token, logs in again and retries once.
 * - Returns the raw Illuminate Response so callers decide how to map it.
 */
class NaicomClient
{
    /**
     * @param  array<string,mixed>  $query
     * @param  array<mixed>|null    $json
     */
    public function request(string $method, string $path, array $query = [], ?array $json = null): Response
    {
        $response = $this->send($method, $path, $query, $json);

        if ($response->status() === 401) {
            $this->forgetToken();
            $response = $this->send($method, $path, $query, $json);
        }

        return $response;
    }

    public function get(string $path, array $query = []): Response
    {
        return $this->request('GET', $path, $query);
    }

    public function post(string $path, ?array $json = null, array $query = []): Response
    {
        return $this->request('POST', $path, $query, $json);
    }

    public function put(string $path, ?array $json = null, array $query = []): Response
    {
        return $this->request('PUT', $path, $query, $json);
    }

    /** Returns a valid bearer token, logging in if needed. */
    public function token(): string
    {
        $cached = Cache::get(config('naicom.cache_key'));
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        return $this->login();
    }

    public function forgetToken(): void
    {
        Cache::forget(config('naicom.cache_key'));
    }

    private function login(): string
    {
        $id = config('naicom.client_id');
        $secret = config('naicom.client_secret');

        if (! is_string($id) || $id === '' || ! is_string($secret) || $secret === '') {
            throw new NaicomException('NAICOM_CLIENT_ID / NAICOM_CLIENT_SECRET are not configured.');
        }

        try {
            $response = $this->base()
                ->post(rtrim(config('naicom.user_service_url'), '/') . '/v1/client/auth/login', [
                    'clientId'     => $id,
                    'clientSecret' => $secret,
                ]);
        } catch (ConnectionException $e) {
            Log::error('NAICOM login connection failed: ' . $e->getMessage());
            throw new NaicomException('NAICOM login connection failed.', 0, $e);
        }

        // The token is at the top level of the response, not under data.token.
        $token = $response->json('token');

        if (! $response->successful() || ! is_string($token) || $token === '') {
            Log::error('NAICOM login rejected', ['status' => $response->status()]);
            throw new NaicomException('NAICOM login failed (HTTP ' . $response->status() . ').');
        }

        $seconds = $response->json('tokenValidityInSeconds');
        $ttl = (is_numeric($seconds) && $seconds > 0)
            ? (int) $seconds
            : (int) config('naicom.default_token_ttl');
        $ttl = max(1, $ttl - (int) config('naicom.token_leeway'));

        Cache::put(config('naicom.cache_key'), $token, $ttl);

        return $token;
    }

    private function send(string $method, string $path, array $query, ?array $json): Response
    {
        $url = rtrim(config('naicom.gateway_url'), '/') . '/' . ltrim($path, '/');

        $request = $this->base()->withToken($this->token());

        try {
            return $request->send($method, $url, array_filter([
                'query' => $query ?: null,
                'json'  => $json,
            ], fn ($v) => $v !== null));
        } catch (ConnectionException $e) {
            Log::error('NAICOM request connection failed', ['path' => $path, 'error' => $e->getMessage()]);
            throw new NaicomException('NAICOM request connection failed.', 0, $e);
        }
    }

    private function base(): PendingRequest
    {
        return Http::timeout((int) config('naicom.timeout'))
            ->acceptJson()
            ->asJson();
    }
}
