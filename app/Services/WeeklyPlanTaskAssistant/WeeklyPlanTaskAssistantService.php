<?php

namespace App\Services\WeeklyPlanTaskAssistant;

use App\Calculators\CaptureSummaryCalculator;
use App\Calculators\PalletKpiCalculator;
use App\Enums\CaptureType;
use App\Errors\BadRequestError;
use App\Errors\NotFoundError;
use App\Interfaces\WeeklyPlanTaskAssistant\WeeklyPlanTaskAssistantServiceInterface;
use App\Interfaces\WeeklyPlanTasks\WeeklyPlanTasksServiceInterface;
use App\Models\AssistantAudioSummary;
use App\Models\LineField;
use App\Models\User;
use App\Models\WeeklyPlanTask;
use App\Models\WeeklyPlanTaskGrnRecord;
use App\Models\WeeklyPlanTaskLotRecord;
use App\Models\WeeklyPlanTaskPerformanceRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Audio;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Contracts\VerifiesConversationOwnership;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use LogicException;
use Override;
use Throwable;

class WeeklyPlanTaskAssistantService implements WeeklyPlanTaskAssistantServiceInterface
{
    /**
     * Relations needed to resolve WeeklyPlanTaskAssistantTaskResource without N+1.
     */
    private const TASK_RELATIONS = ['performance.sku.client', 'performance.line', 'performance.line.positions', 'openTimeout', 'weeklyPlan'];

    /**
     * Keys accepted as task filters by the search, the filtered summaries and the pallet KPI report.
     */
    private const TASK_FILTER_KEYS = ['weekly_plan_id', 'week', 'year', 'operation_date_from', 'operation_date_to', 'line_code', 'line_name', 'sku_code'];

    public function __construct(
        private WeeklyPlanTasksServiceInterface $weeklyPlanTasksService,
        private CaptureSummaryCalculator $captureSummaryCalculator,
        private PalletKpiCalculator $palletKpiCalculator,
        private ConversationStore $conversationStore,
    ) {}

    #[Override]
    public function searchTasks(array $filters): Collection
    {
        return $this->filteredTasksQuery($filters)->get();
    }

    #[Override]
    public function getTaskDetail(string $taskId): WeeklyPlanTask
    {
        $task = $this->getTask($taskId);
        $task->loadCount(['employees', 'timeouts', 'observations', 'logs', 'performanceRecords', 'lotRecords', 'grnRecords', 'productRecords']);

        return $task;
    }

    #[Override]
    public function getTaskCaptureFields(string $taskId): Collection
    {
        $task = $this->weeklyPlanTasksService->getWeeklyPlanTaskById($taskId);
        $task->loadMissing('performance.line');
        $line = $task->performance?->line;

        if (! $line) {
            return collect();
        }

        return $line->lineFields()
            ->with('captureField')
            ->orderBy('order')
            ->get()
            ->each(fn (LineField $lineField) => $lineField->setRelation('line', $line));
    }

    #[Override]
    public function getTaskEmployees(string $taskId): Collection
    {
        $task = $this->weeklyPlanTasksService->getWeeklyPlanTaskById($taskId);

        return $task->employees()->with(['catalogPosition.activity', 'lineActivity.activity'])->orderBy('name')->get();
    }

    #[Override]
    public function getTaskTimeouts(string $taskId): Collection
    {
        $task = $this->weeklyPlanTasksService->getWeeklyPlanTaskById($taskId);

        return $task->timeouts()->with(['timeout', 'user'])->orderBy('start_date')->get();
    }

    #[Override]
    public function getTaskLogs(string $taskId): Collection
    {
        $task = $this->weeklyPlanTasksService->getWeeklyPlanTaskById($taskId);

        return $task->logs()->with('user')->orderBy('created_at')->get();
    }

