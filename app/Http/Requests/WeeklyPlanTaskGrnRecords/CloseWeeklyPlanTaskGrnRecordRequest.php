<?php

namespace App\Http\Requests\WeeklyPlanTaskGrnRecords;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Closing of a GRN: captures its applied raw material and rejected pounds.
 */
class CloseWeeklyPlanTaskGrnRecordRequest extends FormRequest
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
            'applied_raw_lbs' => ['required', 'numeric', 'min:0'],
            'rejected_lbs' => ['required', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'applied_raw_lbs.required' => 'La MP aplicada es obligatoria.',
            'applied_raw_lbs.numeric' => 'La MP aplicada debe ser un valor numérico.',
            'applied_raw_lbs.min' => 'La MP aplicada debe ser mayor o igual a 0.',

            'rejected_lbs.required' => 'El rechazo es obligatorio.',
            'rejected_lbs.numeric' => 'El rechazo debe ser un valor numérico.',
            'rejected_lbs.min' => 'El rechazo debe ser mayor o igual a 0.',
        ];
    }
}
