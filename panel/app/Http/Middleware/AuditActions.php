<?php

namespace App\Http\Middleware;

use App\Audit\Audit;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rows, tables and copies live in MariaDB and on the disk, not in the panel's own data: every change a
 * person makes there, from the panel or with a token, is written to the audit log here, by the name of
 * its route and what it touched. Never the body of the request, so never a value or a secret.
 */
class AuditActions
{
    /** Routes recorded elsewhere (access events, model changes) or that change nothing worth keeping. */
    private const array SKIP = [
        'login*', 'logout', 'two-factor*', 'password.*', 'passkey*', 'email-code*', 'user-password.*', 'user-profile-information.*',
        'sso.*', 'domains.*', 'email-settings.*', 'users.*', 'api.users.*', 'connections.check', 'api.connections.check', 'notifications.*', 'notification-channels.*', 'audit.*',
        'settings.email-codes.*', 'settings.identities.*', 'queries.*', 'sql.run', 'api.query', 'databases.import',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethodSafe() || $request->user() === null || $response->getStatusCode() >= 400) {
            return $response;
        }

        $route = $request->route();
        $name = $route?->getName();

        if ($name === null || $request->routeIs(...self::SKIP) || ($request->hasSession() && $request->session()->has('errors'))) {
            return $response;
        }

        $parameters = array_filter(
            array_map(fn ($value) => $value instanceof Model ? ($value->getAttribute('name') ?? $value->getKey()) : $value, $route->parameters()),
            is_scalar(...),
        );
        $target = array_filter($request->only(['name', 'column', 'index', 'tables', 'scope', 'access', 'direction', 'to']), fn ($value): bool => (is_scalar($value) && $value !== '') || is_array($value));

        Audit::action($name, null, array_filter(['route' => $parameters, 'target' => $target]));

        return $response;
    }
}
