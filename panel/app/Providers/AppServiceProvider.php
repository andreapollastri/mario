<?php

namespace App\Providers;

use App\Access\ApiTokens;
use App\Audit\AccessEventSubscriber;
use App\Mail\MailSettings;
use App\MariaDb\Server;
use App\MariaDb\Sessions;
use App\Models\PersonalAccessToken;
use App\Sso\EndProviderSession;
use App\Tasks\Reaper;
use App\Tasks\TaskStates;
use App\Tasks\Workers;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\Looping;
use Illuminate\Queue\Events\WorkerStarting;
use Illuminate\Queue\Events\WorkerStopping;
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
        // One session with the server for a request or a task: a worker starts each one with a new session.
        $this->app->scoped(Server::class);
        $this->app->scoped(Sessions::class);
        $this->app->singleton(Workers::class);
        // The lists of tasks ask how many workers there are once for a page.
        $this->app->scoped(TaskStates::class);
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

        $this->workers();
    }

    /** What the workers of the queue do besides their jobs: say they are there, and notice what was cut short. */
    private function workers(): void
    {
        Event::listen(WorkerStarting::class, fn (WorkerStarting $event) => rescue(fn () => app(Workers::class)->register($event->queue)));
        Event::listen(WorkerStopping::class, fn () => app(Workers::class)->leave());
        Event::listen(Looping::class, function (Looping $event): void {
            rescue(fn () => app(Workers::class)->beat($event->queue) && app(Reaper::class)->reap());
        });
        // A worker lives longer than a request: the settings it started with may have changed.
        Event::listen(JobProcessing::class, fn () => MailSettings::apply());
    }
}
