<?php

namespace App\Helpers;

use App\Errors\BadRequestError;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class OperationDateValidator
{
    /**
     * Hour of the day (0-23, app timezone) at which the schedule of the next day is closed.
     */
    private const SCHEDULE_CUTOFF_HOUR = 15;

    /**
     * Reject operation dates before today (app timezone). Keeping the date the task already has is always allowed,
     * so tasks scheduled in the past can still be edited.
     */
    public static function ensureIsNotPast(?string $operationDate, ?CarbonInterface $currentOperationDate = null): void
    {
        if ($operationDate === null) {
            return;
        }

        $newDate = Carbon::parse($operationDate);

        if ($newDate->toDateString() === $currentOperationDate?->toDateString()) {
            return;
        }

        if (self::isPast($newDate)) {
            throw new BadRequestError('La fecha de operación no puede ser una fecha pasada');
        }
    }

    /**
     * Whether the operation date is a day before today (app timezone). Tasks without date are never past.
     */
    public static function isPast(?CarbonInterface $operationDate): bool
    {
        return $operationDate !== null
            && $operationDate->toDateString() < now(config('app.timezone'))->toDateString();
    }

    /**
     * Whether scheduling a task now for this operation date is out of schedule (app timezone):
     * always when it operates today, and from the cutoff hour onwards when it operates tomorrow.
     */
    public static function isOutOfSchedule(?CarbonInterface $operationDate): bool
    {
        if ($operationDate === null) {
            return false;
        }

        $now = now(config('app.timezone'));

        return match ($operationDate->toDateString()) {
            $now->toDateString() => true,
            $now->copy()->addDay()->toDateString() => $now->hour >= self::SCHEDULE_CUTOFF_HOUR,
            default => false,
        };
    }
}
