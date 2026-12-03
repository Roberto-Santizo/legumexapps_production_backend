<?php

namespace App\Providers\Dashboards;

use App\Interfaces\Dashboards\DashboardsServiceInterface;
use App\Services\Dashboards\DashboardsService;
use Illuminate\Support\ServiceProvider;

class DashboardsProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->bind(DashboardsServiceInterface::class, DashboardsService::class);
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        //
    }
}
