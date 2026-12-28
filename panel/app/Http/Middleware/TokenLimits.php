<?php

namespace App\Http\Middleware;

use App\Models\Database;
use App\Models\PersonalAccessToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The limits of an API token: the addresses it works from, the databases it reaches, and whether it
 * may change anything. What its owner may do is checked after this, as in the panel.
 *
 * `token:query`: a POST that a token for reading may make; the controller keeps it to reading.
 */
class TokenLimits
{
    public function handle(Request $request, Closure $next, ?string $reads = null): Response
    {
        $token = $request->user()?->currentAccessToken();

        if (! $token instanceof PersonalAccessToken) {
            return $next($request);
        }

        abort_unless($token->worksFrom($request->ip()), 403, 'This token does not work from '.$request->ip().'.');
        abort_if($reads === null && ! $request->isMethodSafe() && ! $token->writes(), 403, 'This token can only read.');

        $database = $request->route('database');
        $name = $database instanceof Database ? $database->name : $database;
        abort_if(is_string($name) && ! $token->reaches($name), 404);
        // Kept to some databases, a token does nothing that goes beyond them. Copies and tasks are
        // checked one by one, by the database they belong to.
        abort_if($token->databases !== null && $name === null && ! $request->routeIs('api.me', 'api.databases.index', 'api.tasks.*', 'api.backups.show', 'api.backups.download', 'api.backups.update', 'api.backups.verify', 'api.backups.send', 'api.backups.destroy'), 403, 'This token is only for the databases it was made for.');

        if ($token->last_used_ip !== $request->ip()) {
            $token->forceFill(['last_used_ip' => $request->ip()])->saveQuietly();
        }

        return $next($request);
    }
}
