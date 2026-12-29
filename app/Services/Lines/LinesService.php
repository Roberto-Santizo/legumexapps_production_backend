<?php

namespace App\Services\Lines;

use App\Errors\BadRequestError;
use App\Errors\NotFoundError;
use App\Imports\LinesImport;
use App\Interfaces\Lines\LinesServiceInterface;
use App\Models\Line;
use App\Models\LineActivity;
use App\Models\LineField;
use App\Models\WeeklyPlanTask;
use App\Models\WeeklyPlanTaskEmployee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Override;

class LinesService implements LinesServiceInterface
{
    #[Override]
    public function createLine(array $data)
    {
        $newLine = Line::create($data);

        return $newLine;
    }

    #[Override]
    public function getLines(Request $request, ?string $limit)
    {
        $query = Line::query()->withCount(['lineActivities', 'positions']);
        $skuId = $request->query('skuId');

        if ($skuId) {
            $query->whereHas('performances', function ($p0) use ($skuId) {
                $p0->where('sku_id', $skuId);
                $p0->where('status', 1);
            });
        }

        if ($request->query('name')) {
            $query->where('name', 'LIKE', '%'.$request->query('name').'%');
        }

        if ($request->query('code')) {
            $query->where('code', 'LIKE', '%'.$request->query('code').'%');
        }

        if ($request->has('isWildcard')) {
            $query->where('is_wildcard', $request->boolean('isWildcard'));
        }

        if ($limit) {
            return $query->paginate($limit);
        }

        return $query->get();
    }

    #[Override]
    public function getLineById(string $id)
    {
        $line = Line::withCount(['lineActivities', 'positions'])->find($id);

        if (! $line) {
            throw new NotFoundError('La línea no existe');
        }

        return $line;
    }

    #[Override]
    public function getLineByCode(string $code)
    {
        $line = Line::withCount(['lineActivities', 'positions'])->where('code', '=', $code)->first();
        if (! $line) {
            throw new NotFoundError('La línea no existe');
        }

        return $line;
    }

    #[Override]
    public function updateLineById(string $id, array $data)
    {
        $line = $this->getLineByCode($id);

        $isCaptureTypeChanged = isset($data['capture_type']) && $data['capture_type'] !== $line->capture_type->value;
        if ($isCaptureTypeChanged && $line->lineFields()->exists()) {
            throw new BadRequestError('No se puede cambiar la familia de captura de una línea con campos configurados');
        }

        $line->update($data);
        $line->save();

        return true;
    }

    #[Override]
    public function deleteLineById(string $id)
    {
        $line = $this->getLineByCode($id);
        $line->delete();

        return true;
    }

    #[Override]
    public function uploadFile(mixed $file)
    {
        $rows = Excel::toCollection(new LinesImport, $file)->first() ?? collect();

        if ($rows->isEmpty()) {
            throw new BadRequestError('El archivo no contiene filas');
        }

        $existingCodes = Line::pluck('code')->flip();

        $now = now();
        $errors = [];
        $codesInFile = [];
        $linesToCreate = [];

        foreach ($rows as $index => $row) {
            $lineNumber = $index + 2;
            $rowErrors = [];

            $name = trim((string) ($row['nombre'] ?? ''));
            $code = trim((string) ($row['codigo'] ?? ''));
            $shift = trim((string) ($row['turno'] ?? ''));

            if ($name === '') {
                $rowErrors[] = "Línea {$lineNumber}: el campo 'nombre' es obligatorio";
            }

            if ($code === '') {
                $rowErrors[] = "Línea {$lineNumber}: el campo 'codigo' es obligatorio";
            } elseif ($existingCodes->has($code)) {
                $rowErrors[] = "Línea {$lineNumber}: el código '{$code}' ya existe";
            } elseif (isset($codesInFile[$code])) {
                $rowErrors[] = "Línea {$lineNumber}: el código '{$code}' está repetido en el archivo";
            }

            if ($code !== '') {
                $codesInFile[$code] = true;
            }

            if ($shift === '') {
                $rowErrors[] = "Línea {$lineNumber}: el campo 'turno' es obligatorio";
            } elseif (! is_numeric($shift)) {
                $rowErrors[] = "Línea {$lineNumber}: 'turno' debe ser numérico";
            }

            if (! empty($rowErrors)) {
                array_push($errors, ...$rowErrors);

                continue;
            }

            $linesToCreate[] = [
                'name' => $name,
                'code' => $code,
                'shift' => $shift,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (! empty($errors)) {
            throw new BadRequestError(implode(PHP_EOL, $errors));
        }

        DB::transaction(function () use ($linesToCreate) {
            Line::insert($linesToCreate);
        });

        return ['created' => count($linesToCreate)];
    }

    /**
     * Replace the capture fields and activities of the target line with the ones of the source line.
     *
     * @param  array{source_line_id: int, target_line_id: int}  $data
     * @return array{fields: int, activities: int}
     */
    #[Override]
    public function copyLineConfiguration(array $data): array
    {
        return DB::transaction(function () use ($data) {
            Line::whereKey($data['target_line_id'])->lockForUpdate()->first();

            $sourceLine = $this->getLineById((string) $data['source_line_id']);
            $targetLine = $this->getLineById((string) $data['target_line_id']);

            if ($sourceLine->capture_type !== $targetLine->capture_type) {
                throw new BadRequestError('Las líneas no tienen el mismo tipo de captura');
            }

            $sourceFields = $sourceLine->lineFields()->orderBy('order')->orderBy('id')->get();
            $sourceActivities = $sourceLine->lineActivities()->orderBy('id')->get();

            if ($sourceFields->isEmpty() && $sourceActivities->isEmpty()) {
                throw new BadRequestError('La línea base no tiene configuración para copiar');
            }

            $this->ensureConfigurationIsNotInUse($targetLine);

            $targetLine->lineFields()->delete();
            $targetLine->lineActivities()->delete();

            $targetLine->lineFields()->createMany(
                $sourceFields->map(fn (LineField $lineField) => $lineField->only(['capture_field_id', 'is_required', 'order', 'label']))
            );
            $targetLine->lineActivities()->createMany(
                $sourceActivities->map(fn (LineActivity $lineActivity) => $lineActivity->only(['activity_id']))
            );

            return [
                'fields' => $sourceFields->count(),
                'activities' => $sourceActivities->count(),
            ];
        });
    }

    /**
     * The configuration of a line can only be replaced while it has no captures, assigned employees or positions.
     */
    private function ensureConfigurationIsNotInUse(Line $line): void
    {
        $activityIds = $line->lineActivities()->pluck('activity_id', 'id');

        if ($activityIds->isEmpty() && $line->lineFields()->doesntExist()) {
            return;
        }

        $hasCaptures = WeeklyPlanTask::whereHas('performance', fn ($p0) => $p0->where('line_id', $line->id))
            ->whereHas($line->capture_type->recordsRelation())
            ->exists();

        if ($hasCaptures) {
            throw new BadRequestError('No se puede reemplazar la configuración de una línea con capturas registradas');
        }

        if (WeeklyPlanTaskEmployee::withTrashed()->whereIn('line_activity_id', $activityIds->keys())->exists()) {
            throw new BadRequestError('No se puede reemplazar la configuración de una línea con personal asignado a sus actividades');
        }

        if ($line->positions()->whereIn('activity_id', $activityIds->values())->exists()) {
            throw new BadRequestError('No se puede reemplazar la configuración de una línea con posiciones asignadas a sus actividades');
        }
    }
}
