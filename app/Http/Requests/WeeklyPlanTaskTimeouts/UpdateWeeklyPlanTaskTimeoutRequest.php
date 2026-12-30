<?php

namespace App\Http\Requests\WeeklyPlanTaskTimeouts;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateWeeklyPlanTaskTimeoutRequest extends FormRequest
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
            'timeout_id' => ['sometimes', 'required', 'integer', 'exists:timeouts,id'],
            'observation' => ['sometimes', 'nullable', 'string', 'max:500'],
            'start_date' => ['sometimes', 'required', 'date'],
            'end_date' => ['sometimes', 'nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'timeout_id.required' => 'El tipo de tiempo muerto es obligatorio.',
            'timeout_id.integer' => 'El tipo de tiempo muerto debe ser un número entero.',
            'timeout_id.exists' => 'El tipo de tiempo muerto no existe.',

            'observation.string' => 'La observación debe ser un texto.',
            'observation.max' => 'La observación no puede superar los 500 caracteres.',

            'start_date.required' => 'La fecha de inicio es obligatoria.',
            'start_date.date' => 'La fecha de inicio debe ser una fecha válida.',

            'end_date.date' => 'La fecha de fin debe ser una fecha válida.',
        ];
    }
}
