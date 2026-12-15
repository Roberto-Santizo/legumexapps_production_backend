<?php

namespace Database\Seeders;

use App\Calculators\LotCalculator;
use App\Calculators\PalletCalculator;
use App\Calculators\ProductCalculator;
use App\Enums\CaptureType;
use App\Models\Line;
use App\Models\LineSku;
use App\Models\PackingMaterial;
use App\Models\Position;
use App\Models\RawMaterial;
use App\Models\Recipient;
use App\Models\Sku;
use App\Models\Timeout;
use App\Models\User;
use App\Models\WeeklyPlan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Operation of the last WEEKS_BACK weeks plus the current one. Each task gets the status its operation date implies:
 * past days finished (5), today in progress (4), tomorrow ready for execution (3) and later days created (1) or with
 * packing material delivered (2). Every task carries what its status requires: packing material delivery (≥ 2), crew
 * (≥ 3), performance records of the line capture family and timeouts (≥ 4), and production totals (5).
 * SKUs without packing or raw material recipe get one.
 *
 * A line that already has tasks in a weekly plan is skipped for that plan, so it can be run more than once.
 * Requires the catalog and the users to be seeded first.
 */
class OperationSeeder extends Seeder
{
    private const RANDOM_SEED = 48;

    private const WEEKS_BACK = 3;

    private const STATUS_CREATED = 1;

    private const STATUS_AWAITING_EMPLOYEES = 2;

    private const STATUS_READY = 3;

    private const STATUS_IN_PROGRESS = 4;

    private const STATUS_FINISHED = 5;

    private const SHIFT_START_HOUR = 6;

    /**
     * Operation days (offset from Monday) of each line's tasks.
     *
     * @var array<string, list<int>>
     */
    private const LINE_DAYS = [
        '2REM5A' => [0, 2, 4],
        '2REM8A' => [1, 3, 5],
        'EJOTERA-1' => [0, 3],
        'EJOTERA-2' => [1, 4],
        'LDCFA' => [0, 2],
        'RFRESCO' => [2, 4],
    ];

    private const MAX_SKUS_PER_LINE = 6;

    private const CREW_POOL_SIZE = 45;

    private const DESTINATIONS = ['MIAMI', 'HOUSTON', 'PHILADELPHIA'];

    private const FIRST_NAMES = ['JUAN', 'MARÍA', 'JOSÉ', 'ANA', 'CARLOS', 'ROSA', 'LUIS', 'MARTA', 'PEDRO', 'GLORIA', 'MIGUEL', 'SANDRA', 'JORGE', 'ELENA', 'MARIO', 'CLAUDIA', 'OSCAR', 'LUCÍA', 'HUGO', 'SONIA'];

    private const LAST_NAMES = ['LÓPEZ', 'GARCÍA', 'PÉREZ', 'MARTÍNEZ', 'HERNÁNDEZ', 'RAMÍREZ', 'CHÁVEZ', 'MORALES', 'CASTILLO', 'XICARÁ', 'SICAJÁ', 'CUXIL', 'AJCÚ', 'PATZÁN', 'MÉNDEZ', 'OROZCO', 'SANTIZO', 'COJ', 'TZOC', 'BOCEL'];

    private const RESPONSABLES = ['MARVIN COJ', 'ERICK PATZÁN', 'WENDY CHÁVEZ', 'ROLANDO AJCÚ'];

    /**
     * Timeouts that happen in almost every shift, and the occasional ones.
     */
    private const ROUTINE_TIMEOUTS = ['ARANQUE', 'ALIMENTACIÓN', 'LIMPIEZA FINAL DE TURNO', 'CAMBIO DE CODIGO'];

    private const OCCASIONAL_TIMEOUTS = ['FALLAS EN MAQUINARIA', 'FALTA DE MATERIA PRIMA', 'FALTA DE MATERIAL DE EMPAQUE', 'REUNIÓN CON PERSONAL', 'DESVIACIONES DE CALIDAD', 'FALTA DE ENERGÍA ELÉCTRICA'];

