<?php

namespace App\Http\Requests\WeeklyPlanTaskProductRecords;

use App\Http\Requests\Shared\CaptureValueRules;
use App\Models\WeeklyPlanTaskGrnRecord;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CreateWeeklyPlanTaskProductRecordRequest extends FormRequest
{
    /**
     * @var array{rules: array<string, array<mixed>>, attributes: array<string, string>}|null
     */
    private ?array $captureValueRules = null;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $captureRules = $this->captureValueRules()['rules'];

        return [
            'weekly_plan_task_grn_record_id' => ['required', 'integer', 'exists:weekly_plan_task_grn_records,id'],
            ...$captureRules,
            'values' => ['required', 'array', ...($captureRules['values'] ?? [])],
        ];
    }

    public function messages(): array
    {
        return [
            'weekly_plan_task_grn_record_id.required' => 'El registro GRN es obligatorio.',
            'weekly_plan_task_grn_record_id.integer' => 'El registro GRN debe ser un número entero.',
            'weekly_plan_task_grn_record_id.exists' => 'El registro GRN no existe.',

            'values.required' => 'Los valores de la captura son obligatorios.',
            'values.array' => 'Los valores de la captura deben ser un objeto.',

            ...CaptureValueRules::messages(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->captureValueRules()['attributes'];
    }

    /**
     * Rules of the product level fields assigned to the line of the GRN task, see CaptureValueRules::forProductTask.
     *
     * @return array{rules: array<string, array<mixed>>, attributes: array<string, string>}
     */
    private function captureValueRules(): array
    {
        if ($this->captureValueRules === null) {
            $grnRecordId = $this->input('weekly_plan_task_grn_record_id');
            $grnRecord = is_numeric($grnRecordId) ? WeeklyPlanTaskGrnRecord::with('task.performance.line.lineFields.captureField')->find($grnRecordId) : null;
            $this->captureValueRules = CaptureValueRules::forProductTask($grnRecord?->task, WeeklyPlanTaskGrnRecord::LEVEL_ITEM, false);
        }

        return $this->captureValueRules;
    }
}
