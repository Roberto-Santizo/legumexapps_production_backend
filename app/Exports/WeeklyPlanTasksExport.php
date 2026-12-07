<?php

namespace App\Exports;

use App\Models\WeeklyPlanTask;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class WeeklyPlanTasksExport implements FromCollection, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithMapping, WithStrictNullComparison, WithStyles
{
    private const DECIMAL_FORMAT = '0.00';

    /**
     * @param  Collection<int, WeeklyPlanTask>  $tasks
     */
    public function __construct(private Collection $tasks) {}

    /**
     * @return Collection<int, WeeklyPlanTask>
     */
    public function collection(): Collection
    {
        return $this->tasks;
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return [
            'FECHA DE OPERACIÓN',
            'LÍNEA',
            'CÓDIGO DE LÍNEA',
            'SKU',
            'DESCRIPCIÓN',
            'CLIENTE',
            'CAJAS PLANIFICADAS',
            'CAJAS PRODUCIDAS',
            'TARIMAS PLANIFICADAS',
            'TARIMAS PRODUCIDAS',
            'HORAS',
            'LIBRAS PLANIFICADAS',
            'LIBRAS REGISTRADAS',
            'LIBRAS PESADAS',
            'DESTINO',
            'ESTADO',
            'CREADO POR',
        ];
    }

    /**
     * @param  WeeklyPlanTask  $task
     * @return array<int, mixed>
     */
    public function map($task): array
    {
        $sku = $task->performance?->sku;
        $line = $task->performance?->line;

        return [
            $task->operation_date ? Date::dateTimeToExcel($task->operation_date) : 'SIN PROGRAMACIÓN',
            $line?->name,
            $line?->code,
            $sku?->code,
            $sku?->product_name,
            $sku?->client?->name,
            $this->toInteger($task->boxes),
            $this->toInteger($task->produced_boxes),
            $this->toFloat($task->pallets),
            $this->toFloat($task->produced_pallets),
            $this->toFloat($task->hours),
            round($task->boxes * ($sku->presentation ?? 0), 2),
            round((float) ($task->performance_records_sum_net_weight ?? 0) + (float) ($task->lot_records_sum_trimmed_lbs ?? 0) + (float) ($task->product_records_sum_trimmed_lbs ?? 0), 2),
            $this->toFloat($task->weighed_pounds),
            $task->destination,
            WeeklyPlanTask::STATUS_LABELS[$task->status] ?? null,
            $task->createdBy?->name,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function columnFormats(): array
    {
        return [
            'A' => 'dd-mm-yyyy',
            'G' => '0',
            'H' => '0',
            'I' => self::DECIMAL_FORMAT,
            'J' => self::DECIMAL_FORMAT,
            'K' => self::DECIMAL_FORMAT,
            'L' => self::DECIMAL_FORMAT,
            'M' => self::DECIMAL_FORMAT,
            'N' => self::DECIMAL_FORMAT,
        ];
    }

    /**
     * @return array<int, array<string, array<string, bool>>>
     */
    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }

    private function toInteger(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    private function toFloat(mixed $value): ?float
    {
        return $value === null ? null : (float) $value;
    }
}
