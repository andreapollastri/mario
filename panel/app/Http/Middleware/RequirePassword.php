<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\RequirePassword as Base;

/**
 * Laravel's own, plus one thing: a button that asked for the password was pressed for nothing, because
 * a redirect cannot carry a form. The page the person comes back to says to press it again.
 */
class RequirePassword extends Base
{
    public const string REPEAT = 'auth.repeat_after_confirm';

    public function handle($request, Closure $next, $redirectToRoute = null, $passwordTimeoutSeconds = null)
    {
        if ($this->shouldConfirmPassword($request, $passwordTimeoutSeconds) && ! $request->isMethodSafe() && ! $request->expectsJson()) {
            $request->session()->put(self::REPEAT, now()->getTimestamp());
        }

        return parent::handle($request, $next, $redirectToRoute, $passwordTimeoutSeconds);
    }
}
