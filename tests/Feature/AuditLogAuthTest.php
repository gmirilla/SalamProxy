<?php

namespace Tests\Feature;

use Tests\TestCase;

class AuditLogAuthTest extends TestCase
{
    private function get_log(?string $user = null, ?string $password = null)
    {
        $server = $user === null ? [] : ['PHP_AUTH_USER' => $user, 'PHP_AUTH_PW' => $password];

        return $this->call('GET', '/elite/updates', server: $server);
    }

    public function test_locked_when_no_credentials_are_configured(): void
    {
        config(['proxy.audit_log' => ['username' => null, 'password' => null]]);

        $this->get_log()->assertUnauthorized();
        $this->get_log('', '')->assertUnauthorized();

        config(['proxy.audit_log' => ['username' => '', 'password' => '']]);
        $this->get_log('', '')->assertUnauthorized();
    }

    public function test_only_the_configured_credentials_open_it(): void
    {
        config(['proxy.audit_log' => ['username' => 'auditor', 'password' => 'correct-horse']]);

        $this->get_log()->assertUnauthorized();
        $this->get_log('auditor', 'wrong')->assertUnauthorized();
        $this->get_log('someone', 'correct-horse')->assertUnauthorized();
        $this->get_log('auditor', 'correct-horse')->assertOk();
    }
}
