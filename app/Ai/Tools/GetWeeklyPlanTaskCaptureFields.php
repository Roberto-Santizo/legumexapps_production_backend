<?php

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\DefinesTaskArguments;
use App\Ai\Tools\Concerns\RespondsToAssistant;
use App\Enums\CaptureType;
use App\Http\Resources\LineFields\LineFieldResource;
use App\Interfaces\WeeklyPlanTaskAssistant\WeeklyPlanTaskAssistantServiceInterface;
use App\Models\WeeklyPlanTaskGrnRecord;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetWeeklyPlanTaskCaptureFields implements Tool
{
    use DefinesTaskArguments, RespondsToAssistant;

    public function __construct(private WeeklyPlanTaskAssistantServiceInterface $service) {}

    /**
     * Get the description of the tool's purpose.
     */
    public function description(): Stringable|string
    {
        return 'Campos de captura configurados en la línea de una tarea: familia de captura (capture_type) y, por campo, key, etiqueta, tipo de dato, si es requerido o calculado, su orden y, en product, '
            .'su nivel (level: header = GRN, item = producto). En product, grn_fields lista los campos fijos del GRN, que no dependen de la línea; '
            .'la MP aplicada y el rechazo se capturan al cerrar el GRN.';
    }

    /**
     * Execute the tool.
     */
    public function handle(Request $request): Stringable|string
    {
        $arguments = $request->validate($this->taskIdRules(), $this->taskArgumentsMessages());

        return $this->attempt(function () use ($arguments) {
            $lineFields = $this->service->getTaskCaptureFields((string) $arguments['task_id']);

            $captureType = $lineFields->first()?->line?->capture_type;

            return $this->json([
                'capture_type' => $captureType?->value,
                'grn_fields' => $captureType === CaptureType::Product ? $this->grnFields() : null,
                'fields' => LineFieldResource::collection($lineFields)->resolve(),
            ]);
        });
    }

    /**
     * Fixed GRN (header) fields of a product line.
     *
     * @return list<array{key: string, label: string, data_type: string, is_calculated: bool}>
     */
    private function grnFields(): array
    {
        return collect(WeeklyPlanTaskGrnRecord::HEADER_FIELDS)
            ->map(fn (array $field, string $key) => [
                'key' => $key,
                'label' => $field['label'],
                'data_type' => $field['data_type']->value,
                'is_calculated' => $field['is_calculated'],
            ])
            ->values()
            ->all();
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
