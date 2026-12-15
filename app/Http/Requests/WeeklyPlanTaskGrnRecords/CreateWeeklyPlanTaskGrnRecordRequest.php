<?php

namespace App\Http\Requests\WeeklyPlanTaskGrnRecords;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The GRN (header) fields are fixed by the model, see WeeklyPlanTaskGrnRecord::HEADER_FIELDS; they do not depend on
 * the line configuration.
 */
class CreateWeeklyPlanTaskGrnRecordRequest extends FormRequest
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
            'weekly_plan_task_id' => ['required', 'integer', 'exists:weekly_plan_tasks,id'],
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'grn' => ['required', 'string', 'max:50'],
            'intake_lbs' => ['required', 'numeric', 'min:0'],
            'applied_raw_lbs' => ['required', 'numeric', 'min:0'],
            'grn_balance' => ['prohibited'],
            'observations' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'weekly_plan_task_id.required' => 'La tarea del plan semanal es obligatoria.',
            'weekly_plan_task_id.integer' => 'La tarea del plan semanal debe ser un número entero.',
            'weekly_plan_task_id.exists' => 'La tarea del plan semanal no existe.',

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

            'grn_balance.prohibited' => 'El saldo es calculado y no se puede enviar.',

            'observations.string' => 'Las observaciones deben ser una cadena de texto.',
            'observations.max' => 'Las observaciones no deben exceder 500 caracteres.',
        ];
    }
}
