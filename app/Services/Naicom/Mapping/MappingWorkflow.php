<?php

namespace App\Services\Naicom\Mapping;

use App\Enums\MappingStatus;
use App\Enums\Role;
use App\Models\NaicomMappingProfile;
use App\Models\User;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** Draft -> pending -> active. IT edits and submits; Compliance approves, and never their own submission. */
class MappingWorkflow
{
    public function __construct(private MappingEngine $engine) {}

    public function newDraft(User $user, string $type = 'client', ?NaicomMappingProfile $from = null): NaicomMappingProfile
    {
        $this->requireRole($user, Role::It, 'Only IT can edit mappings.');
        if (NaicomMappingProfile::where('payload_type', $type)->whereIn('status', ['draft', 'pending'])->exists()) {
            throw new DomainException('There is already an open draft. Finish or reject it first.');
        }
        $from ??= NaicomMappingProfile::active($type);

        return DB::transaction(function () use ($user, $type, $from) {
            $draft = NaicomMappingProfile::create([
                'payload_type' => $type, 'version' => (int) NaicomMappingProfile::where('payload_type', $type)->max('version') + 1,
                'status' => MappingStatus::Draft, 'definition' => $from->definition, 'created_by' => $user->id,
            ]);
            $draft->log('created', $user->id, "Copied from version {$from->version}");

            return $draft;
        });
    }

    public function save(NaicomMappingProfile $p, array $definition, User $user): NaicomMappingProfile
    {
        $this->requireRole($user, Role::It, 'Only IT can edit mappings.');
        $this->requireStatus($p, MappingStatus::Draft);
        $p->update(['definition' => array_values($definition)]);
        $p->log('edited', $user->id);

        return $p;
    }

    public function submit(NaicomMappingProfile $p, User $user): NaicomMappingProfile
    {
        $this->requireRole($user, Role::It, 'Only IT can submit mappings.');
        $this->requireStatus($p, MappingStatus::Draft);
        $check = $this->engine->validate($p->definition, $p->payload_type);
        if ($check['errors']) {
            throw new DomainException('Fix these first: '.implode('; ', $check['errors']));
        }
        $p->update(['status' => MappingStatus::Pending, 'submitted_by' => $user->id]);
        $p->log('submitted', $user->id);

        return $p;
    }

    public function approve(NaicomMappingProfile $p, User $user, ?string $note = null): NaicomMappingProfile
    {
        $this->requireRole($user, Role::Compliance, 'Only Compliance can approve mappings.');
        $this->requireStatus($p, MappingStatus::Pending);
        if ($p->submitted_by === $user->id) {
            throw new AuthorizationException('You cannot approve a mapping you submitted.');
        }

        return DB::transaction(function () use ($p, $user, $note) {
            NaicomMappingProfile::where('payload_type', $p->payload_type)->where('status', MappingStatus::Active->value)
                ->update(['status' => MappingStatus::Retired->value]);
            $p->update(['status' => MappingStatus::Active, 'approved_by' => $user->id, 'approved_at' => now(), 'note' => $note]);
            $p->log('approved', $user->id, $note);

            return $p;
        });
    }

    public function reject(NaicomMappingProfile $p, User $user, string $note): NaicomMappingProfile
    {
        $this->requireRole($user, Role::Compliance, 'Only Compliance can reject mappings.');
        $this->requireStatus($p, MappingStatus::Pending);
        if (trim($note) === '') {
            throw new DomainException('Say why it was rejected.');
        }
        $p->update(['status' => MappingStatus::Draft, 'note' => $note]);
        $p->log('rejected', $user->id, $note);

        return $p;
    }

    private function requireRole(User $user, Role $role, string $message): void
    {
        if ($user->role !== $role) {
            throw new AuthorizationException($message);
        }
    }

    private function requireStatus(NaicomMappingProfile $p, MappingStatus $status): void
    {
        if ($p->status !== $status) {
            throw new DomainException("This mapping is {$p->status->value}, not {$status->value}.");
        }
    }
}
