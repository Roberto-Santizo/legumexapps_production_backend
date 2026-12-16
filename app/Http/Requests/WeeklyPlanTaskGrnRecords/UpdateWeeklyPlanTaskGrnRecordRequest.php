<?php

namespace App\Http\Requests\WeeklyPlanTaskGrnRecords;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Partial update of the fixed GRN (header) fields: omitted fields keep their value; the required ones can not be cleared
 * (observations can be set to null). applied_raw_lbs and rejected_lbs are only accepted once the GRN is closed.
 */
class UpdateWeeklyPlanTaskGrnRecordRequest extends FormRequest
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
            'entry_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'grn' => ['sometimes', 'required', 'string', 'max:50'],
            'intake_lbs' => ['sometimes', 'required', 'numeric', 'min:0'],
            'applied_raw_lbs' => ['sometimes', 'required', 'numeric', 'min:0'],
            'rejected_lbs' => ['sometimes', 'required', 'numeric', 'min:0'],
            'grn_balance' => ['prohibited'],
            'observations' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'entry_date.required' => 'La fecha de ingreso es obligatoria.',
            'entry_date.date_format' => 'La fecha de ingreso debe tener el formato Y-m-d.',

            'grn.required' => 'El GRN es obligatorio.',
            'grn.string' => 'El GRN debe ser una cadena de texto.',
            'grn.max' => 'El GRN no debe exceder 50 caracteres.',

            'intake_lbs.required' => 'El peso en libras al ingreso es obligatorio.',
            'intake_lbs.numeric' => 'El peso en libras al ingreso debe ser un valor numérico.',
            'intake_lbs.min' => 'El peso en libras al ingreso debe ser mayor o igual a 0.',

            'applied_raw_lbs.required' => 'La MP aplicada es obligatoria.',
            'applied_raw_lbs.numeric' => 'La MP aplicada debe ser un valor numérico.',
            'applied_raw_lbs.min' => 'La MP aplicada debe ser mayor o igual a 0.',

            'rejected_lbs.required' => 'El rechazo es obligatorio.',
            'rejected_lbs.numeric' => 'El rechazo debe ser un valor numérico.',
            'rejected_lbs.min' => 'El rechazo debe ser mayor o igual a 0.',

            'grn_balance.prohibited' => 'El saldo es calculado y no se puede enviar.',

            'observations.string' => 'Las observaciones deben ser una cadena de texto.',
            'observations.max' => 'Las observaciones no deben exceder 500 caracteres.',
        ];
    }
}
