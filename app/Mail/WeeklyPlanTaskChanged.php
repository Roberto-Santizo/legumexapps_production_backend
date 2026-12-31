<?php

namespace App\Mail;

use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WeeklyPlanTaskChanged extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Hour of the day (0-23, app timezone) from which creating or editing a task sends this email.
     */
    private const SEND_FROM_HOUR = 15;

    /**
     * Human readable label of every tracked field.
     *
     * @var array<string, string>
     */
    public const FIELD_LABELS = [
        'boxes' => 'Cajas',
        'operation_date' => 'Fecha de operación',
        'line_sku_id' => 'Línea / SKU',
    ];

    /**
     * Create a new message instance.
     *
     * @param  'created'|'updated'  $event
     * @param  array<int, array{field: string, old: ?string, new: ?string}>  $changes  Only for updates; line_sku_id values must already be readable text, not ids.
     */
    public function __construct(
        protected string $event,
        protected string $userName,
        protected Carbon $changedAt,
        protected array $changes = [],
        protected ?string $productName = null,
        protected ?string $lineName = null,
        protected ?string $skuCode = null,
        protected ?int $boxes = null,
        protected ?float $pallets = null,
        protected ?string $operationDate = null,
    ) {}

    /**
     * Whether the current time is within the hours in which this email is sent.
     */
    public static function isWithinSendingHours(): bool
    {
        return now(config('app.timezone'))->hour >= self::SEND_FROM_HOUR;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->event === 'created' ? 'TAREA CREADA' : 'TAREA ACTUALIZADA',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.weekly-plan-task-changed',
            with: [
                'event' => $this->event,
                'userName' => $this->userName,
                'changedAt' => $this->changedAt,
                'changes' => $this->readableChanges(),
                'productName' => $this->productName,
                'lineName' => $this->lineName,
                'taskDetails' => $this->taskDetails(),
                'logoUrl' => config('mail.logo_url'),
            ],
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }

    /**
     * Current data of the task, leaving out what is empty or already listed as a change.
     *
     * @return array<string, string>
     */
    private function taskDetails(): array
    {
        $changedFields = array_column($this->changes, 'field');

        return array_filter([
            'Fecha de operación' => in_array('operation_date', $changedFields, true) ? null : $this->formatValue('operation_date', $this->operationDate),
            'SKU' => in_array('line_sku_id', $changedFields, true) ? null : $this->skuCode,
            'Cajas' => in_array('boxes', $changedFields, true) || $this->boxes === null ? null : number_format($this->boxes),
            'Pallets' => $this->pallets > 0 ? (string) round($this->pallets, 2) : null,
        ], static fn (?string $value): bool => $value !== null);
    }

    /**
     * Attach the Spanish label to each change and format its values for reading.
     *
     * @return array<int, array{label: string, old: ?string, new: ?string}>
     */
    private function readableChanges(): array
    {
        return array_map(fn (array $change): array => [
            'label' => self::FIELD_LABELS[$change['field']] ?? $change['field'],
            'old' => $this->formatValue($change['field'], $change['old']),
            'new' => $this->formatValue($change['field'], $change['new']),
        ], $this->changes);
    }

    /**
     * Format the raw value of a tracked field for reading.
     */
    private function formatValue(string $field, ?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return match ($field) {
            'boxes' => number_format((float) $value),
            'operation_date' => Carbon::parse($value)->format('d/m/Y'),
            default => $value,
        };
    }
}
