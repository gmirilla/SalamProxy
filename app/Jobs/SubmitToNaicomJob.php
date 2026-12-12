<?php

namespace App\Jobs;

use App\Models\NaicomSubmission;
use App\Services\Naicom\SubmissionProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SubmitToNaicomJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1; // retries are explicit (ledger-driven), not automatic

    public function __construct(public int $submissionId, public ?int $userId = null, public string $event = 'attempted') {}

    public function handle(SubmissionProcessor $processor): void
    {
        $s = NaicomSubmission::find($this->submissionId);
        if ($s && ! $s->dry_run) {
            $processor->process($s, $this->userId, $this->event);
        }
    }
}
