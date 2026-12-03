<?php

namespace App\Http\Requests\WeeklyPlan;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Override;

class UpdateWeeklyPlanRequest extends FormRequest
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
            'year' => ['required', 'numeric'],
            'week' => ['required', 'numeric', 'max:52', 'min:1']
        ];
    }

    #[Override]
    public function messages()
    {
        return [
            'year.required' => 'El año es requerido',
            'year.numeric' => 'El año debe de ser un dato númerico',
            'week.required' => 'El año es requerido',
            'week.numeric' => 'El año debe de ser un dato númerico',
            'week.max' => 'La semana no puede ser mayor a 52',
            'week.min' => 'La semana debe de ser minimo 1',
        ];
    }
}
