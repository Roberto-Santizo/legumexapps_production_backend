<?php

namespace App\Exports;

use App\Models\WeeklyPlanTask;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * "Control de Unidades de Producción" de una tarea: encabezado, producción de la línea según su capture_type,
 * tiempos ineficientes y material de empaque. El layout se arma desde código en AfterSheet.
 */
class WeeklyPlanTaskProductionControlExport implements WithEvents, WithTitle
{
    private const FIRST_COLUMN = 2;

    private const MIN_LAST_COLUMN = 8;

    private const DATE_FORMAT = 'dd-mm-yyyy';

    private const DATETIME_FORMAT = 'dd-mm-yyyy hh:mm';

    private const TIME_FORMAT = 'hh:mm';

    private const INTEGER_FORMAT = '0';

    private const DECIMAL_FORMAT = '0.00';

    private const PERCENTAGE_FORMAT = '0.00%';

    private const SECTION_FILL_COLOR = 'FFD9D9D9';

    private const TABLE_HEADER_FILL_COLOR = 'FFBDD7EE';

    private const NO_OPERATION_DATE = 'SIN PROGRAMACIÓN';

    public function __construct(private WeeklyPlanTask $task) {}

    /**
     * Nombre del archivo: `Control de Producción {line.name} {dd-mm-yyyy}.xlsx`, sin caracteres inválidos.
     */
    public static function fileName(WeeklyPlanTask $task): string
    {
        $lineName = str_replace(['\\', '/', ':', '*', '?', '"', '<', '>', '|'], '-', (string) $task->performance?->line?->name);
        $date = $task->operation_date?->format('d-m-Y') ?? self::NO_OPERATION_DATE;

        return Str::squish("Control de Producción {$lineName} {$date}").'.xlsx';
    }

    /**
     * Nombre de la hoja: código de la línea sin caracteres inválidos, máximo 31 caracteres.
     */
    public function title(): string
    {
        $title = Str::substr(str_replace(['[', ']', ':', '*', '?', '/', '\\'], '', (string) $this->task->performance?->line?->code), 0, 31);

        return $title !== '' ? $title : 'Control de Producción';
    }

    /**
     * @return array<class-string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => fn (AfterSheet $event) => $this->writeSheet($event->sheet->getDelegate()),
        ];
    }

    private function writeSheet(Worksheet $sheet): void
    {
        $lastColumn = self::MIN_LAST_COLUMN;

        $this->writeTitle($sheet, $lastColumn);
        $this->writeHeader($sheet);
        $this->setColumnWidths($sheet, $lastColumn);
    }

    private function writeTitle(Worksheet $sheet, int $lastColumn): void
    {
        $range = $this->range(self::FIRST_COLUMN, 1, $lastColumn, 1);

        $sheet->mergeCells($range);
        $sheet->setCellValue($this->cell(self::FIRST_COLUMN, 1), 'CONTROL DE UNIDADES DE PRODUCCIÓN');
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'size' => 14],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
    }

    /**
     * Pares etiqueta → valor: bloque izquierdo en B (valor en C:D) y bloque derecho desde E.
     */
    private function writeHeader(Worksheet $sheet): void
    {
        $line = $this->task->performance?->line;
        $sku = $this->task->performance?->sku;

        $this->writeLabel($sheet, 2, 3, 'FECHA:');
        if ($this->task->operation_date) {
            $this->writeHeaderValue($sheet, 3, 4, 3, Date::dateTimeToExcel($this->task->operation_date), self::DATE_FORMAT);
        } else {
            $this->writeHeaderValue($sheet, 3, 4, 3, self::NO_OPERATION_DATE);
        }
        $this->writeLabel($sheet, 5, 3, 'LÍNEA:');
        $this->writeHeaderValue($sheet, 6, 8, 3, $line?->name);

        $this->writeLabel($sheet, 2, 4, 'CÓDIGO PRODUCTO:');
        $this->writeHeaderValue($sheet, 3, 4, 4, $sku?->code);
        $this->writeLabel($sheet, 5, 4, 'CLIENTE:');
        $this->writeHeaderValue($sheet, 6, 8, 4, $sku?->client?->name);

        $this->writeLabel($sheet, 2, 5, 'PRODUCTO:');
        $this->writeHeaderValue($sheet, 3, 4, 5, $sku?->product_name);
        $this->writeLabel($sheet, 5, 5, 'PRESENTACIÓN:');
        $this->writeHeaderValue($sheet, 6, 8, 5, $this->toNumber($sku?->presentation), self::DECIMAL_FORMAT);

        $this->writeLabel($sheet, 2, 6, 'HORA INICIO:');
        $this->writeHeaderValue($sheet, 3, 4, 6, $this->toExcelDateTime($this->task->start_date), self::DATETIME_FORMAT);
        $this->writeLabel($sheet, 5, 6, 'HORA FIN:');
        $this->writeHeaderValue($sheet, 6, 8, 6, $this->toExcelDateTime($this->task->end_date), self::DATETIME_FORMAT);

        $this->writeLabel($sheet, 2, 7, 'TURNO:');
        $this->writeHeaderValue($sheet, 3, 4, 7, $this->toNumber($line?->shift));
        $this->writeLabel($sheet, 5, 7, 'TIPO DE PROCESO:');
        $this->writeHeaderValue($sheet, 6, 8, 7, null);

        $this->writeLabel($sheet, 2, 8, 'AUDITOR DE LÍNEA:');
        $this->writeHeaderValue($sheet, 3, 4, 8, null);

        foreach (['HORA INGRESO TÚNEL:', 'HORA DE INGRESO EMPAQUE DIRECTO:', 'HORA DE INGRESO INSPECCIÓN:'] as $offset => $label) {
            $row = 9 + $offset;

            $this->writeLabel($sheet, 2, $row, $label);
            $this->writeHeaderValue($sheet, 3, 4, $row, null);
            $this->writeLabel($sheet, 5, $row, 'HORA INICIO:');
            $this->writeHeaderValue($sheet, 6, 6, $row, null);
            $this->writeLabel($sheet, 7, $row, 'HORA FIN:');
            $this->writeHeaderValue($sheet, 8, 8, $row, null);
        }
    }

