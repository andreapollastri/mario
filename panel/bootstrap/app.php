<?php

use App\Http\Middleware\AuditActions;
use App\Http\Middleware\DatabaseAccess;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\RequirePassword;
use App\Http\Middleware\TokenLimits;
use App\MariaDb\EngineException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Changes made through the panel to databases, their rows and their users: the audit log.
        $middleware->web(append: [AuditActions::class]);
        $middleware->api(append: [AuditActions::class]);

        // The values of a row are written as they were typed: spaces at the ends are theirs, and an empty
        // text is not NULL.
        $rows = fn (Request $request): bool => $request->is('databases/*/tables/*/rows');
        $middleware->trimStrings(except: [$rows]);
        $middleware->convertEmptyStringsToNull(except: [$rows]);

        // admin: for admins only. database:<role>: the role a person needs in the database of the
        // route. token: the addresses, databases and abilities of an API token.
        $middleware->alias([
            'admin' => EnsureAdmin::class,
            'database' => DatabaseAccess::class,
            'token' => TokenLimits::class,
            'password.confirm' => RequirePassword::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // What MariaDB refuses is for the person who asked, not for the log.
        $exceptions->dontReport(EngineException::class);
        // Without the class of the model, which says nothing to who calls the API.
        $exceptions->render(fn (NotFoundHttpException $e, Request $request) => $request->is('api/*') && $e->getPrevious() instanceof ModelNotFoundException
            ? response()->json(['message' => 'There is no '.Str::of(class_basename($e->getPrevious()->getModel()))->headline()->lower()->replace('db user', 'database user').' "'.implode(', ', $e->getPrevious()->getIds() ?: [(string) collect($request->route()?->originalParameters())->last()]).'".'], 404)
            : null);
        $exceptions->render(function (EngineException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return $request->isMethodSafe()
                ? response()->view('errors.engine', ['message' => $e->getMessage()], 503)
                : back()->withInput($request->except('password'))->withErrors(['engine' => $e->getMessage()]);
        });
    })->create();
