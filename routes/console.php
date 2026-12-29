<?php

use App\Jobs\SyncBiometricEmployees;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new SyncBiometricEmployees)->dailyAt('05:15')->timezone('America/Guatemala');

Schedule::command('reports:daily-line-audio')
    ->dailyAt(config('services.daily_line_reports.time'))
    ->timezone(config('services.daily_line_reports.timezone'));

Schedule::command('reports:daily-line-employees')
    ->dailyAt(config('services.daily_line_employees_report.time'))
    ->timezone(config('services.daily_line_employees_report.timezone'));