    #[Override]
    public function getTaskObservations(string $taskId): Collection
    {
        $task = $this->weeklyPlanTasksService->getWeeklyPlanTaskById($taskId);

        return $task->observations()->with('user')->orderBy('created_at')->get();
    }

    #[Override]
    public function getCaptureRecords(string $taskId, CaptureType $captureType): Collection
    {
        $task = $this->getTask($taskId);
        $this->ensureTaskCapturesBy($task, $captureType);

        if ($captureType === CaptureType::Product) {
            return $this->grnRecordsQuery([$task->id])
                ->with(['user', 'closedBy', 'products' => fn ($query) => $query->orderBy('created_at')->orderBy('id'), 'products.user'])
                ->get();
        }

        return $this->captureRecordsQuery($captureType, [$task->id])->get();
    }

    #[Override]
    public function summarizeCaptureRecords(CaptureType $captureType, array $scope): array
    {
        $tasks = $this->resolveScopeTasks($captureType, $scope);
        $records = $this->getTasksCaptureRecords($captureType, $tasks);

        $summary = match ($captureType) {
            CaptureType::Pallet => $this->captureSummaryCalculator->pallet($records, $tasks),
            CaptureType::Lot => $this->captureSummaryCalculator->lot($records, $tasks),
            CaptureType::Product => $this->captureSummaryCalculator->product($records, $tasks),
        };

        if (filled($scope['task_id'] ?? null)) {
            unset($summary['by_task']);
        }

        return $summary;
    }

    #[Override]
    public function getPalletKpiReport(array $scope): array
    {
        $tasks = $this->resolveScopeTasks(CaptureType::Pallet, $scope);

        return $this->palletKpiCalculator->report($this->getTasksCaptureRecords(CaptureType::Pallet, $tasks), $tasks);
    }

    #[Override]
    public function assertConversationBelongsTo(User $user, string $conversationId): void
    {
        $belongsToUser = $this->conversationStore instanceof VerifiesConversationOwnership
            && $this->conversationStore->conversationBelongsTo($conversationId, $user->getMorphClass(), $user->id);

        if (! $belongsToUser) {
            throw new NotFoundError('La conversación no existe');
        }
    }

    #[Override]
    public function getConversations(User $user, ?string $limit)
    {
        $query = $user->conversations()->orderByDesc('updated_at');

        if ($limit) {
            return $query->paginate($limit);
        }

        return $query->get();
    }

