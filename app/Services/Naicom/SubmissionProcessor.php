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
            // Writes answer with their own result code ("00" = success); don't trust the HTTP status alone.
            $ok = $res->successful() && (! isset($body['code']) || (string) $body['code'] === '00');
            $status = $ok ? SubmissionStatus::Submitted : SubmissionStatus::Failed;
            $error = $ok ? null : (string) ($body['message'] ?? 'HTTP '.$res->status());

            // Bulk uploads answer with counts instead: only "all succeeded" is a success.
            if ($ok && isset($body['totalProcessed'])) {
                [$done, $good, $bad] = [(int) $body['totalProcessed'], (int) ($body['totalSuccess'] ?? 0), (int) ($body['totalFail'] ?? 0)];
                if ($bad > 0 || $done === 0 || $good < $done) {
                    $status = $bad > 0 ? SubmissionStatus::Failed : SubmissionStatus::Unconfirmed;
                    $error = "Bulk result: $done processed, $good succeeded, $bad failed";
                    $ok = false;
                }
            }

            $s->forceFill([
                'http_status' => $res->status(),
                'response' => $body,
                'status' => $status,
                'error_message' => $error === null ? null : mb_substr($error, 0, 1000),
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
