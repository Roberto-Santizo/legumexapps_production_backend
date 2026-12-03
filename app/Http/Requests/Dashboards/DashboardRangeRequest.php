<?php

namespace App\Http\Requests\Dashboards;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class DashboardRangeRequest extends FormRequest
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
            'startDate' => ['nullable', 'date_format:Y-m-d', 'required_with:endDate'],
            'endDate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:startDate'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'startDate.date_format' => 'La fecha inicial debe tener el formato AAAA-MM-DD.',
            'startDate.required_with' => 'La fecha inicial es requerida cuando se envía la fecha final.',
            'endDate.date_format' => 'La fecha final debe tener el formato AAAA-MM-DD.',
            'endDate.after_or_equal' => 'La fecha final debe ser igual o posterior a la fecha inicial.',
        ];
    }
}