    private const OBSERVATIONS = [
        'Se trabajó con producto de calibre irregular, se reforzó la clasificación.',
        'Ingreso tardío de materia prima, la línea arrancó con retraso.',
        'Se cambió el lote de cajas a media jornada.',
        'Personal de apoyo prestado de otra línea durante la tarde.',
        'Calidad solicitó reproceso de una tarima por peso bajo.',
        'Sin novedades durante el turno.',
    ];

    private Randomizer $random;

    private CarbonImmutable $now;

    private int $userId;

    /**
     * @var array<string, int> timeout name => id
     */
    private array $timeoutIds;

    /**
     * Employees of each line, reused week after week.
     *
     * @var array<string, list<array{code: string, name: string}>>
     */
    private array $crewPools = [];

    private Recipient $recipient;

    public function __construct(
        private PalletCalculator $palletCalculator,
        private LotCalculator $lotCalculator,
        private ProductCalculator $productCalculator,
    ) {}

    public function run(): void
    {
        $this->random = new Randomizer(new Mt19937(self::RANDOM_SEED));
        $this->now = CarbonImmutable::now();

        $userId = User::where('username', 'admin')->value('id') ?? User::value('id');

        if (! $userId) {
            $this->command?->warn('No hay usuarios, se omite la operación.');

            return;
        }

        $this->userId = $userId;
        $this->timeoutIds = Timeout::pluck('id', 'name')->all();
        $this->recipient = Recipient::firstOrCreate(['name' => 'Canasta'], ['weight' => 2.5, 'created_by' => $userId]);

        $lines = Line::with('lineFields.captureField')->whereIn('code', array_keys(self::LINE_DAYS))->get()->keyBy('code');

        DB::transaction(function () use ($lines): void {
            $lineSkus = $this->usableLineSkus($lines);
            $sequence = 0;

            for ($weeksAgo = self::WEEKS_BACK; $weeksAgo >= 0; $weeksAgo--) {
                $monday = $this->now->startOfWeek()->subWeeks($weeksAgo);
                $weeklyPlan = WeeklyPlan::firstOrCreate(['week' => $monday->isoWeek(), 'year' => $monday->isoWeekYear()]);

                foreach ($lineSkus as $code => $skus) {
                    $sequence = $this->seedLine($weeklyPlan, $lines->get($code), $skus, $monday, $sequence);
                }
            }
        });
    }

    /**
     * Usable SKUs of each configured line, with their recipes guaranteed.
     *
     * @param  Collection<string, Line>  $lines
     * @return array<string, Collection<int, LineSku>>
     */
    private function usableLineSkus(Collection $lines): array
    {
        $lineSkus = [];

        foreach (array_keys(self::LINE_DAYS) as $code) {
            $line = $lines->get($code);

            if (! $line) {
                $this->command?->warn("La línea {$code} no existe, se omite.");

                continue;
            }

            $skus = $this->lineSkus($line);

            if ($skus->isEmpty()) {
                $this->command?->warn("La línea {$code} no tiene SKUs utilizables, se omite.");

                continue;
            }

            $skus->each(fn (LineSku $lineSku) => $this->ensureRecipes($lineSku->sku));
            $lineSkus[$code] = $skus;
        }

        return $lineSkus;
    }

    /**
     * Active SKUs of the line able to size a task, those with activity quotas first. Pallet lines also need boxes per pallet.
     *
     * @return Collection<int, LineSku>
     */
    private function lineSkus(Line $line): Collection
    {
        return LineSku::with(['sku', 'lineSkuActivities', 'positions'])
            ->withCount('lineSkuActivities')
            ->where('line_id', $line->id)
            ->where('status', true)
            ->where('lbs_performance', '>', 0)
            ->whereHas('sku', function ($query) use ($line): void {
                $query->where('presentation', '>', 0);

                if ($line->capture_type === CaptureType::Pallet) {
                    $query->where('boxes_per_pallet', '>', 0);
                }
            })
            ->orderByDesc('line_sku_activities_count')
            ->orderBy('id')
            ->limit(self::MAX_SKUS_PER_LINE)
            ->get();
    }

