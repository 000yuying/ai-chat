<?php

declare(strict_types=1);

namespace App\Providers;

use App\Tenancy\ProjectContext;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ProjectContext::class, function ($app) {
            return new ProjectContext($app['db']->connection());
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
