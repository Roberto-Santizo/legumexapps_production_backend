<?php

namespace App\Console\Commands;

use App\Errors\NotFoundError;
use App\Interfaces\DailyLineReports\DailyLineReportsServiceInterface;
use App\Interfaces\Lines\LinesServiceInterface;
use App\Jobs\SendDailyLineEmployeesReport;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

#[Signature('reports:daily-line-employees {--line= : Código de la línea a reportar; por defecto, todas} {--date= : Fecha a reportar (Y-m-d); por defecto, ayer}')]
#[Description('Envía un correo por línea con el personal que trabajó en ella en la fecha')]
class SendDailyLineEmployeesReports extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(LinesServiceInterface $linesService, DailyLineReportsServiceInterface $dailyLineReportsService): int
    {
        $date = $this->reportDate();

        if (! $date) {
            return self::FAILURE;
        }

        $lineCode = $this->option('line');

        if ($lineCode !== null) {
            try {
                $linesService->getLineByCode($lineCode);
            } catch (NotFoundError) {
                $this->error("La línea '{$lineCode}' no existe");

                return self::FAILURE;
            }
        }

        if (empty(config('mail.daily_line_employees_recipients'))) {
            $this->warn('No hay destinatarios en MAIL_DAILY_LINE_EMPLOYEES_RECIPIENTS; no se envía el reporte');

            return self::SUCCESS;
        }

        $lines = $dailyLineReportsService->getEmployeesByLine($date, $lineCode);

        foreach ($lines as $row) {
            SendDailyLineEmployeesReport::dispatch($date->format('Y-m-d'), $row['line']->code);
        }

        $this->info("Reportes de personal despachados para el {$date->format('Y-m-d')}: {$lines->count()}");

        return self::SUCCESS;
    }

    /**
     * Date to report in the plant's timezone, or null when --date is not valid.
     */
    private function reportDate(): ?CarbonImmutable
    {
        $timezone = config('services.daily_line_employees_report.timezone');
        $date = $this->option('date');

        if ($date === null) {
            return CarbonImmutable::now($timezone)->subDay()->startOfDay();
        }

        if (Validator::make(['date' => $date], ['date' => ['required', 'date_format:Y-m-d']])->fails()) {
            $this->error('La fecha debe ser válida y tener el formato Y-m-d');

            return null;
        }

        $reportDate = CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone);

        if ($reportDate->greaterThan(CarbonImmutable::now($timezone)->startOfDay())) {
            $this->error('La fecha no puede ser futura');

            return null;
        }

        return $reportDate;
    }
}