    /**
     * @param  Collection<int, LineSku>  $lineSkus
     */
    private function seedLine(WeeklyPlan $weeklyPlan, Line $line, Collection $lineSkus, CarbonImmutable $monday, int $sequence): int
    {
        $alreadySeeded = $weeklyPlan->tasks()
            ->whereHas('performance', fn ($query) => $query->where('line_id', $line->id))
            ->exists();

        if ($alreadySeeded) {
            return $sequence;
        }

        foreach (self::LINE_DAYS[$line->code] as $dayOffset) {
            $this->seedTask($weeklyPlan, $line, $lineSkus[$sequence % $lineSkus->count()], $monday->addDays($dayOffset), $sequence);
            $sequence++;
        }

        return $sequence;
    }

    /**
     * Task sized for a 6–10 hour shift, computed as WeeklyPlanTasksService::createWeeklyPlanTask does, carried up to
     * the status of its operation date.
     */
    private function seedTask(WeeklyPlan $weeklyPlan, Line $line, LineSku $lineSku, CarbonImmutable $operationDate, int $sequence): void
    {
        $sku = $lineSku->sku;
        $boxesPerPallet = (int) $sku->boxes_per_pallet;
        $targetPounds = $this->random->getFloat(6, 10) * $lineSku->lbs_performance;

        $boxes = $line->capture_type === CaptureType::Pallet
            ? max(1, (int) floor($targetPounds / ($boxesPerPallet * $sku->presentation))) * $boxesPerPallet
            : max(1, (int) round($targetPounds / $sku->presentation));

        $hours = $boxes * $sku->presentation / $lineSku->lbs_performance;
        $destination = self::DESTINATIONS[$sequence % count(self::DESTINATIONS)];
        $plannedAt = $operationDate->startOfWeek()->subDays(2)->setTime(15, 0);
        $status = $this->statusFor($operationDate);

        $taskId = DB::table('weekly_plan_tasks')->insertGetId([
            'boxes' => $boxes,
            'pallets' => $boxesPerPallet ? $boxes / $boxesPerPallet : 0,
            'hours' => $hours,
            'destination' => $destination,
            'operation_date' => $operationDate,
            'weekly_plan_id' => $weeklyPlan->id,
            'line_sku_id' => $lineSku->id,
            'status' => $status,
            'created_by' => $this->userId,
            'created_at' => $plannedAt,
            'updated_at' => $plannedAt,
        ]);

        $this->insertRow('weekly_plan_task_logs', [
            'weekly_plan_task_id' => $taskId,
            'user_id' => $this->userId,
            'event' => 'created',
        ], $plannedAt);

        if ($status >= self::STATUS_AWAITING_EMPLOYEES) {
            $deliveredAt = $this->notAfterNow($operationDate->subDay()->setTime(16, $this->random->getInt(0, 59)));
            $this->deliverPackingMaterial($taskId, $sku, $boxes, $destination, $deliveredAt);
        }

        if ($status >= self::STATUS_READY) {
            $assignedAt = $this->notAfterNow($operationDate->subDay()->setTime(17, $this->random->getInt(0, 59)));
            $this->assignCrew($taskId, $line, $lineSku, $assignedAt);
        }

        if ($status >= self::STATUS_IN_PROGRESS) {
            $this->runTask($taskId, $line, $sku, $boxes, $hours, $operationDate, $status);
        }
    }

