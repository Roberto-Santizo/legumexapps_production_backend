<?php

namespace App\Http\Requests\Lines;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CopyLineConfigurationRequest extends FormRequest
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
            'source_line_id' => ['bail', 'required', 'integer', 'exists:lines,id'],
            'target_line_id' => ['bail', 'required', 'integer', 'different:source_line_id', 'exists:lines,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'source_line_id.required' => 'La línea base es obligatoria.',
            'source_line_id.integer' => 'La línea base debe ser un número entero.',
            'source_line_id.exists' => 'La línea base no existe.',

            'target_line_id.required' => 'La línea destino es obligatoria.',
            'target_line_id.integer' => 'La línea destino debe ser un número entero.',
            'target_line_id.different' => 'La línea destino debe ser distinta a la línea base.',
            'target_line_id.exists' => 'La línea destino no existe.',
        ];
    }
}
