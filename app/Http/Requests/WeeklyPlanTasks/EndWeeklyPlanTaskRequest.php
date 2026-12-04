<?php

namespace App\Http\Requests\WeeklyPlanTasks;

use App\Enums\CaptureType;
use App\Models\WeeklyPlanTask;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class EndWeeklyPlanTaskRequest extends FormRequest
{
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
        return [
            'waste_pounds' => [$this->capturesByPallet() ? 'required' : 'nullable', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'waste_pounds.required' => 'Las libras de desecho son obligatorias.',
            'waste_pounds.numeric' => 'Las libras de desecho deben ser un valor numérico.',
            'waste_pounds.min' => 'Las libras de desecho no pueden ser negativas.',
        ];
    }

    /**
     * Waste is mandatory only on pallet lines. A missing task keeps it optional so the Service answers with a 404.
     */
    private function capturesByPallet(): bool
    {
        $task = WeeklyPlanTask::with('performance.line')->find($this->route('id'));

        return $task?->performance?->line?->capture_type === CaptureType::Pallet;
    }
}