    private function statusFor(CarbonImmutable $operationDate): int
    {
        $today = $this->now->startOfDay();

        return match (true) {
            $operationDate->lt($today) => self::STATUS_FINISHED,
            $operationDate->eq($today) => self::STATUS_IN_PROGRESS,
            $operationDate->eq($today->addDay()) => self::STATUS_READY,
            default => $this->random->getInt(0, 1) ? self::STATUS_AWAITING_EMPLOYEES : self::STATUS_CREATED,
        };
    }

    /**
     * Production of a started task: records of the line capture family and timeouts between its start and its end
     * (now, when still in progress), and the closing totals as WeeklyPlanTasksService::endWeeklyPlanTask computes them.
     */
    private function runTask(int $taskId, Line $line, Sku $sku, int $boxes, float $hours, CarbonImmutable $operationDate, int $status): void
    {
        $isFinished = $status === self::STATUS_FINISHED;

        $startDate = $isFinished
            ? $operationDate->setTime(self::SHIFT_START_HOUR, $this->random->getInt(0, 30))
            : $this->now->subMinutes($this->random->getInt(90, 240));

        $endDate = $isFinished
            ? $startDate->addMinutes((int) round($hours * $this->random->getFloat(0.95, 1.2) * 60))
            : $this->now;

        $progress = $isFinished
            ? $this->random->getFloat(0.88, 1.04)
            : min(0.9, $startDate->diffInMinutes($endDate) / max(1, $hours * 60));

        $targetBoxes = max(1, (int) round($boxes * $progress));
        $assignedKeys = $line->lineFields->map(fn ($lineField) => $lineField->captureField?->key)->filter()->values()->all();

        $totals = match ($line->capture_type) {
            CaptureType::Pallet => $this->seedPalletRecords($taskId, $sku, $targetBoxes, $assignedKeys, $startDate, $endDate),
            CaptureType::Lot => $this->seedLotRecords($taskId, $sku, $targetBoxes, $assignedKeys, $operationDate, $startDate, $endDate),
            CaptureType::Product => $this->seedProductRecords($taskId, $sku, $targetBoxes, $assignedKeys, $startDate, $endDate),
        };

        $this->seedTimeouts($taskId, $startDate, $endDate, $isFinished);

        DB::table('weekly_plan_tasks')->where('id', $taskId)->update([
            'start_date' => $startDate,
            'end_date' => $isFinished ? $endDate : null,
            ...($isFinished ? $totals : []),
            'updated_at' => $isFinished ? $endDate : $startDate,
        ]);

        if ($isFinished && $this->random->getInt(1, 3) === 1) {
            $this->insertRow('weekly_plan_task_observations', [
                'weekly_plan_task_id' => $taskId,
                'user_id' => $this->userId,
                'observation' => self::OBSERVATIONS[$this->random->getInt(0, count(self::OBSERVATIONS) - 1)],
            ], $endDate->subMinutes($this->random->getInt(5, 60)));
        }
    }

