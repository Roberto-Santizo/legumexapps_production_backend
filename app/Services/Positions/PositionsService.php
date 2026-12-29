<?php

namespace App\Services\Positions;

use App\Errors\BadRequestError;
use App\Errors\NotFoundError;
use App\Imports\PositionsImport;
use App\Interfaces\Positions\PositionsServiceInterface;
use App\Models\Activity;
use App\Models\Line;
use App\Models\LineActivity;
use App\Models\Position;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Override;

class PositionsService implements PositionsServiceInterface
{
    #[Override]
    public function createPosition(array $data)
    {
        $this->ensureActivityAssignedToLine($data['line_id'], $data['activity_id']);

        $position = Position::create($data);

        return $position;
    }

    #[Override]
    public function getPositions(?string $limit, Request $request)
    {
        $query = Position::query()->with(['line', 'activity']);

        if ($request->query('lineCode')) {
            $query->whereHas('line', function ($p0) use ($request) {
                $p0->where('code', '=', $request->query('lineCode'));
            });
        }

        if ($request->query('line')) {
            $query->whereHas('line', function ($p0) use ($request) {
                $p0->where('name', 'LIKE', '%'.$request->query('line').'%');
            });
        }

        if ($request->filled('line_id')) {
            $query->where('line_id', $request->query('line_id'));
        }

        if ($request->query('code')) {
            $query->where('code', 'LIKE', '%'.$request->query('code').'%');
        }

        if ($request->query('activity')) {
            $query->whereHas('activity', fn ($q) => $q->where('name', 'LIKE', '%'.mb_strtoupper($request->query('activity')).'%'));
        }

        if ($limit) {
            return $query->paginate($limit);
        }

        return $query->get();
    }

    #[Override]
    public function getPositionById(string $id)
    {
        $position = Position::find($id);
        if (! $position) {
            throw new NotFoundError('El puesto no existe');
        }

        return $position;
    }

    #[Override]
    public function updatePositionById(array $data, string $id)
    {
        $position = $this->getPositionById($id);
        $this->ensureActivityAssignedToLine($data['line_id'], $data['activity_id']);
        $position->update($data);

        return true;
    }

    /**
     * A position's activity must be assigned to its line in line_activities.
     *
     * @throws BadRequestError
     */
    private function ensureActivityAssignedToLine(int $lineId, int $activityId): void
    {
        $isAssigned = LineActivity::where('line_id', $lineId)
            ->where('activity_id', $activityId)
            ->exists();

        if ($isAssigned) {
            return;
        }

        $activityName = Activity::whereKey($activityId)->value('name');
        $lineCode = Line::whereKey($lineId)->value('code');

        throw new BadRequestError("La actividad '{$activityName}' no está asignada a la línea '{$lineCode}'");
    }

    #[Override]
    public function deletePositionById(string $id)
    {
        $position = $this->getPositionById($id);

        if ($position->taskEmployees()->withTrashed()->exists()) {
            throw new BadRequestError('No se puede eliminar un puesto con personal asignado en tareas');
        }

        $position->delete();

        return true;
    }

    #[Override]
    public function uploadFile(mixed $file)
    {
        $rows = Excel::toCollection(new PositionsImport, $file)->first() ?? collect();

        if ($rows->isEmpty()) {
            throw new BadRequestError('El archivo no contiene filas');
        }

        $existingCodes = Position::pluck('code')->flip();
        $lineIdsByCode = Line::pluck('id', 'code');
        $activityIdsByName = Activity::pluck('id', 'name');
        $assignedLineActivities = LineActivity::get(['line_id', 'activity_id'])
            ->mapWithKeys(fn (LineActivity $lineActivity): array => ["{$lineActivity->line_id}|{$lineActivity->activity_id}" => true]);

        $now = now();
        $errors = [];
        $codesInFile = [];
        $positionsToCreate = [];

        foreach ($rows as $index => $row) {
            $lineNumber = $index + 2;
            $rowErrors = [];

            $code = trim((string) ($row['codigo'] ?? ''));
            $activity = mb_strtoupper(trim((string) ($row['actividad'] ?? '')));
            $lineCode = trim((string) ($row['linea'] ?? ''));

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

            $activityId = $activityIdsByName->get($activity);

            if ($activity === '') {
                $rowErrors[] = "Línea {$lineNumber}: el campo 'actividad' es obligatorio";
            } elseif (! $activityId) {
                $rowErrors[] = "Línea {$lineNumber}: la actividad '{$activity}' no existe";
            }

            $lineId = $lineIdsByCode->get($lineCode);

            if ($lineCode === '') {
                $rowErrors[] = "Línea {$lineNumber}: el campo 'linea' es obligatorio";
            } elseif (! $lineId) {
                $rowErrors[] = "Línea {$lineNumber}: la línea con código '{$lineCode}' no existe";
            }

            if ($lineId && $activityId && ! $assignedLineActivities->has("{$lineId}|{$activityId}")) {
                $rowErrors[] = "Línea {$lineNumber}: la actividad '{$activity}' no está asignada a la línea '{$lineCode}'";
            }

            if (! empty($rowErrors)) {
                array_push($errors, ...$rowErrors);

                continue;
            }

            $positionsToCreate[] = [
                'code' => $code,
                'activity_id' => $activityId,
                'line_id' => $lineId,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (! empty($errors)) {
            throw new BadRequestError(implode(PHP_EOL, $errors));
        }

        DB::transaction(function () use ($positionsToCreate) {
            Position::insert($positionsToCreate);
        });

        return ['created' => count($positionsToCreate)];
    }
}
