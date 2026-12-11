<?php

namespace App\Providers\WeeklyPlanTaskGrnRecords;

use App\Interfaces\WeeklyPlanTaskGrnRecords\WeeklyPlanTaskGrnRecordsServiceInterface;
use App\Services\WeeklyPlanTaskGrnRecords\WeeklyPlanTaskGrnRecordsService;
use Illuminate\Support\ServiceProvider;

class WeeklyPlanTaskGrnRecordsProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->bind(WeeklyPlanTaskGrnRecordsServiceInterface::class, WeeklyPlanTaskGrnRecordsService::class);
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        //
    }
}
