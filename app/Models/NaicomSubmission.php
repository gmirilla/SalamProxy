<?php

namespace App\Models;

use App\Enums\SubmissionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NaicomSubmission extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => SubmissionStatus::class,
            'payload' => 'array',
            'response' => 'array',
            'dry_run' => 'boolean',
            'last_attempt_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    public function identifiers(): HasMany
    {
        return $this->hasMany(NaicomIdentifier::class, 'submission_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(NaicomEvent::class, 'submission_id');
    }

    public function logEvent(string $event, ?int $userId = null, array $meta = []): NaicomEvent
    {
        return $this->events()->create(['event' => $event, 'user_id' => $userId, 'meta' => $meta ?: null]);
    }
}