    private function writeLabel(Worksheet $sheet, int $column, int $row, string $label): void
    {
        $sheet->setCellValue($this->cell($column, $row), $label);
        $sheet->getStyle($this->cell($column, $row))->getFont()->setBold(true);
    }

    /**
     * Valor del encabezado combinado sobre [fromColumn, toColumn], con borde inferior para llenarlo a mano.
     */
    private function writeHeaderValue(Worksheet $sheet, int $fromColumn, int $toColumn, int $row, mixed $value, ?string $format = null): void
    {
        $range = $this->range($fromColumn, $row, $toColumn, $row);

        if ($fromColumn !== $toColumn) {
            $sheet->mergeCells($range);
        }

        $this->writeValue($sheet, $this->cell($fromColumn, $row), $value, $format);
        $sheet->getStyle($range)->applyFromArray([
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
    }

    /**
     * Escribe un valor; `null` deja la celda vacía y los textos se guardan como texto explícito.
     */
    private function writeValue(Worksheet $sheet, string $coordinate, mixed $value, ?string $format = null): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (is_string($value)) {
            $sheet->setCellValueExplicit($coordinate, $value, DataType::TYPE_STRING);

            return;
        }

        $sheet->setCellValue($coordinate, $value);

        if ($format !== null) {
            $sheet->getStyle($coordinate)->getNumberFormat()->setFormatCode($format);
        }
    }

    private function setColumnWidths(Worksheet $sheet, int $lastColumn): void
    {
        $sheet->getColumnDimension('A')->setWidth(2);
        $sheet->getColumnDimension('B')->setWidth(36);
        $sheet->getColumnDimension('C')->setWidth(34);

        for ($column = 4; $column <= $lastColumn; $column++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($column))->setWidth(18);
        }
    }

    private function toNumber(mixed $value): int|float|string|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return $value + 0;
        }

        return (string) $value;
    }

    private function toExcelDateTime(mixed $value): float|string|null
    {
        $date = $this->toCarbon($value);

        if ($date === null) {
            return $value === null || $value === '' ? null : (string) $value;
        }

        return Date::dateTimeToExcel($date);
    }

    private function toCarbon(mixed $value): ?CarbonInterface
    {
        if ($value instanceof CarbonInterface) {
            return $value;
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value);
        }

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    private function cell(int $column, int $row): string
    {
        return Coordinate::stringFromColumnIndex($column).$row;
    }

    private function range(int $fromColumn, int $fromRow, int $toColumn, int $toRow): string
    {
        return $this->cell($fromColumn, $fromRow).':'.$this->cell($toColumn, $toRow);
    }
}