    /**
     * One record per pallet. Totals as endWeeklyPlanPalletTask: scale weight, boxes and pallets, plus 0.5–2 % waste.
     *
     * @param  list<string>  $assignedKeys
     * @return array<string, float|int>
     */
    private function seedPalletRecords(int $taskId, Sku $sku, int $targetBoxes, array $assignedKeys, CarbonImmutable $startDate, CarbonImmutable $endDate): array
    {
        $boxesPerPallet = (int) $sku->boxes_per_pallet;
        $presentation = (float) $sku->presentation;
        $palletCount = (int) ceil($targetBoxes / $boxesPerPallet);
        $minutesPerPallet = $startDate->diffInMinutes($endDate) / $palletCount;
        $lot = 'L'.$startDate->format('ymd');
        $remainingBoxes = $targetBoxes;
        $totals = ['boxes' => 0, 'scale_weight' => 0.0];

        for ($palletNumber = 1; $palletNumber <= $palletCount; $palletNumber++) {
            $palletBoxes = min($boxesPerPallet, $remainingBoxes);
            $remainingBoxes -= $palletBoxes;
            $recordedAt = $startDate->addMinutes((int) round($minutesPerPallet * $palletNumber));
            $tare = round($this->random->getFloat(45, 65), 2);

            $values = $this->onlyAssigned([
                'pallet_number' => $palletNumber,
                'lot' => $lot,
                'boxes' => $palletBoxes,
                'status' => $this->random->getInt(1, 20) === 1 ? 'RECHAZADO' : 'APROBADO',
                'scale_weight' => round($palletBoxes * $presentation * $this->random->getFloat(0.995, 1.03) + $tare, 2),
                'tare' => $tare,
            ], $assignedKeys);

            $this->insertRow('weekly_plan_task_performance_records', [
                ...$values,
                ...$this->palletCalculator->calculate($values, $presentation, $assignedKeys),
                'weekly_plan_task_id' => $taskId,
                'user_id' => $this->userId,
            ], $recordedAt);

            $totals['boxes'] += $values['boxes'] ?? 0;
            $totals['scale_weight'] += $values['scale_weight'] ?? 0;
        }

        $producedLbs = $totals['boxes'] * $presentation;

        return [
            'weighed_pounds' => $totals['scale_weight'],
            'produced_boxes' => $totals['boxes'],
            'produced_pallets' => $totals['boxes'] / $boxesPerPallet,
            'waste_pounds' => round($producedLbs * $this->random->getFloat(0.005, 0.02), 2),
        ];
    }

    /**
     * Two to four lots whose trimmed pounds add up to the target. Totals as endWeeklyPlanLotTask.
     *
     * @param  list<string>  $assignedKeys
     * @return array<string, float|int>
     */
    private function seedLotRecords(int $taskId, Sku $sku, int $targetBoxes, array $assignedKeys, CarbonImmutable $operationDate, CarbonImmutable $startDate, CarbonImmutable $endDate): array
    {
        $presentation = (float) $sku->presentation;
        $shares = $this->shares($this->random->getInt(2, 4));
        $minutesPerLot = $startDate->diffInMinutes($endDate) / count($shares);
        $totals = ['intake_lbs' => 0.0, 'trimmed_lbs' => 0.0];

        foreach ($shares as $index => $share) {
            $trimmedLbs = $targetBoxes * $presentation * $share;
            $appliedRawLbs = $trimmedLbs / $this->random->getFloat(0.78, 0.9);
            $recordedAt = $startDate->addMinutes((int) round($minutesPerLot * ($index + 1)));

            $values = $this->onlyAssigned([
                'entry_date' => $operationDate->subDays($this->random->getInt(0, 1))->toDateString(),
                'lot' => sprintf('EJ%s-%02d', $operationDate->format('ymd'), $index + 1),
                'intake_lbs' => round($appliedRawLbs * $this->random->getFloat(1, 1.08), 2),
                'applied_raw_lbs' => round($appliedRawLbs, 2),
                'trimmed_lbs' => round($trimmedLbs, 2),
                'overripe_lbs' => round($appliedRawLbs * $this->random->getFloat(0.02, 0.06), 2),
            ], $assignedKeys);

            $this->insertRow('weekly_plan_task_lot_records', [
                ...$values,
                ...$this->lotCalculator->calculate($values, $assignedKeys),
                'weekly_plan_task_id' => $taskId,
                'user_id' => $this->userId,
            ], $recordedAt);

            $totals['intake_lbs'] += $values['intake_lbs'] ?? 0;
            $totals['trimmed_lbs'] += $values['trimmed_lbs'] ?? 0;
        }

        $producedBoxes = (int) round($totals['trimmed_lbs'] / $presentation);

        return [
            'weighed_pounds' => $totals['intake_lbs'],
            'produced_boxes' => $producedBoxes,
            'produced_pallets' => $sku->boxes_per_pallet ? $producedBoxes / $sku->boxes_per_pallet : 0,
        ];
    }

