<?php

namespace App\Http\Requests\PackingMaterialTransactions;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CreatePackingMaterialReturnRequest extends FormRequest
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
            'reference' => ['required', 'string'],
            'responsable' => ['required', 'string'],
            'observations' => ['nullable', 'string'],
            'responsable_signature' => ['required', 'image', 'mimes:png', 'max:1024'],
            'user_signature' => ['required', 'image', 'mimes:png', 'max:1024'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.lote' => ['required', 'string'],
            'items.*.destination' => ['nullable', 'string'],
            'items.*.packing_material_id' => ['required', 'integer', 'exists:packing_materials,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reference.required' => 'La referencia es obligatoria.',
            'reference.string' => 'La referencia debe ser una cadena de texto.',

            'responsable.required' => 'El responsable es obligatorio.',
            'responsable.string' => 'El responsable debe ser una cadena de texto.',

            'observations.string' => 'Las observaciones deben ser una cadena de texto.',

            'responsable_signature.required' => 'La firma del responsable es obligatoria.',
            'responsable_signature.image' => 'La firma del responsable debe ser una imagen.',
            'responsable_signature.mimes' => 'La firma del responsable debe ser un archivo PNG.',
            'responsable_signature.max' => 'La firma del responsable no debe pesar más de 1 MB.',

            'user_signature.required' => 'La firma del usuario es obligatoria.',
            'user_signature.image' => 'La firma del usuario debe ser una imagen.',
            'user_signature.mimes' => 'La firma del usuario debe ser un archivo PNG.',
            'user_signature.max' => 'La firma del usuario no debe pesar más de 1 MB.',

            'items.required' => 'Los detalles de la devolución son obligatorios.',
            'items.array' => 'Los detalles de la devolución deben ser un arreglo.',
            'items.min' => 'La devolución debe tener al menos un detalle.',

            'items.*.quantity.required' => 'La cantidad de cada detalle es obligatoria.',
            'items.*.quantity.numeric' => 'La cantidad de cada detalle debe ser un número.',
            'items.*.quantity.gt' => 'La cantidad de cada detalle debe ser mayor a 0.',

            'items.*.lote.required' => 'El lote de cada detalle es obligatorio.',
            'items.*.lote.string' => 'El lote de cada detalle debe ser una cadena de texto.',

            'items.*.destination.string' => 'El destino de cada detalle debe ser una cadena de texto.',

            'items.*.packing_material_id.required' => 'El material de empaque de cada detalle es obligatorio.',
            'items.*.packing_material_id.integer' => 'El material de empaque de cada detalle debe ser un número entero.',
            'items.*.packing_material_id.exists' => 'El material de empaque no existe.',
        ];
    }
}
