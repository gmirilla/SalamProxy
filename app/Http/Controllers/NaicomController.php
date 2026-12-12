<?php

namespace App\Http\Controllers;

use App\Services\Naicom\EndpointAllowlist;
use App\Services\Naicom\NaicomClient;
use App\Services\Naicom\NaicomException;
use Illuminate\Http\Request;

class NaicomController extends Controller
{
    public function __construct(
        private NaicomClient $client,
        private EndpointAllowlist $allowlist,
    ) {
    }

    /**
     * ANY /api/naicom/{path}
     *
     * Forwards GET/POST/PUT to the NAICOM gateway with a managed bearer token.
     * e.g. GET /api/naicom/v1/policy/search?regPolicyNo=...
     */
    public function forward(Request $request, string $path)
    {
        $method = $request->method();

        if (! $this->allowlist->allows($method, $path)) {
            return response()->json(['error' => 'Endpoint not allowed.'], 404);
        }

        $json = in_array($method, ['POST', 'PUT'], true) && $request->getContent() !== ''
            ? $request->json()->all()
            : null;

        // Preserve the raw query string order/duplicates; NAICOM uses flat params.
        $query = $request->query();

        try {
            $upstream = $this->client->request($method, $path, $query, $json);
        } catch (NaicomException $e) {
            return response()->json(['error' => $e->getMessage()], 502);
        }

        return response($upstream->body(), $upstream->status())
            ->header('Content-Type', $upstream->header('Content-Type') ?: 'application/json');
    }
}