    /**
     * One or two GRNs; each one has a product (weighing in baskets) per raw material of the SKU recipe, split by its percentage. Totals as
     * endWeeklyPlanProductTask, which does not compute production for this family.
     *
     * @param  list<string>  $assignedKeys
     * @return array<string, float|int>
     */
    private function seedProductRecords(int $taskId, Sku $sku, int $targetBoxes, array $assignedKeys, CarbonImmutable $startDate, CarbonImmutable $endDate): array
    {
        $targetLbs = $targetBoxes * (float) $sku->presentation;
        $recipeItems = $sku->rawMaterialItems()->get();
        $shares = $this->shares($this->random->getInt(1, 2));
        $minutesPerGrn = $startDate->diffInMinutes($endDate) / count($shares);

        foreach ($shares as $index => $share) {
            $grnTrimmedLbs = $targetLbs * $share;
            $appliedRawLbs = $grnTrimmedLbs / $this->random->getFloat(0.8, 0.92);
            $createdAt = $startDate->addMinutes((int) round($minutesPerGrn * $index));

            $grnValues = [
                'entry_date' => $startDate->subDays($this->random->getInt(0, 1))->toDateString(),
                'grn' => (string) $this->random->getInt(80000, 89999),
                'intake_lbs' => round($appliedRawLbs * $this->random->getFloat(1, 1.08), 2),
                'applied_raw_lbs' => round($appliedRawLbs, 2),
            ];

            $grnId = DB::table('weekly_plan_task_grn_records')->insertGetId([
                ...$grnValues,
                ...$this->productCalculator->calculateGrn($grnValues),
                'weekly_plan_task_id' => $taskId,
                'user_id' => $this->userId,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);

            $products = [];

            foreach ($recipeItems->unique('raw_material_id') as $recipeItem) {
                $netWeight = $grnTrimmedLbs * $recipeItem->percentage / 100;
                $recipientWeight = (float) $this->recipient->weight;
                $recipientQty = max(1, (int) round($netWeight / 40));

                $values = $this->onlyAssigned([
                    'gross_weight' => round($netWeight + $recipientQty * $recipientWeight, 2),
                    'recipient_id' => $this->recipient->id,
                    'recipient_qty' => $recipientQty,
                ], $assignedKeys);

                $product = [
                    ...$values,
                    ...$this->productCalculator->calculateProduct($values, $recipientWeight, $assignedKeys),
                    'weekly_plan_task_grn_record_id' => $grnId,
                    'weekly_plan_task_id' => $taskId,
                    'raw_material_id' => $recipeItem->raw_material_id,
                    'user_id' => $this->userId,
                ];

                $this->insertRow('weekly_plan_task_product_records', $product, $createdAt->addMinutes(5));
                $products[] = $product;
            }

            DB::table('weekly_plan_task_grn_records')->where('id', $grnId)->update(
                $this->productCalculator->aggregateGrn($products, $grnValues['applied_raw_lbs'])
            );
        }

        return ['weighed_pounds' => 0, 'produced_boxes' => 0, 'produced_pallets' => 0];
    }

    /**
     * Routine timeouts plus, now and then, an occasional one, all closed and spread over the task run.
     */
    private function seedTimeouts(int $taskId, CarbonImmutable $startDate, CarbonImmutable $endDate, bool $isFinished): void
    {
        $names = [self::ROUTINE_TIMEOUTS[0], self::ROUTINE_TIMEOUTS[1]];

        if ($this->random->getInt(1, 2) === 1) {
            $names[] = self::OCCASIONAL_TIMEOUTS[$this->random->getInt(0, count(self::OCCASIONAL_TIMEOUTS) - 1)];
        }

        if ($isFinished) {
            $names[] = self::ROUTINE_TIMEOUTS[2];
        }

        $runMinutes = $startDate->diffInMinutes($endDate);
        $slotMinutes = $runMinutes / count($names);

        foreach ($names as $index => $name) {
            $timeoutId = $this->timeoutIds[$name] ?? null;

            if (! $timeoutId) {
                continue;
            }

            $durationMinutes = min((int) ($slotMinutes * 0.8), $this->random->getInt(8, 45));
            $offsetMinutes = (int) ($slotMinutes * $index + $this->random->getFloat(0, max(0, $slotMinutes - $durationMinutes)));
            $timeoutStart = $startDate->addMinutes($offsetMinutes);
            $timeoutEnd = $timeoutStart->addMinutes($durationMinutes);

            $this->insertRow('weekly_plan_task_timeouts', [
                'weekly_plan_task_id' => $taskId,
                'timeout_id' => $timeoutId,
                'user_id' => $this->userId,
                'start_date' => $timeoutStart,
                'end_date' => $timeoutEnd,
                'duration_hours' => round($durationMinutes / 60, 4),
            ], $timeoutEnd);
        }
    }

    /**
     * Packing material delivered for the task following the SKU recipe, as PackingMaterialTransactionsService does.
     */
    private function deliverPackingMaterial(int $taskId, Sku $sku, int $boxes, string $destination, CarbonImmutable $deliveredAt): void
    {
        $transactionId = DB::table('packing_material_transactions')->insertGetId([
            'reference' => sprintf('ME-%06d', $taskId),
            'responsable' => self::RESPONSABLES[$taskId % count(self::RESPONSABLES)],
            'observations' => null,
            'responsable_signature' => 'packing-material-transactions/signatures/seed-responsable.png',
            'user_signature' => 'packing-material-transactions/signatures/seed-user.png',
            'type' => 1,
            'user_id' => $this->userId,
            'weekly_plan_task_id' => $taskId,
            'created_at' => $deliveredAt,
            'updated_at' => $deliveredAt,
        ]);

        foreach ($sku->packingMaterialItems as $recipeItem) {
            $this->insertRow('packing_material_transaction_items', [
                'quantity' => $boxes * $recipeItem->items_per_box,
                'lote' => sprintf('LME%s%03d', $deliveredAt->format('ymd'), $recipeItem->packing_material_id % 1000),
                'destination' => $destination,
                'packing_material_id' => $recipeItem->packing_material_id,
                'pm_transaction_id' => $transactionId,
            ], $deliveredAt);
        }
    }

    /**
     * Crew filling every activity quota of the line SKU with its positions, as WeeklyPlanTaskEmployeesService does.
     * Line SKUs without quotas get an unassigned crew of 6–10 people.
     */
    private function assignCrew(int $taskId, Line $line, LineSku $lineSku, CarbonImmutable $assignedAt): void
    {
        $positionsByActivity = $lineSku->positions->groupBy('activity_id');
        $firstPosition = $lineSku->positions->first();
        $slots = [];

        foreach ($lineSku->lineSkuActivities as $lineSkuActivity) {
            for ($seat = 0; $seat < $lineSkuActivity->quantity; $seat++) {
                $slots[] = [$lineSkuActivity->id, $positionsByActivity->get($lineSkuActivity->activity_id)?->get($seat)];
            }
        }

        if ($slots === []) {
            $slots = array_fill(0, $this->random->getInt(6, 10), [null, null]);
        }

        $crew = $this->random->shuffleArray($this->crewPool($line));

        foreach ($slots as $index => [$lineSkuActivityId, $position]) {
            /** @var Position|null $position */
            $employee = $crew[$index % count($crew)];

            $this->insertRow('weekly_plan_task_employees', [
                'weekly_plan_task_id' => $taskId,
                'code' => $employee['code'],
                'name' => $employee['name'],
                'position' => $position?->code ?? sprintf('%s%03d', $line->code, $index + 1),
                'position_id' => $position?->id ?? ($line->is_wildcard ? $firstPosition?->id : null),
                'line_sku_activity_id' => $lineSkuActivityId,
            ], $assignedAt);
        }
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    private function crewPool(Line $line): array
    {
        return $this->crewPools[$line->code] ??= array_map(fn (int $index): array => [
            'code' => sprintf('%d%04d', $line->id, $index + 1),
            'name' => implode(' ', [
                self::FIRST_NAMES[$this->random->getInt(0, count(self::FIRST_NAMES) - 1)],
                self::LAST_NAMES[$this->random->getInt(0, count(self::LAST_NAMES) - 1)],
                self::LAST_NAMES[$this->random->getInt(0, count(self::LAST_NAMES) - 1)],
            ]),
        ], range(0, self::CREW_POOL_SIZE - 1));
    }

    /**
     * Give the SKU a packing recipe (box, bag and label) and a raw material recipe when it has none.
     */
    private function ensureRecipes(Sku $sku): void
    {
        $now = $this->now;

        if (! $sku->packingMaterialItems()->exists()) {
            $components = ['CAJA' => 1, 'BOLSA' => $this->random->getInt(1, 4), 'ETIQUETA' => $this->random->getInt(1, 5)];

            foreach ($components as $prefix => $itemsPerBox) {
                $materialIds = PackingMaterial::where('blocked', false)->where('name', 'like', "{$prefix}%")->orderBy('id')->pluck('id')->all();

                if ($materialIds === []) {
                    continue;
                }

                $this->insertRow('sku_packing_materials', [
                    'items_per_box' => $itemsPerBox,
                    'sku_id' => $sku->id,
                    'packing_material_id' => $materialIds[$this->random->getInt(0, count($materialIds) - 1)],
                ], $now);
            }
        }

        if (! $sku->rawMaterialItems()->exists()) {
            $firstWord = strtok($sku->product_name, ' ');
            $rawMaterialIds = RawMaterial::where('product_name', 'like', "{$firstWord}%")->orderBy('id')->pluck('id')->all()
                ?: RawMaterial::orderBy('id')->pluck('id')->all();

            if ($rawMaterialIds === []) {
                return;
            }

            $pickedKeys = (array) $this->random->pickArrayKeys($rawMaterialIds, min(count($rawMaterialIds), $this->random->getInt(1, 2)));
            $percentages = count($pickedKeys) === 1 ? [100] : [70, 30];

            foreach ($pickedKeys as $index => $key) {
                $this->insertRow('sku_raw_materials', [
                    'percentage' => $percentages[$index],
                    'stock_keeping_unit_id' => $sku->id,
                    'raw_material_id' => $rawMaterialIds[$key],
                ], $now);
            }
        }

        $sku->load(['packingMaterialItems', 'rawMaterialItems']);
    }

    /**
     * Random proportions adding up to 1.
     *
     * @return list<float>
     */
    private function shares(int $count): array
    {
        $weights = array_map(fn () => $this->random->getFloat(0.7, 1.3), range(1, $count));
        $total = array_sum($weights);

        return array_map(fn (float $weight): float => $weight / $total, $weights);
    }

    /**
     * Null out the values whose capture field is not assigned to the line, as the line would not capture them.
     *
     * @param  array<string, mixed>  $values
     * @param  list<string>  $assignedKeys
     * @return array<string, mixed>
     */
    private function onlyAssigned(array $values, array $assignedKeys): array
    {
        foreach ($values as $key => $value) {
            if (! in_array($key, $assignedKeys, true)) {
                $values[$key] = null;
            }
        }

        return $values;
    }

    private function notAfterNow(CarbonImmutable $date): CarbonImmutable
    {
        return $date->min($this->now);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function insertRow(string $table, array $row, CarbonImmutable $timestamp): void
    {
        DB::table($table)->insert([...$row, 'created_at' => $timestamp, 'updated_at' => $timestamp]);
    }
}
