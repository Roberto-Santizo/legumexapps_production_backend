<?php

namespace App\Exports;

use App\Models\DraftWeeklyPlanTask;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DraftWeeklyPlanTasksExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping, WithStrictNullComparison, WithStyles
{
    private const HEADER_FILL_COLOR = 'FFA9D08E';

    private const HEADER_FONT_COLOR = 'FF000000';

    private const HEADER_BORDER_COLOR = 'FFC6E0B4';

    /**
     * @param  Collection<int, DraftWeeklyPlanTask>  $tasks
     */
    public function __construct(private Collection $tasks) {}

    /**
     * @return Collection<int, DraftWeeklyPlanTask>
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
            'SKU',
            'PRODUCTO',
            'LINEA',
            'TOTAL LIBRAS',
            'PRESENTACION',
            'TOTAL CAJAS',
            'PALLETS',
            'DESTINO',
            'CLIENTE',
        ];
    }

    /**
     * @param  DraftWeeklyPlanTask  $task
     * @return array<int, mixed>
     */
    public function map($task): array
    {
        $sku = $task->sku;

        return [
            $sku->code,
            $sku->product_name,
            $task->line?->name,
            round($task->boxes * ($sku->presentation ?? 0), 2),
            $sku->presentation,
            $task->boxes,
            $sku->boxes_per_pallet ? round($task->boxes / $sku->boxes_per_pallet, 2) : 0,
            $task->destination,
            $sku->client?->name,
        ];
    }

    /**
     * Encabezados en verde suave.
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
}
