<?php

namespace App\Observers;

use App\Errors\BadRequestError;
use App\Helpers\MailHandler;
use App\Helpers\OperationDateValidator;
use App\Mail\WeeklyPlanTaskChanged;
use App\Models\LineSku;
use App\Models\WeeklyPlanTask;
use App\Models\WeeklyPlanTaskLog;

class WeeklyPlanTaskObserver
{
    /**
     * Whether the individual change email is sent on update.
     */
    public static bool $sendsMail = true;

    /**
     * Run a callback with the individual change email disabled.
     */
    public static function withoutMail(callable $callback): mixed
    {
        self::$sendsMail = false;

        try {
            return $callback();
        } finally {
            self::$sendsMail = true;
        }
    }

    /**
     * Handle the WeeklyPlanTask "creating" event.
     */
    public function creating(WeeklyPlanTask $weeklyPlanTask): void
    {
        $this->ensureAuthenticatedUser();
    }

    /**
     * Handle the WeeklyPlanTask "created" event. The creation email is sent by WeeklyPlanTasksService::createWeeklyPlanTask.
     */
    public function created(WeeklyPlanTask $weeklyPlanTask): void
    {
        WeeklyPlanTaskLog::create([
            'weekly_plan_task_id' => $weeklyPlanTask->id,
            'user_id' => auth()->user()->id,
            'event' => 'created',
            'field' => null,
            'old_value' => null,
            'new_value' => null,
        ]);
    }

    /**
     * Handle the WeeklyPlanTask "updating" event.
     */
    public function updating(WeeklyPlanTask $weeklyPlanTask): void
    {
        if (array_intersect(array_keys($weeklyPlanTask->getDirty()), WeeklyPlanTask::LOGGED_FIELDS)) {
            $this->ensureAuthenticatedUser();
        }
    }

    /**
     * Handle the WeeklyPlanTask "updated" event. Changes are always logged; the email is only sent when the task is out of schedule.
     */
    public function updated(WeeklyPlanTask $weeklyPlanTask): void
    {
        $changes = [];

        foreach ($weeklyPlanTask->getChanges() as $field => $newValue) {
            if (! in_array($field, WeeklyPlanTask::LOGGED_FIELDS, true)) {
                continue;
            }

            $oldValue = $this->stringifyValue($weeklyPlanTask->getOriginal($field));
            $newValue = $this->stringifyValue($newValue);

            WeeklyPlanTaskLog::create([
                'weekly_plan_task_id' => $weeklyPlanTask->id,
                'user_id' => auth()->user()->id,
                'event' => 'updated',
                'field' => $field,
                'old_value' => $oldValue,
                'new_value' => $newValue,
            ]);

            $changes[] = [
                'field' => $field,
                'old' => $oldValue,
                'new' => $newValue,
            ];
        }

        if (! self::$sendsMail || $changes === [] || ! OperationDateValidator::isOutOfSchedule($weeklyPlanTask->operation_date)) {
            return;
        }

        $performance = $weeklyPlanTask->performance()->with(['sku', 'line'])->first();

        MailHandler::notifyWeeklyPlanTaskRecipients(new WeeklyPlanTaskChanged(
            event: 'updated',
            userName: auth()->user()->name,
            changedAt: now(),
            changes: $this->withReadableLineSku($changes),
            productName: $performance?->sku?->product_name,
            lineName: $performance?->line?->name,
            skuCode: $performance?->sku?->code,
            boxes: (int) $weeklyPlanTask->boxes,
            pallets: (float) $weeklyPlanTask->pallets,
            operationDate: $this->stringifyValue($weeklyPlanTask->operation_date),
        ));
    }

    /**
     * Replace the line_sku_id values of the change list with the line name and SKU code they point to.
     *
     * @param  array<int, array{field: string, old: ?string, new: ?string}>  $changes
     * @return array<int, array{field: string, old: ?string, new: ?string}>
     */
    private function withReadableLineSku(array $changes): array
    {
        return array_map(function (array $change): array {
            if ($change['field'] !== 'line_sku_id') {
                return $change;
            }

            $lineSkus = LineSku::with(['sku', 'line'])->findMany(array_filter([$change['old'], $change['new']]))->keyBy('id');
            $describe = static function (?string $id) use ($lineSkus): ?string {
                $lineSku = $lineSkus->get($id);

                return implode(' · ', array_filter([$lineSku?->line?->name, $lineSku?->sku?->code])) ?: null;
            };

            return [...$change, 'old' => $describe($change['old']), 'new' => $describe($change['new'])];
        }, $changes);
    }

    /**
     * Abort the operation when there is no authenticated user to attribute the change to.
     */
    private function ensureAuthenticatedUser(): void
    {
        if (! auth()->user()) {
            throw new BadRequestError('No hay un usuario autenticado para registrar el cambio');
        }
    }

    /**
     * Cast a logged value to text, keeping real nulls as null.
     */
    private function stringifyValue(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
