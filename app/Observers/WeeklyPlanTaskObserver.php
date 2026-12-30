<?php

namespace App\Observers;

use App\Errors\BadRequestError;
use App\Helpers\MailHandler;
use App\Mail\WeeklyPlanTaskChanged;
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
     * Handle the WeeklyPlanTask "updated" event. Changes are always logged; the email is only sent within its sending hours.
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

        if (! self::$sendsMail || $changes === [] || ! WeeklyPlanTaskChanged::isWithinSendingHours()) {
            return;
        }

        $mailContext = $this->mailContext($weeklyPlanTask);

        MailHandler::notifyWeeklyPlanTaskRecipients(new WeeklyPlanTaskChanged(
            'updated',
            $weeklyPlanTask->id,
            auth()->user()->name,
            now(),
            $changes,
            $mailContext['weeklyPlan'],
            $mailContext['productName'],
            $mailContext['lineName'],
            $mailContext['skuCode'],
            (int) $weeklyPlanTask->boxes,
            (float) $weeklyPlanTask->pallets,
        ));
    }

    /**
     * Resolve the weekly plan, product, SKU code and line the task belongs to.
     *
     * @return array{weeklyPlan: ?string, productName: ?string, lineName: ?string, skuCode: ?string}
     */
    private function mailContext(WeeklyPlanTask $weeklyPlanTask): array
    {
        $weeklyPlan = $weeklyPlanTask->weeklyPlan()->first();
        $performance = $weeklyPlanTask->performance()->with(['sku', 'line'])->first();

        return [
            'weeklyPlan' => $weeklyPlan ? "Semana {$weeklyPlan->week} · {$weeklyPlan->year}" : null,
            'productName' => $performance?->sku?->product_name,
            'lineName' => $performance?->line?->name,
            'skuCode' => $performance?->sku?->code,
        ];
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
