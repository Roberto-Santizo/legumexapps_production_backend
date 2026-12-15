<?php

namespace App\Http\Requests\Shared;

use App\Enums\CaptureFieldDataType;
use App\Enums\CaptureType;
use App\Models\LineField;
use App\Models\WeeklyPlanTask;
use App\Models\WeeklyPlanTaskGrnRecord;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class CaptureValueRules
{
    /**
     * Build the validation rules of the "values" object from the fields of the task line; empty when the task does not exist,
     * its line is not of the given family or has no fields, the service responds those cases.
     *
     * @param  WeeklyPlanTask|null  $task  with performance.line.lineFields.captureField loaded
     * @return array{rules: array<string, array<mixed>>, attributes: array<string, string>}
     */
    public static function forTask(?WeeklyPlanTask $task, CaptureType $captureType, bool $isUpdate): array
    {
        $line = $task?->performance?->line;

        if ($line?->capture_type !== $captureType || $line->lineFields->isEmpty()) {
            return ['rules' => [], 'attributes' => []];
        }

        return self::forLineFields($line->lineFields, $isUpdate);
    }

    /**
     * Build the validation rules of the "values" object of a product line for one capture level: header (GRN) or
     * item (product). Only the keys of that level are allowed; empty when the task does not exist, its line is not
     * a product line or has no fields of the level, the service responds those cases.
     *
     * @param  WeeklyPlanTask|null  $task  with performance.line.lineFields.captureField loaded
     * @param  string  $level  WeeklyPlanTaskGrnRecord::LEVEL_HEADER or WeeklyPlanTaskGrnRecord::LEVEL_ITEM
     * @return array{rules: array<string, array<mixed>>, attributes: array<string, string>}
     */
    public static function forProductTask(?WeeklyPlanTask $task, string $level, bool $isUpdate): array
    {
        $line = $task?->performance?->line;

        if ($line?->capture_type !== CaptureType::Product) {
            return ['rules' => [], 'attributes' => []];
        }

        $lineFields = $line->lineFields
            ->filter(fn (LineField $lineField) => WeeklyPlanTaskGrnRecord::captureLevel($lineField->captureField->key) === $level)
            ->values();

        if ($lineFields->isEmpty()) {
            return ['rules' => [], 'attributes' => []];
        }

        return self::forLineFields($lineFields, $isUpdate);
    }

    /**
     * Build the validation rules of the "values" object from the fields assigned to a line.
     *
     * @param  Collection<int, LineField>  $lineFields  with captureField loaded
     * @return array{rules: array<string, array<mixed>>, attributes: array<string, string>}
     */
    public static function forLineFields(Collection $lineFields, bool $isUpdate): array
    {
        $rules = ['values' => [self::allowedKeysRule($lineFields)]];
        $attributes = [];

        foreach ($lineFields as $lineField) {
            $captureField = $lineField->captureField;

            if ($captureField->is_calculated) {
                continue;
            }

            $attribute = "values.{$captureField->key}";

            $rules[$attribute] = [
                ...($isUpdate ? ['sometimes'] : []),
                self::isRequired($lineField, $isUpdate) ? 'required' : 'nullable',
                ...self::typeRules($lineField),
            ];

            $attributes[$attribute] = self::label($lineField);
        }

        return ['rules' => $rules, 'attributes' => $attributes];
    }

    /**
     * Spanish messages of the rules applied to the "values" object.
     *
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'values.*.required' => 'El campo :attribute es obligatorio.',
            'values.*.numeric' => 'El campo :attribute debe ser un valor numérico.',
            'values.*.integer' => 'El campo :attribute debe ser un número entero.',
            'values.*.string' => 'El campo :attribute debe ser una cadena de texto.',
            'values.*.max' => 'El campo :attribute no debe exceder :max caracteres.',
            'values.*.min' => 'El campo :attribute debe ser mayor o igual a :min.',
            'values.*.date_format' => 'El campo :attribute debe tener el formato :format.',
            'values.*.boolean' => 'El campo :attribute debe ser verdadero o falso.',
            'values.*.in' => 'El campo :attribute no es una opción válida.',
            'values.raw_material_id.exists' => 'La materia prima no existe o no es de recorte.',
            'values.recipient_id.exists' => 'El recipiente no existe.',
        ];
    }

    /**
     * Rules of the field data type; system numeric fields can not be negative and some system keys have extra limits.
     *
     * @return array<int, mixed>
     */
    private static function typeRules(LineField $lineField): array
    {
        $captureField = $lineField->captureField;

        $rules = match ($captureField->data_type) {
            CaptureFieldDataType::Number => ['numeric'],
            CaptureFieldDataType::Integer => ['integer'],
            CaptureFieldDataType::Text => ['string', 'max:500'],
            CaptureFieldDataType::Date => ['date_format:Y-m-d'],
            CaptureFieldDataType::Time => ['date_format:H:i'],
            CaptureFieldDataType::Boolean => ['boolean'],
            CaptureFieldDataType::Select => [Rule::in($captureField->options ?? [])],
        };

        if (! $captureField->is_system) {
            return $rules;
        }

        return match (true) {
            $captureField->key === 'pallet_number' => [...$rules, 'min:1'],
            $captureField->key === 'lot' => ['string', 'max:50'],
            $captureField->key === 'grn' => ['string', 'max:50'],
            $captureField->key === 'raw_material_id' => ['integer', Rule::exists('raw_materials', 'id')->where('is_trimmed', true)],
            $captureField->key === 'recipient_id' => ['integer', Rule::exists('recipients', 'id')],
            in_array($captureField->data_type, [CaptureFieldDataType::Number, CaptureFieldDataType::Integer], true) => [...$rules, 'min:0'],
            default => $rules,
        };
    }

    /**
     * Only the keys assigned to the line can be sent, and calculated fields are resolved by the backend.
     *
     * @param  Collection<int, LineField>  $lineFields
     */
    private static function allowedKeysRule(Collection $lineFields): Closure
    {
        $lineFieldsByKey = $lineFields->keyBy(fn (LineField $lineField) => $lineField->captureField->key);

        return function (string $attribute, mixed $value, Closure $fail) use ($lineFieldsByKey): void {
            if (! is_array($value)) {
                return;
            }

            foreach (array_keys($value) as $key) {
                $lineField = $lineFieldsByKey->get($key);

                if (! $lineField) {
                    $fail("El campo {$key} no está configurado para la línea");
                } elseif ($lineField->captureField->is_calculated) {
                    $fail('El campo '.self::label($lineField).' es calculado y no se puede enviar');
                }
            }
        };
    }

    /**
     * The raw material of a product is always required when it is created, even if the line field is optional.
     */
    private static function isRequired(LineField $lineField, bool $isUpdate): bool
    {
        return $lineField->is_required || (! $isUpdate && $lineField->captureField->key === 'raw_material_id');
    }

    private static function label(LineField $lineField): string
    {
        return $lineField->label ?: $lineField->captureField->label;
    }
}
