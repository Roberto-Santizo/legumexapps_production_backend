<?php

namespace App\Mail;

use App\Models\PackingMaterialTransactionItem;
use App\Models\WeeklyPlanTask;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PackingMaterialReturnRequired extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     *
     * Expects the task with weeklyPlan, performance.sku and performance.line loaded.
     *
     * @param  array<int, array{item: PackingMaterialTransactionItem, delivered_quantity: float, quantity: float}>  $rows
     */
    public function __construct(
        protected WeeklyPlanTask $task,
        protected float $missingBoxes,
        protected array $rows,
    ) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Devolución de material de empaque pendiente — tarea #{$this->task->id}",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        $weeklyPlan = $this->task->weeklyPlan;

        return new Content(
            view: 'emails.packing-material-return-required',
            with: [
                'taskId' => $this->task->id,
                'weeklyPlan' => $weeklyPlan ? "Semana {$weeklyPlan->week} · {$weeklyPlan->year}" : null,
                'lineName' => $this->task->performance?->line?->name,
                'productName' => $this->task->performance?->sku?->product_name,
                'operationDate' => $this->task->operation_date,
                'plannedBoxes' => (float) $this->task->boxes,
                'producedBoxes' => (float) ($this->task->produced_boxes ?? 0),
                'missingBoxes' => $this->missingBoxes,
                'materials' => $this->groupByMaterial(),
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
     * Sum the calculator rows by packing material, keeping only the materials with something to return.
     *
     * @return array<int, array{code: ?string, name: ?string, delivered: float, to_return: float}>
     */
    private function groupByMaterial(): array
    {
        $materials = [];

        foreach ($this->rows as $row) {
            $item = $row['item'];
            $materials[$item->packing_material_id] ??= [
                'code' => $item->packingMaterial?->code,
                'name' => $item->packingMaterial?->name,
                'delivered' => 0.0,
                'to_return' => 0.0,
            ];

            $materials[$item->packing_material_id]['delivered'] += $row['delivered_quantity'];
            $materials[$item->packing_material_id]['to_return'] += $row['quantity'];
        }

        return array_values(array_filter($materials, fn (array $material): bool => $material['to_return'] > 0));
    }
}
