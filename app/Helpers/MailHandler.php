<?php

namespace App\Helpers;

use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class MailHandler
{
    /**
     * Send a mailable to the configured weekly plan task recipients.
     *
     * Returns silently when no recipient is configured, and never lets a
     * delivery failure bubble up into the operation that triggered it.
     */
    public static function notifyWeeklyPlanTaskRecipients(Mailable $mailable): void
    {
        self::send(config('mail.weekly_plan_task_recipients'), $mailable);
    }

    /**
     * Send a mailable to the configured packing material return recipients.
     *
     * Returns silently when no recipient is configured, and never lets a
     * delivery failure bubble up into the operation that triggered it.
     */
    public static function notifyPackingMaterialReturnRecipients(Mailable $mailable): void
    {
        self::send(config('mail.packing_material_return_recipients'), $mailable);
    }

    /**
     * Send a mailable to the configured daily line employees recipients.
     *
     * Returns silently when no recipient is configured, and never lets a
     * delivery failure bubble up into the operation that triggered it.
     */
    public static function notifyDailyLineEmployeesRecipients(Mailable $mailable): void
    {
        self::send(config('mail.daily_line_employees_recipients'), $mailable);
    }

    /**
     * Send the mailable to the given recipients, logging any delivery failure instead of throwing it.
     *
     * @param  array<int, string>|null  $recipients
     */
    private static function send(?array $recipients, Mailable $mailable): void
    {
        if (empty($recipients)) {
            return;
        }

        try {
            Mail::to($recipients)->send($mailable);
        } catch (\Throwable $e) {
            Log::error('No se pudo enviar el correo de notificación.', [
                'mailable' => $mailable::class,
                'recipients' => $recipients,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
