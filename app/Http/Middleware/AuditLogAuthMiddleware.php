<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class AuditLogAuthMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $username = (string) config('proxy.audit_log.username');
        $password = (string) config('proxy.audit_log.password');

        // Fail closed: with nothing configured, nobody gets in.
        if (
            $username === '' || $password === ''
            || ! hash_equals($username, (string) $request->getUser())
            || ! hash_equals($password, (string) $request->getPassword())
        ) {
            return response('Unauthorized', 401)
                ->header('WWW-Authenticate', 'Basic realm="Elite Update Log"');
        }

        return $next($request);
    }
}
