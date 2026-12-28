<?php

namespace App\Providers;

use App\Access\ApiTokens;
use App\Audit\AccessEventSubscriber;
use App\Mail\MailSettings;
use App\MariaDb\Server;
use App\MariaDb\Sessions;
use App\Models\PersonalAccessToken;
use App\Sso\EndProviderSession;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One session with the server for a request or a task.
        $this->app->singleton(Server::class);
        $this->app->singleton(Sessions::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // API tokens with limits of their own: addresses, databases, read only.
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        // Each token has its own allowance of requests.
        RateLimiter::for('api', function (Request $request): Limit {
            $token = $request->user()?->currentAccessToken();

            return Limit::perMinute($token instanceof PersonalAccessToken && $token->per_minute !== null ? $token->per_minute : ApiTokens::DEFAULT_PER_MINUTE)
                ->by($token instanceof PersonalAccessToken ? 'token:'.$token->getKey() : 'ip:'.$request->ip());
        });

        // Sign-ins, failed attempts and every change to the ways of getting in: the audit log.
        Event::subscribe(AccessEventSubscriber::class);

        // People who came through a provider set up for it are signed out there too.
        Event::listen(Logout::class, EndProviderSession::class);

        // How email is sent, as set in Settings → Email, over what panel/.env says.
        MailSettings::apply();
    }
}
