<?php

namespace App\Jobs;

use App\Helpers\MailHandler;
use App\Interfaces\DailyLineReports\DailyLineReportsServiceInterface;
use App\Mail\DailyLineEmployeesReport;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendDailyLineEmployeesReport implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     *
     * @param  string  $date  Reported date (Y-m-d)
     * @param  string|null  $lineCode  Only report this line; every line when null
     */
    public function __construct(public string $date, public ?string $lineCode = null) {}

    /**
     * Execute the job.
     */
    public function handle(DailyLineReportsServiceInterface $dailyLineReportsService): void
    {
        $date = CarbonImmutable::parse($this->date);
        $lines = $dailyLineReportsService->getEmployeesByLine($date, $this->lineCode);

        if ($lines->isEmpty()) {
            return;
        }

        MailHandler::notifyDailyLineEmployeesRecipients(new DailyLineEmployeesReport($date, $lines));
    }
}
