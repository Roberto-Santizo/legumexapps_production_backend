<?php

namespace App\Providers\Recipients;

use App\Interfaces\Recipients\RecipientsServiceInterface;
use App\Services\Recipients\RecipientsService;
use Illuminate\Support\ServiceProvider;

class RecipientsProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->bind(RecipientsServiceInterface::class, RecipientsService::class);
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        //
    }
}
