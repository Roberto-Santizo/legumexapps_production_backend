<?php

namespace App\Services\WeeklyPlans;

use App\Errors\NotFoundError;
use App\Interfaces\WeeklyPlans\WeeklyPlansServiceInterface;
use App\Models\WeeklyPlan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Override;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;

class WeeklyPlansService implements WeeklyPlansServiceInterface
{
    #[Override]
    public function getWeeklyPlans(?string $limit, Request $request)
    {
        $query = WeeklyPlan::query();

        if ($request->query('week')) {
            $query->where('week', $request->query('week'));
        }

        if ($request->query('year')) {
            $query->where('year', $request->query('year'));
        }

        $query->orderBy('year', 'DESC')->orderBy('week', 'DESC');

        if ($limit) {
            return $query->paginate($limit);
        }

        return $query->get();
    }

    #[Override]
    public function getWeeklyPlanById(string $id)
    {
        $weeklyPlan = WeeklyPlan::find($id, ['*']);
        if (! $weeklyPlan) {
            throw new NotFoundError('El plan no existe');
        }

        return $weeklyPlan;
    }

    #[Override]
    public function updateWeeklyPlanById(string $id, array $data)
    {
        $this->validateWeeklyPlanData($data['week'], $data['year'], $id);
        $weeklyPlan = $this->getWeeklyPlanById($id);
        $weeklyPlan->week = $data['week'];
        $weeklyPlan->year = $data['year'];

        $weeklyPlan->save();

        return $weeklyPlan;
    }

    #[Override]
    public function getWeeklyPlanSummaryToday(string $id, ?string $date = null)
    {
        $plan = $this->getWeeklyPlanById($id);
        $operationDate = $date ? Carbon::parse($date) : Carbon::now();

        return $plan->tasks()
            ->with('performance.line')
            ->whereDate('operation_date', $operationDate->toDateString())
            ->get();
    }

    #[Override]
    public function getWeeklyPlanTasksByPlanId(string $id)
    {
        $plan = $this->getWeeklyPlanById($id);

        return $plan->tasks()->whereNotNull('operation_date')->get();
    }

    #[Override]
    public function getWeeklyPlanTasksForExport(string $id): array
    {
        $plan = $this->getWeeklyPlanById($id);

        $tasks = $plan->tasks()
            ->with(['performance.sku.client', 'performance.line', 'createdBy'])
            ->withSum('performanceRecords as performance_records_sum_net_weight', 'net_weight')
            ->withSum('lotRecords', 'trimmed_lbs')
            ->withSum('productRecords', 'trimmed_lbs')
            ->get()
            ->sortBy([
                fn ($a, $b) => ($a->operation_date === null) <=> ($b->operation_date === null),
                fn ($a, $b) => $a->operation_date?->getTimestamp() <=> $b->operation_date?->getTimestamp(),
                fn ($a, $b) => strcmp((string) $a->performance?->line?->name, (string) $b->performance?->line?->name),
                fn ($a, $b) => $a->id <=> $b->id,
            ])
            ->values();

        return [
            'plan' => $plan,
            'tasks' => $tasks,
        ];
    }

    #[Override]
    public function getWeeklyPlanPackingMaterialItemsForExport(string $id): array
    {
        $plan = $this->getWeeklyPlanById($id);

        $tasks = $plan->tasks()
            ->with(['performance.sku.packingMaterialItems.item', 'performance.line'])
            ->get();

        return [
            'plan' => $plan,
            'tasks' => $tasks,
        ];
    }

    public function validateWeeklyPlanData(int $week, int $year, string $id)
    {
        $weeklyPlan = WeeklyPlan::where('week', $week)->where('year', $year)->first();
        if ($weeklyPlan && $id != $weeklyPlan->id) {
            throw new BadRequestException("El plan {$week} - {$year} ya cuenta con un plan confirmado");
        }
    }
}
