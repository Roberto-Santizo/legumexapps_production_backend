<?php

namespace App\Services\DraftWeeklyPlans;

use App\Errors\BadRequestError;
use App\Errors\NotFoundError;
use App\Interfaces\DraftWeeklyPlans\DraftWeeklyPlansServiceInterface;
use App\Models\DraftWeeklyPlan;
use Illuminate\Http\Request;
use Override;

class DraftWeeklyPlansService implements DraftWeeklyPlansServiceInterface
{
    #[Override]
    public function createDraftWeeklyPlan(array $data)
    {
        $plan = DraftWeeklyPlan::where('week', '=', $data['week'])->where('year', '=', $data['year'])->first();
        if ($plan) {
            throw new BadRequestError('El plan semanal especificado ya existe');
        }

        return DraftWeeklyPlan::create($data);
    }

    #[Override]
    public function getDraftWeeklyPlans(?string $limit, Request $request)
    {
        $query = DraftWeeklyPlan::query();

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
    public function getDraftWeeklyPlanById(string $id)
    {
        $draftWeeklyPlan = DraftWeeklyPlan::find($id);
        if (! $draftWeeklyPlan) {
            throw new NotFoundError('El plan borrador no existe');
        }

        return $draftWeeklyPlan;
    }

    #[Override]
    public function updateDraftWeeklyPlanById(string $id, array $data)
    {
        $draftWeeklyPlan = $this->getDraftWeeklyPlanById($id);
        $draftWeeklyPlan->update($data);

        return true;
    }

    #[Override]
    public function deleteDraftWeeklyPlanById(string $id)
    {
        $draftWeeklyPlan = $this->getDraftWeeklyPlanById($id);
        if ($draftWeeklyPlan->confirmation_date != null) {
            throw new BadRequestError('El plan esta confirmado, no se puede eliminar');
        }
        if ($draftWeeklyPlan->tasks->count() > 0) {
            throw new BadRequestError('El plan semanal no se puede eliminar ya que cuenta con tareas creadas');
        }

        $draftWeeklyPlan->delete();

        return true;
    }

    #[Override]
    public function confirmDraftWeeklyPlanById(string $id)
    {
        $this->getDraftWeeklyPlanById($id);

        return true;
    }

    #[Override]
    public function getHoursPerLine(string $id)
    {
        $plan = $this->getDraftWeeklyPlanById($id);

        return $plan->tasks()
            ->with('line')
            ->get()
            ->filter(fn ($task) => $task->line_id !== null)
            ->groupBy('line_id')
            ->map(fn ($tasks) => [
                'label' => $tasks->first()->line->name,
                'value' => $tasks->sum('hours'),
            ])
            ->values();
    }

    #[Override]
    public function getDraftWeeklyPlanTasksForExport(string $id): array
    {
        $plan = $this->getDraftWeeklyPlanById($id);

        $tasks = $plan->tasks()
            ->with(['sku.client', 'line'])
            ->get()
            ->sortBy([
                fn ($a, $b) => ($a->line_id === null) <=> ($b->line_id === null),
                fn ($a, $b) => strcmp((string) $a->line?->name, (string) $b->line?->name),
                fn ($a, $b) => $a->id <=> $b->id,
            ])
            ->values();

        return [
            'plan' => $plan,
            'tasks' => $tasks,
        ];
    }
}
