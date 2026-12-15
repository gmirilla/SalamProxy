<?php

namespace App\Models;

use App\Enums\MappingStatus;
use App\Services\Naicom\Mapping\DefaultClientMapping;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NaicomMappingProfile extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['status' => MappingStatus::class, 'definition' => 'array', 'approved_at' => 'datetime'];
    }

    public function events(): HasMany
    {
        return $this->hasMany(NaicomMappingEvent::class, 'profile_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** The live profile. The first time, version 1 is created from the built-in default. */
    public static function active(string $type = 'client'): self
    {
        return static::query()->where('payload_type', $type)->where('status', MappingStatus::Active->value)->first()
            ?? static::create(['payload_type' => $type, 'version' => 1, 'status' => MappingStatus::Active,
                'definition' => DefaultClientMapping::rows(), 'note' => 'Built-in default']);
    }

    public function log(string $event, ?int $userId = null, ?string $note = null): void
    {
        $this->events()->create(['event' => $event, 'user_id' => $userId, 'note' => $note]);
    }
}
