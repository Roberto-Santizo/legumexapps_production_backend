<?php

namespace App\Exports;

use App\Enums\CaptureFieldDataType;
use App\Enums\CaptureType;
use App\Models\CaptureField;
use App\Models\LineActivity;
use App\Models\WeeklyPlanTask;
use App\Models\WeeklyPlanTaskEmployee;
use App\Models\WeeklyPlanTaskGrnRecord;
use App\Models\WeeklyPlanTaskProductRecord;
use App\Models\WeeklyPlanTaskTimeout;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithPreCalculateFormulas;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * "Control de Unidades de Producción" de una tarea: encabezado, tripulación, producción de la línea según su
 * capture_type, tiempos ineficientes y material de empaque. El layout se arma desde código en AfterSheet.
 * Una segunda hoja lleva el detalle de la tripulación (WeeklyPlanTaskCrewExport). Las fórmulas se guardan ya calculadas
 * para que los totales se vean también en la Vista protegida de Excel y en visores que no recalculan.
 */
class WeeklyPlanTaskProductionControlExport implements WithEvents, WithMultipleSheets, WithPreCalculateFormulas, WithTitle
{
    private const FIRST_COLUMN = 2;

    private const MIN_LAST_COLUMN = 8;

    private const DATE_FORMAT = 'dd-mm-yyyy';

    private const DATETIME_FORMAT = 'dd-mm-yyyy hh:mm';

    private const DATETIME_SECONDS_FORMAT = 'dd-mm-yyyy hh:mm:ss';

    private const TIME_FORMAT = 'hh:mm';

    private const DURATION_FORMAT = '[h]:mm:ss';

    private const INTEGER_FORMAT = '0';

    private const DECIMAL_FORMAT = '0.00';

    private const PERCENTAGE_FORMAT = '0.00%';

    private const SECTION_FILL_COLOR = 'FFD9D9D9';

    private const TABLE_HEADER_FILL_COLOR = 'FFBDD7EE';

    private const NO_OPERATION_DATE = 'SIN PROGRAMACIÓN';

    private const HEADER_LAST_ROW = 11;

    private const OPEN_TIMEOUT = 'EN CURSO';

    private const UNCLOSED_TIMEOUT = 'SIN CIERRE';

    public const NO_ACTIVITY = 'SIN ACTIVIDAD';

