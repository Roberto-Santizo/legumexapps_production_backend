<?php

namespace App\Http\Requests\Recipients;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRecipientRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255', Rule::unique('recipients', 'name')->ignore($this->route('recipient'))],
            'weight' => ['required', 'numeric', 'min:0', 'max:999999.99'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'El nombre es obligatorio.',
            'name.string' => 'El nombre debe ser una cadena de texto.',
            'name.max' => 'El nombre no debe exceder 255 caracteres.',
            'name.unique' => 'Ya existe un recipiente con ese nombre.',
            'weight.required' => 'El peso es obligatorio.',
            'weight.numeric' => 'El peso debe ser numérico.',
            'weight.min' => 'El peso no puede ser negativo.',
            'weight.max' => 'El peso no debe exceder 999999.99.',
        ];
    }
}
