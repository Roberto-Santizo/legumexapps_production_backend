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
     * @param  string  $lineCode  Reported line
     */
    public function __construct(public string $date, public string $lineCode) {}

    /**
     * Execute the job.
     */
    public function handle(DailyLineReportsServiceInterface $dailyLineReportsService): void
    {
        $date = CarbonImmutable::parse($this->date);
        $row = $dailyLineReportsService->getEmployeesByLine($date, $this->lineCode)->first();

        if ($row === null) {
            return;
        }

        MailHandler::notifyDailyLineEmployeesRecipients(new DailyLineEmployeesReport($date, $row));
    }
}