    /**
     * Claves de producción numéricas que no tiene sentido sumar en la fila TOTAL.
     */
    private const NON_SUMMABLE_KEYS = ['pallet_number', 'recovery_pct', 'overripe_pct', 'rejection_pct'];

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
     * Esta misma clase arma la hoja principal; la segunda es el detalle de la tripulación.
     *
     * @return array<int, object>
     */
    public function sheets(): array
    {
        return [$this, new WeeklyPlanTaskCrewExport($this->task->employees)];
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
        $productionColumns = $this->productionColumns();
        $lastColumn = max(self::MIN_LAST_COLUMN, self::FIRST_COLUMN + count($productionColumns) - 1);

        $this->writeTitle($sheet, $lastColumn);
        $this->writeHeader($sheet);

        $row = self::HEADER_LAST_ROW + 2;
        $row = $this->writeCrewSection($sheet, $row);
        $row = $this->writeProductionSection($sheet, $row, $productionColumns);
        $row = $this->writeTimeoutsSection($sheet, $row);
        $this->writePackingMaterialSection($sheet, $row);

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

    /**
     * Columnas de producción: HORA (created_at de la toma) seguida de los LineField de la línea en su orden o,
     * si no tiene, los campos de sistema de su capture_type más observaciones. En líneas product van primero los
     * campos fijos del GRN (WeeklyPlanTaskGrnRecord::HEADER_FIELDS) y luego los del producto (item) de la línea, y
     * la materia prima se pinta como texto.
     *
     * @return array<int, array{label: string, key: string, is_system: bool, data_type: CaptureFieldDataType}>
     */
    private function productionColumns(): array
    {
        $columns = $this->lineProductionColumns();

        if ($this->task->performance?->line?->capture_type !== CaptureType::Product) {
            return $columns;
        }

        [$timeColumn, $fieldColumns] = [array_slice($columns, 0, 1), array_slice($columns, 1)];

        $headerColumns = array_map(
            fn (string $key, array $field): array => ['label' => $field['label'], 'key' => $key, 'is_system' => true, 'data_type' => $field['data_type']],
            array_keys(WeeklyPlanTaskGrnRecord::HEADER_FIELDS),
            WeeklyPlanTaskGrnRecord::HEADER_FIELDS,
        );

        $itemColumns = array_map(
            fn (array $column): array => $column['key'] === 'raw_material_id' ? [...$column, 'data_type' => CaptureFieldDataType::Text] : $column,
            array_values(array_filter(
                $fieldColumns,
                fn (array $column): bool => WeeklyPlanTaskGrnRecord::captureLevel($column['key']) === WeeklyPlanTaskGrnRecord::LEVEL_ITEM
            ))
        );

        return [...$timeColumn, ...$headerColumns, ...$itemColumns];
    }

    /**
     * @return array<int, array{label: string, key: string, is_system: bool, data_type: CaptureFieldDataType}>
     */
    private function lineProductionColumns(): array
    {
        $line = $this->task->performance?->line;

        if ($line === null) {
            return [];
        }

        $timeColumn = ['label' => 'HORA', 'key' => 'created_at', 'is_system' => true, 'data_type' => CaptureFieldDataType::Time];

        if ($line->lineFields->isNotEmpty()) {
            return [$timeColumn, ...$line->lineFields
                ->filter(fn ($lineField): bool => $lineField->captureField !== null)
                ->map(fn ($lineField): array => [
                    'label' => filled($lineField->label) ? $lineField->label : $lineField->captureField->label,
                    'key' => $lineField->captureField->key,
                    'is_system' => $lineField->captureField->is_system,
                    'data_type' => $lineField->captureField->data_type,
                ])
                ->values()
                ->all()];
        }

        return [$timeColumn, ...CaptureField::query()
            ->where('is_system', true)
            ->where(function ($query) use ($line): void {
                $query->where('capture_type', $line->capture_type)
                    ->orWhere(fn ($observations) => $observations->whereNull('capture_type')->where('key', 'observations'));
            })
            ->orderBy('id')
            ->get()
            ->map(fn (CaptureField $captureField): array => [
                'label' => $captureField->label,
                'key' => $captureField->key,
                'is_system' => $captureField->is_system,
                'data_type' => $captureField->data_type,
            ])
            ->all()];
    }

    /**
     * Sección 1: una fila por actividad de la tripulación con su cantidad de personal asignado a la tarea.
     */
    private function writeCrewSection(Worksheet $sheet, int $row): int
    {
        $headings = ['ACTIVIDAD', '# PERSONAL ASIGNADO'];
        $lastColumn = self::FIRST_COLUMN + count($headings) - 1;

        $this->writeSectionTitle($sheet, $row, $lastColumn, trim("1. TRIPULACIÓN {$this->task->performance?->line?->name}"));
        $headerRow = $row + 2;
        $this->writeTableHeader($sheet, $headerRow, $headings);

        $currentRow = $headerRow;
        foreach ($this->crewRows() as $crewRow) {
            $currentRow++;
            $this->writeValue($sheet, $this->cell(self::FIRST_COLUMN, $currentRow), $crewRow['activity']);
            $this->writeValue($sheet, $this->cell(self::FIRST_COLUMN + 1, $currentRow), $crewRow['assigned'], self::INTEGER_FORMAT);
        }

        $this->styleTable($sheet, $headerRow, $currentRow, $lastColumn, hasTotalRow: false);

        return $currentRow + 2;
    }

    /**
     * Actividades de la línea (también las que no tienen personal) más las de otras líneas que tenga el personal de la
     * tarea, ordenadas por nombre. El personal sin actividad se cuenta al final en SIN ACTIVIDAD.
     *
     * @return Collection<int, array{activity: string, assigned: int}>
     */
    private function crewRows(): Collection
    {
        [$withActivity, $withoutActivity] = $this->task->employees
            ->partition(fn (WeeklyPlanTaskEmployee $employee): bool => $employee->lineActivity !== null);
        $assignedByActivity = $withActivity->countBy(fn (WeeklyPlanTaskEmployee $employee): int => $employee->lineActivity->activity_id);

        $rows = collect($this->task->performance?->line?->lineActivities)
            ->concat($withActivity->pluck('lineActivity'))
            ->unique('activity_id')
            ->map(fn (LineActivity $lineActivity): array => [
                'activity' => $lineActivity->activity->name,
                'assigned' => $assignedByActivity->get($lineActivity->activity_id, 0),
            ])
            ->sortBy('activity')
            ->values();

        return $withoutActivity->isEmpty()
            ? $rows
            : $rows->push(['activity' => self::NO_ACTIVITY, 'assigned' => $withoutActivity->count()]);
    }

    /**
     * Sección 2: una fila por toma de la relación del capture_type de la línea, más la fila TOTAL.
     *
     * @param  array<int, array{label: string, key: string, is_system: bool, data_type: CaptureFieldDataType}>  $columns
     */
    private function writeProductionSection(Worksheet $sheet, int $row, array $columns): int
    {
        $lastColumn = max(self::FIRST_COLUMN, self::FIRST_COLUMN + count($columns) - 1);
        $captureType = $this->task->performance?->line?->capture_type;
        $records = match ($captureType) {
            null => collect(),
            CaptureType::Product => $this->productRows(),
            default => $this->task->getRelation($captureType->recordsRelation()),
        };

        $this->writeSectionTitle($sheet, $row, $lastColumn, '2. PRODUCCIÓN LÍNEA');
        $headerRow = $row + 2;
        $this->writeTableHeader($sheet, $headerRow, array_column($columns, 'label'));

        $currentRow = $headerRow + 1;
        foreach ($records as $record) {
            foreach ($columns as $index => $column) {
                $value = $captureType === CaptureType::Product
                    ? $this->productValue($record, $column)
                    : ($column['is_system'] ? $record->getAttribute($column['key']) : ($record->extra_values[$column['key']] ?? null));

                $this->writeTypedValue($sheet, $this->cell(self::FIRST_COLUMN + $index, $currentRow), $value, $column['data_type']);
            }
            $currentRow++;
        }

        $totalRow = $currentRow;
        foreach ($columns as $index => $column) {
            $isNumeric = in_array($column['data_type'], [CaptureFieldDataType::Integer, CaptureFieldDataType::Number], true);

            if (! $isNumeric || in_array($column['key'], self::NON_SUMMABLE_KEYS, true)) {
                continue;
            }

            $columnIndex = self::FIRST_COLUMN + $index;
            $format = $column['data_type'] === CaptureFieldDataType::Integer ? self::INTEGER_FORMAT : self::DECIMAL_FORMAT;

            if ($captureType === CaptureType::Product && WeeklyPlanTaskGrnRecord::captureLevel($column['key']) === WeeklyPlanTaskGrnRecord::LEVEL_HEADER) {
                $this->writeGrnTotal($sheet, $columnIndex, $totalRow, $records, $column['key'], $format);

                continue;
            }

            $this->writeSumFormula($sheet, $columnIndex, $headerRow, $totalRow, $format);
        }
        $this->writeTotalLabel($sheet, $totalRow);

        $this->styleTable($sheet, $headerRow, $totalRow, $lastColumn);

        return $totalRow + 2;
    }

    /**
     * Una fila por producto de cada GRN de la tarea, con su GRN para repetir los campos del encabezado.
     *
     * @return Collection<int, WeeklyPlanTaskProductRecord>
     */
    private function productRows(): Collection
    {
        return $this->task->grnRecords->flatMap(
            fn (WeeklyPlanTaskGrnRecord $grnRecord) => $grnRecord->products->each(fn (WeeklyPlanTaskProductRecord $product) => $product->setRelation('grnRecord', $grnRecord))
        );
    }

    /**
     * Valor de una columna para un producto: HORA y campos header salen del GRN, materia prima y recipiente como su nombre.
     *
     * @param  array{label: string, key: string, is_system: bool, data_type: CaptureFieldDataType}  $column
     */
    private function productValue(WeeklyPlanTaskProductRecord $product, array $column): mixed
    {
        $key = $column['key'];

        return match (true) {
            $key === 'created_at', WeeklyPlanTaskGrnRecord::captureLevel($key) === WeeklyPlanTaskGrnRecord::LEVEL_HEADER => $product->grnRecord->getAttribute($key),
            $key === 'raw_material_id' => $product->rawMaterial?->product_name,
            $key === 'recipient_id' => $product->recipient?->name,
            $column['is_system'] => $product->getAttribute($key),
            default => $product->extra_values[$key] ?? null,
        };
    }

    /**
     * Sección 3: una fila por tiempo muerto de la tarea (ya ordenados por inicio), también los que no se han cerrado, más
     * la fila TOTAL. Se muestran segundos porque un tiempo corto en horas decimales se vería como 0.00.
     */
    private function writeTimeoutsSection(Worksheet $sheet, int $row): int
    {
        $headings = ['DESCRIPCIÓN', 'HORA INICIO', 'HORA FIN', 'TIEMPO HORAS', 'OBSERVACIONES'];
        $lastColumn = self::FIRST_COLUMN + count($headings) - 1;
        $hoursColumn = self::FIRST_COLUMN + 3;

        $this->writeSectionTitle($sheet, $row, $lastColumn, '3. TIEMPOS INEFICIENTES');
        $headerRow = $row + 2;
        $this->writeTableHeader($sheet, $headerRow, $headings);

        $openLabel = $this->task->end_date ? self::UNCLOSED_TIMEOUT : self::OPEN_TIMEOUT;

        $currentRow = $headerRow + 1;
        foreach ($this->task->timeouts as $timeout) {
            $this->writeValue($sheet, $this->cell(self::FIRST_COLUMN, $currentRow), $timeout->timeout?->name);
            $this->writeValue($sheet, $this->cell(self::FIRST_COLUMN + 1, $currentRow), $this->toExcelDateTime($timeout->start_date), self::DATETIME_SECONDS_FORMAT);
            $this->writeValue($sheet, $this->cell(self::FIRST_COLUMN + 2, $currentRow), $this->toExcelDateTime($timeout->end_date) ?? $openLabel, self::DATETIME_SECONDS_FORMAT);
            $this->writeValue($sheet, $this->cell($hoursColumn, $currentRow), $this->timeoutDuration($timeout), self::DURATION_FORMAT);
            $this->writeValue($sheet, $this->cell(self::FIRST_COLUMN + 4, $currentRow), $timeout->observation);
            $currentRow++;
        }

        $totalRow = $currentRow;
        $this->writeSumFormula($sheet, $hoursColumn, $headerRow, $totalRow, self::DURATION_FORMAT);
        $this->writeTotalLabel($sheet, $totalRow);

        $this->styleTable($sheet, $headerRow, $totalRow, $lastColumn);

        return $totalRow + 2;
    }

    /**
     * Duración como fracción del día de Excel. Un tiempo sin cierre cuenta hasta el fin de la tarea o, si sigue en
     * progreso, hasta el momento de la descarga.
     */
    private function timeoutDuration(WeeklyPlanTaskTimeout $timeout): float
    {
        $endDate = $timeout->end_date ?? $this->toCarbon($this->task->end_date) ?? now();

        return max($timeout->start_date->diffInSeconds($endDate), 0) / 86400;
    }

    /**
     * Sección 4: una fila por item de la receta de empaque del SKU. CONSUMO es la receta por las cajas consumidas; los
     * daños y el tipo se llenan a mano y % DESPERDICIO se recalcula con fórmula.
     */
    private function writePackingMaterialSection(Worksheet $sheet, int $row): int
    {
        $headings = ['CÓDIGO', 'DESCRIPCIÓN', 'TIPO', 'CONSUMO', 'DAÑO EN LÍNEA', 'DAÑO DE FÁBRICA', '% DESPERDICIO'];
        $lastColumn = self::FIRST_COLUMN + count($headings) - 1;
        $sku = $this->task->performance?->sku;
        $recipeItems = $sku?->packingMaterialItems ?? collect();
        $boxes = $this->consumedBoxes();

        $this->writeSectionTitle($sheet, $row, $lastColumn, '4. MATERIAL DE EMPAQUE');
        $headerRow = $row + 2;
        $this->writeTableHeader($sheet, $headerRow, $headings);

        $currentRow = $headerRow;
        foreach ($recipeItems as $recipeItem) {
            $currentRow++;
            $consumptionCell = $this->cell(self::FIRST_COLUMN + 3, $currentRow);
            $lineDamageCell = $this->cell(self::FIRST_COLUMN + 4, $currentRow);
            $factoryDamageCell = $this->cell(self::FIRST_COLUMN + 5, $currentRow);
            $wasteCell = $this->cell(self::FIRST_COLUMN + 6, $currentRow);

            $this->writeValue($sheet, $this->cell(self::FIRST_COLUMN, $currentRow), $recipeItem->item?->code);
            $this->writeValue($sheet, $this->cell(self::FIRST_COLUMN + 1, $currentRow), $recipeItem->item?->name);
            $this->writeValue($sheet, $consumptionCell, $this->calculateConsumption($boxes, $recipeItem->items_per_box), self::DECIMAL_FORMAT);
            $sheet->getStyle($this->range(self::FIRST_COLUMN + 4, $currentRow, self::FIRST_COLUMN + 5, $currentRow))
                ->getNumberFormat()->setFormatCode(self::DECIMAL_FORMAT);
            $sheet->setCellValue($wasteCell, "=IFERROR(({$lineDamageCell}+{$factoryDamageCell})/{$consumptionCell},\"\")");
            $sheet->getStyle($wasteCell)->getNumberFormat()->setFormatCode(self::PERCENTAGE_FORMAT);
        }

        $this->styleTable($sheet, $headerRow, $currentRow, $lastColumn, hasTotalRow: false);

        return $currentRow + 2;
    }

    /**
     * Cajas que consumieron material: las producidas si la tarea está finalizada; si no, las registradas hasta el momento
     * en las tomas, con la misma conversión que el cierre de la tarea (en lotes, libras recortadas / presentación). Las
     * líneas product no registran cajas, así que usan las planificadas.
     */
    private function consumedBoxes(): int|float
    {
        if ($this->task->status == WeeklyPlanTask::STATUS_FINISHED && $this->task->produced_boxes !== null) {
            return (float) $this->task->produced_boxes;
        }

        $presentation = (float) $this->task->performance?->sku?->presentation;

        return match ($this->task->performance?->line?->capture_type) {
            CaptureType::Pallet => $this->task->performanceRecords->sum(fn ($record): float => (float) $record->boxes),
            CaptureType::Lot => $presentation > 0
                ? round($this->task->lotRecords->sum(fn ($record): float => (float) $record->trimmed_lbs) / $presentation)
                : 0,
            default => (float) $this->task->boxes,
        };
    }

    /**
     * Misma fórmula que `quantity` de WeeklyPlanTaskPackingMaterialItemResource, redondeada a 2 decimales;
     * `null` si el item no define artículos por caja.
     */
    private function calculateConsumption(mixed $boxes, mixed $itemsPerBox): ?float
    {
        if ($itemsPerBox === null || (int) $itemsPerBox === 0) {
            return null;
        }

        return round((float) ($boxes ?? 0) * (int) $itemsPerBox, 2);
    }

    /**
     * Escribe el valor de una toma con el formato de su data_type; si no coincide con el tipo, queda como texto.
     */
    private function writeTypedValue(Worksheet $sheet, string $coordinate, mixed $value, CaptureFieldDataType $dataType): void
    {
        if ($value === null || $value === '') {
            return;
        }

        match ($dataType) {
            CaptureFieldDataType::Integer => $this->writeValue($sheet, $coordinate, $this->toNumber($value), self::INTEGER_FORMAT),
            CaptureFieldDataType::Number => $this->writeValue($sheet, $coordinate, $this->toNumber($value), self::DECIMAL_FORMAT),
            CaptureFieldDataType::Date => $this->writeValue($sheet, $coordinate, $this->toExcelDate($value), self::DATE_FORMAT),
            CaptureFieldDataType::Time => $this->writeValue($sheet, $coordinate, $this->toExcelTime($value), self::TIME_FORMAT),
            CaptureFieldDataType::Boolean => $this->writeValue($sheet, $coordinate, $this->toBooleanLabel($value)),
            default => $this->writeValue($sheet, $coordinate, is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE)),
        };
    }

