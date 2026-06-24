<?php

declare(strict_types=1);

namespace App\Providers;

use App\Events\MessageRejected;
use App\Events\MessageSent;
use App\Listeners\LogChatEventListener;
use App\Tenancy\ProjectContext;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Always bind ProjectContext to the explicit 'pgsql' connection so that
        // GUC statements (SET app.current_project_id) hit the RLS-enforced
        // connection regardless of what DB_CONNECTION is set to in .env.
        $this->app->singleton(ProjectContext::class, function ($app) {
            return new ProjectContext($app['db']->connection('pgsql'));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Guard: production must use pgsql so that Row-Level Security (RLS)
        // policies defined on the PostgreSQL side are actually enforced.
        if ($this->app->isProduction() && config('database.default') !== 'pgsql') {
            throw new \RuntimeException('Production requires DB_CONNECTION=pgsql for RLS to work.');
        }

        $listener = LogChatEventListener::class;
        Event::listen(MessageSent::class,    [$listener, 'handleSent']);
        Event::listen(MessageRejected::class, [$listener, 'handleRejected']);
    }
}
