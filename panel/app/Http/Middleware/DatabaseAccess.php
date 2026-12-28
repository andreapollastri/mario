<?php

namespace App\Http\Middleware;

use App\Access\DatabaseRole;
use App\Models\Database;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `database:editor`: the person has at least that role in the database of the route. A database they
 * are not a member of does not exist for them. `database:manager,database` also refuses mirrors.
 */
class DatabaseAccess
{
    public function handle(Request $request, Closure $next, string $role = 'anonymized', ?string $kind = null): Response
    {
        $database = $request->route('database');

        if (! $database instanceof Database) {
            $database = Database::query()->where('name', (string) $database)->firstOrFail();
            $request->route()->setParameter('database', $database);
        }

        $has = $request->user()?->roleIn($database);
        abort_if($has === null, 404);
        abort_unless($has->atLeast(DatabaseRole::from($role)), 403, 'Your role in this database ('.strtolower($has->label()).') does not allow it.');
        abort_if($kind === Database::KIND_DATABASE && $database->isMirror(), 422, 'This is a mirror: only its source changes it.');

        return $next($request);
    }
}