    private function writeSectionTitle(Worksheet $sheet, int $row, int $lastColumn, string $title): void
    {
        $range = $this->range(self::FIRST_COLUMN, $row, $lastColumn, $row);

        if ($lastColumn > self::FIRST_COLUMN) {
            $sheet->mergeCells($range);
        }

        $sheet->setCellValue($this->cell(self::FIRST_COLUMN, $row), $title);
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::SECTION_FILL_COLOR]],
        ]);
    }

    /**
     * @param  array<int, string>  $headings
     */
    private function writeTableHeader(Worksheet $sheet, int $row, array $headings): void
    {
        foreach ($headings as $index => $heading) {
            $sheet->setCellValueExplicit($this->cell(self::FIRST_COLUMN + $index, $row), $heading, DataType::TYPE_STRING);
        }

        $lastColumn = max(self::FIRST_COLUMN, self::FIRST_COLUMN + count($headings) - 1);
        $sheet->getStyle($this->range(self::FIRST_COLUMN, $row, $lastColumn, $row))->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::TABLE_HEADER_FILL_COLOR]],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
        ]);
    }

    /**
     * `=SUM` sobre las filas de datos; sin datos suma solo la fila de encabezados (texto), que da 0 sin referencia circular.
     */
    private function writeSumFormula(Worksheet $sheet, int $column, int $headerRow, int $totalRow, string $format): void
    {
        $hasData = $totalRow > $headerRow + 1;
        $fromRow = $hasData ? $headerRow + 1 : $headerRow;
        $toRow = $hasData ? $totalRow - 1 : $headerRow;
        $columnLetter = Coordinate::stringFromColumnIndex($column);
        $coordinate = $this->cell($column, $totalRow);

        $sheet->setCellValue($coordinate, "=SUM({$columnLetter}{$fromRow}:{$columnLetter}{$toRow})");
        $sheet->getStyle($coordinate)->getNumberFormat()->setFormatCode($format);
    }

    /**
     * TOTAL de una columna del GRN en líneas product: sus valores se repiten en cada fila de producto, así que se suma
     * una sola vez por GRN (los que aparecen en la tabla) y se escribe como valor en lugar de =SUM().
     *
     * @param  Collection<int, WeeklyPlanTaskProductRecord>  $products
     */
    private function writeGrnTotal(Worksheet $sheet, int $column, int $totalRow, Collection $products, string $key, string $format): void
    {
        $total = $products
            ->map(fn (WeeklyPlanTaskProductRecord $product) => $product->grnRecord)
            ->unique('id')
            ->sum(fn (WeeklyPlanTaskGrnRecord $grnRecord) => (float) $grnRecord->getAttribute($key));

        $this->writeValue($sheet, $this->cell($column, $totalRow), $total, $format);
    }

    private function writeTotalLabel(Worksheet $sheet, int $row): void
    {
        $sheet->setCellValueExplicit($this->cell(self::FIRST_COLUMN, $row), 'TOTAL', DataType::TYPE_STRING);
    }

    /**
     * Bordes en toda la tabla y negrita en la fila TOTAL (si la hay).
     */
    private function styleTable(Worksheet $sheet, int $headerRow, int $lastRow, int $lastColumn, bool $hasTotalRow = true): void
    {
        $sheet->getStyle($this->range(self::FIRST_COLUMN, $headerRow, $lastColumn, $lastRow))
            ->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        if ($hasTotalRow) {
            $sheet->getStyle($this->range(self::FIRST_COLUMN, $lastRow, $lastColumn, $lastRow))->getFont()->setBold(true);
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

    private function toExcelDate(mixed $value): float|string|null
    {
        $date = $this->toCarbon($value);

        if ($date === null) {
            return (string) $value;
        }

        return Date::dateTimeToExcel($date->copy()->startOfDay());
    }

    /**
     * Hora `HH:MM[:SS]` como fracción del día de Excel; cualquier otro valor queda como texto.
     */
    private function toExcelTime(mixed $value): float|string
    {
        if ($value instanceof \DateTimeInterface) {
            $value = $value->format('H:i:s');
        }

        if (! is_string($value) || ! preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?/', trim($value), $matches)) {
            return (string) $value;
        }

        return ((int) $matches[1] * 3600 + (int) $matches[2] * 60 + (int) ($matches[3] ?? 0)) / 86400;
    }

    private function toBooleanLabel(mixed $value): string
    {
        $boolean = is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($boolean === null) {
            return (string) $value;
        }

        return $boolean ? 'SÍ' : 'NO';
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
