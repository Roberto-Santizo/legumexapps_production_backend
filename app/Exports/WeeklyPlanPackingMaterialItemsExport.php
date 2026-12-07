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
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class WeeklyPlanPackingMaterialItemsExport implements FromCollection, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithMapping, WithStrictNullComparison, WithStyles
{
    private const DECIMAL_FORMAT = '0.00';

    private const HEADER_FILL_COLOR = 'FF4472C4';

    private const HEADER_FONT_COLOR = 'FFFFFFFF';

    private const HEADER_BORDER_COLOR = 'FF8EA9DB';

    /**
     * @param  Collection<int, WeeklyPlanTask>  $tasks
     */
    public function __construct(private Collection $tasks) {}

    /**
     * Aplana tareas → una fila por cada item de empaque del SKU de la tarea, ya ordenadas.
     *
     * @return Collection<int, array{task_id: int, sku_code: ?string, sku_description: ?string, operation_date: ?\DateTimeInterface, material_code: ?string, material_name: ?string, quantity: ?float, destination: ?string}>
     */
    public function collection(): Collection
    {
        return $this->tasks
            ->flatMap(function (WeeklyPlanTask $task): Collection {
                $sku = $task->performance?->sku;

                if (! $sku) {
                    return collect();
                }

                return $sku->packingMaterialItems->map(fn ($recipeItem): array => [
                    'task_id' => $task->id,
                    'sku_code' => $sku->code,
                    'sku_description' => $sku->product_name,
                    'operation_date' => $task->operation_date,
                    'material_code' => $recipeItem->item?->code,
                    'material_name' => $recipeItem->item?->name,
                    'quantity' => $this->calculateQuantity($task->boxes, $sku->presentation, $recipeItem->lbs_per_item),
                    'destination' => $task->performance?->line?->name,
                ]);
            })
            ->sortBy([
                fn (array $a, array $b): int => strcmp((string) $a['sku_code'], (string) $b['sku_code']),
                fn (array $a, array $b): int => strcmp((string) $a['sku_description'], (string) $b['sku_description']),
                fn (array $a, array $b): int => ($a['operation_date'] === null) <=> ($b['operation_date'] === null),
                fn (array $a, array $b): int => $a['operation_date']?->getTimestamp() <=> $b['operation_date']?->getTimestamp(),
                fn (array $a, array $b): int => strcmp((string) $a['material_code'], (string) $b['material_code']),
                fn (array $a, array $b): int => strcmp((string) $a['material_name'], (string) $b['material_name']),
                fn (array $a, array $b): int => ($a['quantity'] === null) <=> ($b['quantity'] === null),
                fn (array $a, array $b): int => $a['quantity'] <=> $b['quantity'],
                fn (array $a, array $b): int => strcmp((string) $a['destination'], (string) $b['destination']),
                fn (array $a, array $b): int => $a['task_id'] <=> $b['task_id'],
            ])
            ->values();
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return [
            'SKU',
            'DESCRIPCIÓN',
            'FECHA DE PLANIFICACIÓN',
            'CÓDIGO MATERIAL',
            'MATERIAL',
            'CANTIDAD',
            'DESTINO',
        ];
    }

    /**
     * @param  array{task_id: int, sku_code: ?string, sku_description: ?string, operation_date: ?\DateTimeInterface, material_code: ?string, material_name: ?string, quantity: ?float, destination: ?string}  $row
     * @return array<int, mixed>
     */
    public function map($row): array
    {
        return [
            $row['sku_code'],
            $row['sku_description'],
            $row['operation_date'] ? Date::dateTimeToExcel($row['operation_date']) : 'SIN PROGRAMACIÓN',
            $row['material_code'],
            $row['material_name'],
            $row['quantity'],
            $row['destination'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function columnFormats(): array
    {
        return [
            'C' => 'dd-mm-yyyy',
            'F' => self::DECIMAL_FORMAT,
        ];
    }

    /**
     * Encabezados con el estilo por defecto de tabla de Excel (Table Style Medium 2).
     *
     * @return array<int, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        $headerRange = 'A1:'.$sheet->getHighestColumn().'1';

        $sheet->getStyle($headerRange)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => self::HEADER_FONT_COLOR]],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['argb' => self::HEADER_FILL_COLOR],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['argb' => self::HEADER_BORDER_COLOR],
                ],
            ],
        ]);

        $sheet->setAutoFilter($headerRange);
        $sheet->freezePane('A2');

        return [];
    }

    /**
     * Misma fórmula que `quantity` de WeeklyPlanTaskPackingMaterialItemResource, redondeada a 2 decimales.
     */
    private function calculateQuantity(mixed $boxes, mixed $presentation, mixed $lbsPerItem): ?float
    {
        if ($lbsPerItem === null || (float) $lbsPerItem == 0.0) {
            return null;
        }

        return round(((float) $boxes * (float) ($presentation ?? 0)) / (float) $lbsPerItem, 2);
    }
}
