# NAICOM API Integration

Allowlisted passthrough to the NAICOM gateway. The proxy owns the Client ID/Secret and the bearer token, so calling apps only need the usual `X-Proxy-Secret`.

## Setup

`.env`:

```
NAICOM_USER_SERVICE_URL=https://user-service-uat.naicom.gov.ng/naicom-user-service/api
NAICOM_GATEWAY_URL=https://gateway-service-uat.naicom.gov.ng/naicom-gateway-service/api
NAICOM_CLIENT_ID=...
NAICOM_CLIENT_SECRET=...      # exactly as copied from Company -> API Keys
```

UAT and production use different hosts **and** different credentials. Run `php artisan config:clear` after changing them.

## Usage

```
{GET|POST|PUT} /api/naicom/{gateway path}      Header: X-Proxy-Secret
```

The gateway path is the same as in the NAICOM Postman collection, without the base URL:

| Call | Proxy URL |
|---|---|
| Search policies | `GET /api/naicom/v1/policy/search?regPolicyNo=...` |
| Check client exists | `POST /api/naicom/v1/client/check-exist` `{"category":"NIN","value":"..."}` |
| Update client | `PUT /api/naicom/v1/client/{id}` |
| Bulk upload ID | `POST /api/naicom/v1/batch/generate/POLICY_MOTOR` |
| Bulk motor policies | `POST /api/naicom/v2/policy/bulk/motor/{requestId}` |

Query strings and JSON bodies are forwarded as-is; upstream status codes and bodies are returned unchanged.

## Behaviour

- **Token:** `POST {user-service}/v1/client/auth/login` -> top-level `token`. Cached for `tokenValidityInSeconds` minus 30s (default 600s if absent).
- **401 from gateway:** token is dropped, one re-login, one retry.
- **Login/connection failure:** `502` with a generic message; the secret is never logged or returned.
- **Allowlist:** only the 66 gateway endpoints in `config/naicom_endpoints.php` (generated from the collection) are reachable; anything else is `404`. `:param` segments match exactly one path segment.

## Code

- `app/Services/Naicom/NaicomClient.php` – login, token cache, retry. Usable directly from PHP: `app(NaicomClient::class)->get('v1/policy/search', [...])`.
- `app/Services/Naicom/EndpointAllowlist.php`
- `app/Http/Controllers/NaicomController.php`
- `config/naicom.php`, `config/naicom_endpoints.php`
- `tests/Feature/NaicomProxyTest.php`

## Updating the endpoint list

When NAICOM publishes a new collection, regenerate `config/naicom_endpoints.php` from it (gateway requests only; the auth request is handled by the client).