    #[Override]
    public function getConversationMessages(User $user, string $conversationId)
    {
        $this->assertConversationBelongsTo($user, $conversationId);

        return ConversationMessage::query()
            ->where('conversation_id', $conversationId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    #[Override]
    public function deleteConversation(User $user, string $conversationId): bool
    {
        $this->assertConversationBelongsTo($user, $conversationId);

        $audioPaths = AssistantAudioSummary::query()
            ->where('conversation_id', $conversationId)
            ->pluck('path')
            ->all();

        DB::transaction(function () use ($conversationId) {
            AssistantAudioSummary::query()->where('conversation_id', $conversationId)->delete();
            ConversationMessage::query()->where('conversation_id', $conversationId)->delete();
            Conversation::query()->whereKey($conversationId)->delete();
        });

        if ($audioPaths !== []) {
            try {
                Storage::disk('s3')->delete($audioPaths);
            } catch (Throwable $th) {
                report($th);
            }
        }

        return true;
    }

    #[Override]
    public function generateAudioSummary(User $user, string $conversationId, string $script): AssistantAudioSummary
    {
        $config = config('services.weekly_plan_task_assistant.audio');

        set_time_limit($config['timeout'] + 60);

        try {
            $audio = Audio::of($script)
                ->voice($config['voice'])
                ->timeout($config['timeout'])
                ->generate($config['provider'], $config['model'] ?: null);
        } catch (Throwable $th) {
            report($th);

            throw new BadRequestError('No se pudo generar el audio, intenta de nuevo');
        }

        $path = $audio->storePublicly("weekly-plan-task-assistant/audios/{$conversationId}", 's3');

        if ($path === false) {
            throw new BadRequestError('No se pudo guardar el audio, intenta de nuevo');
        }

        try {
            return AssistantAudioSummary::create([
                'user_id' => $user->id,
                'conversation_id' => $conversationId,
                'path' => $path,
                'mime_type' => $audio->mimeType() ?? 'audio/mpeg',
                'characters' => mb_strlen($script),
                'provider' => $config['provider'],
                'model' => $config['model'] ?: null,
                'voice' => $config['voice'],
            ]);
        } catch (Throwable $th) {
            Storage::disk('s3')->delete($path);

            throw $th;
        }
    }

    /**
     * Tasks of the given family in scope: a single task or the ones matching the filters, never both.
     *
     * @param  array<string, mixed>  $scope  task_id or task filters
     * @return Collection<int, WeeklyPlanTask>
     */
    private function resolveScopeTasks(CaptureType $captureType, array $scope): Collection
    {
        $hasTask = filled($scope['task_id'] ?? null);
        $hasFilters = collect(self::TASK_FILTER_KEYS)->contains(fn (string $key) => filled($scope[$key] ?? null));

        if ($hasTask === $hasFilters) {
            throw new BadRequestError('Indica una tarea o filtros, no ambos');
        }

        if ($hasTask) {
            $task = $this->getTask((string) $scope['task_id']);
            $this->ensureTaskCapturesBy($task, $captureType);

            return collect([$task]);
        }

        return $this->filteredTasksQuery($scope)
            ->whereHas('performance.line', function (Builder $line) use ($captureType) {
                $line->where('capture_type', $captureType->value);
            })
            ->get();
    }

    /**
     * Capture records of the given family for the given tasks; GRN records with their products for the product family.
     *
     * @param  Collection<int, WeeklyPlanTask>  $tasks
     * @return Collection<int, Model>
     */
    private function getTasksCaptureRecords(CaptureType $captureType, Collection $tasks): Collection
    {
        if ($tasks->isEmpty()) {
            return collect();
        }

        if ($captureType === CaptureType::Product) {
            return $this->grnRecordsQuery($tasks->pluck('id')->all())->get();
        }

        return $this->captureRecordsQuery($captureType, $tasks->pluck('id')->all())->get();
    }

    /**
     * Read-only query of the GRN records of the given tasks with their products, raw materials and recipients, oldest first.
     *
     * @param  array<int, int>  $taskIds
     * @return Builder<WeeklyPlanTaskGrnRecord>
     */
    private function grnRecordsQuery(array $taskIds): Builder
    {
        return WeeklyPlanTaskGrnRecord::query()
            ->with(['products.rawMaterial', 'products.recipient'])
            ->whereIn('weekly_plan_task_id', $taskIds)
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /**
     * Read-only query of the pallet or lot records of the given tasks, oldest first; product records are read
     * through their GRN records, see grnRecordsQuery.
     *
     * @param  array<int, int>  $taskIds
     * @return Builder<WeeklyPlanTaskPerformanceRecord|WeeklyPlanTaskLotRecord>
     */
    private function captureRecordsQuery(CaptureType $captureType, array $taskIds): Builder
    {
        $model = match ($captureType) {
            CaptureType::Pallet => WeeklyPlanTaskPerformanceRecord::class,
            CaptureType::Lot => WeeklyPlanTaskLotRecord::class,
            CaptureType::Product => throw new LogicException('Product records are read through grnRecordsQuery'),
        };

        return $model::query()
            ->with('user')
            ->whereIn('weekly_plan_task_id', $taskIds)
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /**
     * The line of the task must capture by the given family.
     */
    private function ensureTaskCapturesBy(WeeklyPlanTask $task, CaptureType $captureType): void
    {
        $taskCaptureType = $task->performance?->line?->capture_type;

        if ($taskCaptureType !== $captureType) {
            $taskUnitLabel = $taskCaptureType?->unitLabel() ?? 'ninguna familia';

            throw new BadRequestError("La tarea {$task->id} captura por {$taskUnitLabel}, no por {$captureType->unitLabel()}");
        }
    }

    /**
     * Task by id with the relations and sums needed by WeeklyPlanTaskAssistantTaskResource.
     */
    private function getTask(string $taskId): WeeklyPlanTask
    {
        $task = $this->weeklyPlanTasksService->getWeeklyPlanTaskById($taskId);
        $task->load(self::TASK_RELATIONS);

        return $task;
    }

    /**
     * Read-only query of the tasks matching the assistant filters, with the same relations and sums as getWeeklyPlanTasks.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<WeeklyPlanTask>
     */
    private function filteredTasksQuery(array $filters): Builder
    {
        $this->ensureTaskFiltersAreScoped($filters);

        $query = WeeklyPlanTask::query()
            ->with(self::TASK_RELATIONS)
            ->withSum('performanceRecords', 'net_weight')
            ->withSum('lotRecords', 'trimmed_lbs')
            ->withSum('productRecords', 'net_weight')
            ->withSum('timeouts', 'duration_hours');

        if (filled($filters['weekly_plan_id'] ?? null)) {
            $query->where('weekly_plan_id', $filters['weekly_plan_id']);
        }

        if (filled($filters['week'] ?? null) && filled($filters['year'] ?? null)) {
            $query->whereHas('weeklyPlan', function (Builder $weeklyPlan) use ($filters) {
                $weeklyPlan->where('week', $filters['week'])->where('year', $filters['year']);
            });
        }

        if (filled($filters['operation_date_from'] ?? null) && filled($filters['operation_date_to'] ?? null)) {
            $query->whereDate('operation_date', '>=', $filters['operation_date_from'])
                ->whereDate('operation_date', '<=', $filters['operation_date_to']);
        }

        if (filled($filters['line_code'] ?? null)) {
            $query->whereHas('performance.line', function (Builder $line) use ($filters) {
                $line->where('code', $filters['line_code']);
            });
        }

        if (filled($filters['line_name'] ?? null)) {
            $query->whereHas('performance.line', function (Builder $line) use ($filters) {
                $line->whereLike('name', '%'.$filters['line_name'].'%');
            });
        }

        if (filled($filters['sku_code'] ?? null)) {
            $query->whereHas('performance.sku', function (Builder $sku) use ($filters) {
                $sku->where('code', 'LIKE', '%'.$filters['sku_code'].'%');
            });
        }

        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }

        return $query->orderBy('operation_date')->orderBy('id');
    }

    /**
     * Filters must narrow the tasks with a weekly plan, a week or a date range no longer than the configured maximum.
     *
     * @param  array<string, mixed>  $filters
     */
    private function ensureTaskFiltersAreScoped(array $filters): void
    {
        $hasWeeklyPlan = filled($filters['weekly_plan_id'] ?? null);
        $hasWeek = filled($filters['week'] ?? null) && filled($filters['year'] ?? null);
        $hasDateRange = filled($filters['operation_date_from'] ?? null) && filled($filters['operation_date_to'] ?? null);

        if (! $hasWeeklyPlan && ! $hasWeek && ! $hasDateRange) {
            throw new BadRequestError('Acota la búsqueda con un plan semanal, una semana o un rango de fechas');
        }

        if ($hasDateRange) {
            $maxRangeDays = (int) config('services.weekly_plan_task_assistant.max_range_days');
            $from = Carbon::parse($filters['operation_date_from'])->startOfDay();
            $to = Carbon::parse($filters['operation_date_to'])->startOfDay();

            if ($from->diffInDays($to) > $maxRangeDays) {
                throw new BadRequestError("El rango máximo de fechas es de {$maxRangeDays} días");
            }
        }
    }
}
