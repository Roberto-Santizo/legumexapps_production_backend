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

    public function validateWeeklyPlanData(int $week, int $year, string $id)
    {
        $weeklyPlan = WeeklyPlan::where('week', $week)->where('year', $year)->first();
        if ($weeklyPlan && $id != $weeklyPlan->id) throw new BadRequestException("El plan {$week} - {$year} ya cuenta con un plan confirmado");
    }
}
