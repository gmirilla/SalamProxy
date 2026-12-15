<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])] // role is deliberately not mass-assignable
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->role instanceof Role;
    }

    public function canRetrySubmissions(): bool
    {
        return in_array($this->role, Role::canRetry(), true);
    }

    /** Rebuild the customer-data queue from Odoo. */
    public function canRefreshCustomerData(): bool
    {
        return in_array($this->role, [Role::Operations, Role::It], true);
    }

    /** Bulk export of customer contact details. */
    public function canExportCustomerData(): bool
    {
        return in_array($this->role, [Role::Operations, Role::It], true);
    }

    /** Edit and submit field mappings. */
    public function canEditMappings(): bool
    {
        return $this->role === Role::It;
    }

    /** Approve or reject submitted field mappings. */
    public function canApproveMappings(): bool
    {
        return $this->role === Role::Compliance;
    }
}
