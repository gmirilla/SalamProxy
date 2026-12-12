<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;

class CreatePanelUser extends Command
{
    protected $signature = 'panel:user {name} {email} {role : operations|audit|compliance|it} {--password= : Omit to be prompted}';

    protected $description = 'Create an admin-panel user with a role';

    public function handle(): int
    {
        $role = Role::tryFrom($this->argument('role'));
        if (! $role) {
            $this->error('Role must be one of: '.implode(', ', array_column(Role::cases(), 'value')));

            return self::FAILURE;
        }
        $password = $this->option('password') ?: $this->secret('Password (min 12 chars)');
        if (strlen((string) $password) < 12) {
            $this->error('Password too short.');

            return self::FAILURE;
        }
        $u = new User(['name' => $this->argument('name'), 'email' => $this->argument('email'), 'password' => $password]);
        $u->role = $role;
        $u->save();
        $this->info("Created {$u->email} as {$role->label()}.");

        return self::SUCCESS;
    }
}
