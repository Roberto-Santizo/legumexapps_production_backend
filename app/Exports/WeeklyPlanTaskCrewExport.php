<?php

namespace App\Exports;

use App\Models\WeeklyPlanTaskEmployee;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Hoja "Detalle Tripulación" del control de producción: una fila por empleado asignado a la tarea. Todas las celdas
 * se guardan como texto para no alterar los códigos.
 */
class WeeklyPlanTaskCrewExport extends StringValueBinder implements FromCollection, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithMapping, WithStyles, WithTitle
{
    private const HEADER_FILL_COLOR = 'FFBDD7EE';

    /**
     * @param  Collection<int, WeeklyPlanTaskEmployee>  $employees
     */
    public function __construct(private Collection $employees) {}

    public function title(): string
    {
        return 'Detalle Tripulación';
    }

    /**
     * Empleados ordenados por actividad y nombre, con los que no tienen actividad al final.
     *
     * @return Collection<int, WeeklyPlanTaskEmployee>
     */
    public function collection(): Collection
    {
        return $this->employees
            ->sortBy(fn (WeeklyPlanTaskEmployee $employee): array => [
                $employee->lineActivity === null,
                $employee->lineActivity?->activity?->name,
                $employee->name,
            ])
            ->values();
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return ['NOMBRE', 'CÓDIGO', 'POSICIÓN', 'ACTIVIDAD'];
    }

    /**
     * @param  WeeklyPlanTaskEmployee  $employee
     * @return array<int, string|null>
     */
    public function map($employee): array
    {
        return [
            $employee->name,
            $employee->code,
            $employee->position ?? $employee->catalogPosition?->code,
            $employee->lineActivity?->activity?->name ?? WeeklyPlanTaskProductionControlExport::NO_ACTIVITY,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        $headerRange = 'A1:'.$sheet->getHighestColumn().'1';

        $sheet->getStyle($headerRange)->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::HEADER_FILL_COLOR]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle($sheet->calculateWorksheetDimension())
            ->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        $sheet->setAutoFilter($headerRange);
        $sheet->freezePane('A2');

        return [];
    }
}
