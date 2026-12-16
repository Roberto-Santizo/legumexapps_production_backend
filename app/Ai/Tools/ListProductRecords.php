<?php

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\DefinesTaskArguments;
use App\Ai\Tools\Concerns\RespondsToAssistant;
use App\Enums\CaptureType;
use App\Http\Resources\WeeklyPlanTaskGrnRecords\WeeklyPlanTaskGrnRecordResource;
use App\Interfaces\WeeklyPlanTaskAssistant\WeeklyPlanTaskAssistantServiceInterface;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ListProductRecords implements Tool
{
    use DefinesTaskArguments, RespondsToAssistant;

    public function __construct(private WeeklyPlanTaskAssistantServiceInterface $service) {}

    /**
     * Get the description of the tool's purpose.
     */
    public function description(): Stringable|string
    {
        return 'Lista las tomas por producto (familia product) de una tarea, GRN por GRN: fecha de ingreso, GRN, ingreso (intake_lbs), MP aplicada (applied_raw_lbs), saldo (grn_balance = ingreso − MP aplicada), '
            .'libras producidas del GRN (trimmed_lbs = Σ peso neto de sus productos), rechazo (rejected_lbs), % recuperación (recovery_pct = trimmed_lbs / MP aplicada), % rechazo (rejection_pct = rechazo / MP aplicada), '
            .'observaciones y cierre (is_closed, closed_at, closed_by_name; la MP aplicada y el rechazo se capturan al cerrar el GRN, antes pueden venir null). '
            .'Cada GRN trae sus productos (products): materia prima (raw_material_name), peso bruto (gross_weight), recipiente (recipient_name, recipient_weight), '
            .'cantidad de recipientes (recipient_qty) y peso neto (net_weight = bruto − cantidad × peso del recipiente); una materia prima puede repetirse en un GRN. '
            .'Para totales o porcentajes usa SummarizeProductRecords.';
    }

    /**
     * Execute the tool.
     */
    public function handle(Request $request): Stringable|string
    {
        $arguments = $request->validate($this->taskIdRules(), $this->taskArgumentsMessages());

        return $this->attempt(fn () => $this->json(
            WeeklyPlanTaskGrnRecordResource::collection(
                $this->service->getCaptureRecords((string) $arguments['task_id'], CaptureType::Product)
            )->resolve()
        ));
    }

    /**
     * Get the tool's schema definition.
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'task_id' => $this->taskIdSchema($schema)->required(),
        ];
    }
}
