<?php

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\DefinesTaskArguments;
use App\Ai\Tools\Concerns\RespondsToAssistant;
use App\Enums\CaptureType;
use App\Http\Resources\WeeklyPlanTaskAssistant\CaptureSummaryResource;
use App\Interfaces\WeeklyPlanTaskAssistant\WeeklyPlanTaskAssistantServiceInterface;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class SummarizeProductRecords implements Tool
{
    use DefinesTaskArguments, RespondsToAssistant;

    public function __construct(private WeeklyPlanTaskAssistantServiceInterface $service) {}

    /**
     * Get the description of the tool's purpose.
     */
    public function description(): Stringable|string
    {
        return 'Resume las tomas por producto (familia product) de una tarea (task_id) o de las tareas que cumplen los filtros, nunca ambos. '
            .'Devuelve libras planificadas, producidas (produced_lbs = Σ peso neto de los productos) y % de avance; records_count = GRN registrados y closed_records_count = GRN cerrados; '
            .'totales de ingreso, MP aplicada, peso neto (trimmed_lbs), rechazo y saldo GRN; recovery_pct = Σ peso neto / Σ MP aplicada × 100 y rejection_pct = Σ rechazo / Σ MP aplicada × 100 '
            .'(ponderados, solo sobre los GRN con ambos valores; MP aplicada y rechazo se capturan al cerrar el GRN); grupos por materia prima (raw_material_id, code, product_name, '
            .'MP asignada proporcional a su peso neto, peso neto como trimmed_lbs y recovery_pct; el rechazo es del GRN, no por materia prima); '
            .'y, con filtros, desglose por tarea (by_task). Usa siempre esta tool para totales y porcentajes.';
    }

    /**
     * Execute the tool.
     */
    public function handle(Request $request): Stringable|string
    {
        $scope = $request->validate([
            ...$this->taskIdRules('nullable'),
            ...$this->taskFiltersRules(),
        ], $this->taskArgumentsMessages());

        return $this->attempt(fn () => $this->json(
            (new CaptureSummaryResource($this->service->summarizeCaptureRecords(CaptureType::Product, $scope)))->resolve()
        ));
    }

    /**
     * Get the tool's schema definition.
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'task_id' => $this->taskIdSchema($schema)->nullable(),
            ...$this->taskFiltersSchema($schema),
        ];
    }
}
