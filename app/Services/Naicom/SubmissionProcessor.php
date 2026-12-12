<?php

namespace App\Services\Naicom;

use App\Enums\SubmissionStatus;
use App\Models\NaicomSubmission;

/** Sends a ledger row's stored payload to NAICOM and records the outcome. */
class SubmissionProcessor
{
    /** Keys in NAICOM responses that are identifiers worth recording. */
    private const ID_KEYS = ['regClientPin', 'regPolicyNo', 'regReceiptNo', 'regClaimNo'];

    public function __construct(private NaicomClient $client) {}

    public function process(NaicomSubmission $s, ?int $userId = null, string $event = 'attempted'): NaicomSubmission
    {
        $s->increment('attempts');
        $s->forceFill(['last_attempt_at' => now()])->save();

        try {
            $res = $this->client->request($s->method, $s->endpoint, [], $s->payload);
            $body = $res->json() ?? ['raw' => mb_substr($res->body(), 0, 2000)];
            $ok = $res->successful();
            $s->forceFill([
                'http_status' => $res->status(),
                'response' => $body,
                'status' => $ok ? SubmissionStatus::Submitted : SubmissionStatus::Failed,
                'error_message' => $ok ? null : mb_substr((string) ($body['message'] ?? 'HTTP '.$res->status()), 0, 1000),
                'submitted_at' => $ok ? now() : $s->submitted_at,
            ])->save();

            if ($ok) {
                $this->recordIdentifiers($s, $body);
            }
        } catch (NaicomException $e) {
            $s->forceFill([
                'status' => SubmissionStatus::Failed,
                'http_status' => null,
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
            ])->save();
        }

        $s->logEvent($event, $userId, ['status' => $s->status->value, 'http' => $s->http_status]);

        return $s;
    }

    private function recordIdentifiers(NaicomSubmission $s, array $body): void
    {
        array_walk_recursive($body, function ($v, $k) use ($s) {
            if (in_array($k, self::ID_KEYS, true) && is_scalar($v) && $v !== '') {
                $s->identifiers()->firstOrCreate(['kind' => $k, 'value' => (string) $v]);
            }
        });
    }
}
