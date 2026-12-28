<?php

namespace App\Http\Requests\WeeklyPlanTasks;

use App\Models\WeeklyPlanTask;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWeeklyPlanTaskStatusRequest extends FormRequest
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
            'status' => ['bail', 'required', 'integer', Rule::in(array_keys(WeeklyPlanTask::STATUS_LABELS))],
        ];
    }

    public function messages(): array
    {
        return [
            'status.required' => 'El estado es obligatorio.',
            'status.integer' => 'El estado debe ser un número entero.',
            'status.in' => 'El estado seleccionado no es válido.',
        ];
    }
}
