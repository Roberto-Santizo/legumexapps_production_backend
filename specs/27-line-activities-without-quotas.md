# SPEC 27 — Actividades y posiciones por línea, sin cupos

> **Estado:** Aprobado
> **Depende de:** SPEC 14, SPEC 16, SPEC 17, SPEC 20 (la revierte)
> **Fecha:** 2026-12-21
> **Objetivo:** Devolver actividades y posiciones de `LineSku` a `Line` (lógica previa a SPEC 20) y quitar los cupos: una actividad de línea es solo la relación línea–actividad, sin `quantity`, y confirmar personal ya no valida cantidades.

---

## Por qué existe esta spec

SPEC 20 llevó cupos (`line_sku_activities`) y posiciones a cada `LineSku`. En la operación se decidió volver a la configuración por línea y dejar de controlar cupos: al confirmar personal solo importa qué actividad hace cada empleado, no cuántos hay por actividad.

La lógica por `LineSku` se conserva en la rama `line-sku-activities` (creada desde `main` en `db53681`). `main` vuelve a la lógica por línea.

Decisiones del usuario:

- Actividades **y** posiciones vuelven a `Line`.
- Se elimina la columna `quantity`; no hay cupos.
- Sin migración de datos: se dejan solo las migraciones necesarias, se ajustan los seeders y se corre `php artisan migrate:fresh --seed`.

---

## Alcance

**Dentro:**

- Migraciones: eliminar `2026_11_27_161912_move_line_activities_and_positions_to_line_skus.php`; quitar `quantity` de `2026_11_12_215508_create_line_activities_table.php`.
- Modelo `LineActivity` (tabla `line_activities`) en lugar de `LineSkuActivity`.
- Feature `LineSkuActivities` renombrada a `LineActivities`, sin endpoint de actualización.
- `Positions`: `line_id` en lugar de `line_sku_id` (Requests, Service, Resource, filtros, Excel, factory).
- `Activities`: filtro `?line_id=` y regla de borrado contra `line_activities`.
- `WeeklyPlanTaskEmployees`: `line_activity_id`, posiciones y actividades de la línea de la tarea, **sin validación de cupos**.
- `lastEmployeesConfiguration` por código de línea.
- `LineResource` recupera `activities` y `positions`; `LineSkuResource` los pierde. Conteos derivados (`WeeklyPlanTaskResource`, `LineDependencyResource`) vuelven a la línea.
- Seeders: `CatalogSeeder`, JSON `line_activities.json` y `positions.json`, `OperationSeeder`.
- Documentación: `public/openapi.yaml` y **un solo** archivo nuevo `references/line-activities-without-quotas.md` con todo el cambio de lógica. Los demás `references/*.md` no se tocan.

**Fuera de alcance:**

- Migración de datos de producción (se hace `migrate:fresh --seed`).
- Validar que la actividad enviada en `confirmEmployees` sea de la línea de la tarea (se quitó para líneas comodín en `d04bfc5`; se mantiene así).
- Cambios en `availableEmployees`.
- Volver `positions.activity_id` o `line_activity_id` NOT NULL.
- Tests automatizados.

---

## Modelo de datos

### Migraciones

- **Eliminar** `database/migrations/2026_11_27_161912_move_line_activities_and_positions_to_line_skus.php`. Con eso `positions` vuelve a `line_id` + `unique(code)` y `weekly_plan_task_employees` a `line_activity_id` (migraciones de SPEC 16/17, sin tocar).
- **Editar** `2026_11_12_215508_create_line_activities_table.php`: quitar `$table->unsignedInteger('quantity');`.

Esquema final:

```php
Schema::create('line_activities', function (Blueprint $table) {
    $table->id();
    $table->foreignId('line_id')->constrained()->cascadeOnDelete();
    $table->foreignId('activity_id')->constrained();
    $table->timestamps();

    $table->unique(['line_id', 'activity_id']);
});
```

| Tabla / columna | Significado |
| --------------- | ----------- |
| `line_activities` | Actividad habilitada en la línea. Sin cantidad. |
| `positions.line_id` | Línea del puesto. `unique(code)` global (migración original). |
| `weekly_plan_task_employees.line_activity_id` | Actividad de línea que realiza el empleado. Nullable. |

### Modelos

- `App\Models\LineActivity` (reemplaza `LineSkuActivity`): fillable `line_id`, `activity_id`; relaciones `line()`, `activity()`, `taskEmployees()` (`hasMany(WeeklyPlanTaskEmployee::class)`). Sin casts.
- `Line`: `lineActivities()` → `hasMany(LineActivity::class)`, `positions()` → `hasMany(Position::class)`.
- `LineSku`: se eliminan `lineSkuActivities()` y `positions()`.
- `Position`: fillable `code`, `activity_id`, `line_id`, `status`; `line()` reemplaza `lineSku()`.
- `Activity`: `lineActivities()` reemplaza `lineSkuActivities()`.
- `WeeklyPlanTaskEmployee`: fillable `line_activity_id`; `lineActivity()` reemplaza `lineSkuActivity()`.
- `PositionFactory`: `line_id`.

### Feature `LineActivities`

| Antes | Después |
| ----- | ------- |
| `app/Interfaces/LineSkuActivities/LineSkuActivitiesServiceInterface.php` | `app/Interfaces/LineActivities/LineActivitiesServiceInterface.php` |
| `app/Services/LineSkuActivities/LineSkuActivitiesService.php` | `app/Services/LineActivities/LineActivitiesService.php` |
| `app/Providers/LineSkuActivities/LineSkuActivitiesProvider.php` | `app/Providers/LineActivities/LineActivitiesProvider.php` (`bootstrap/providers.php`) |
| `app/Http/Requests/LineSkuActivities/CreateLineSkuActivityRequest.php` | `app/Http/Requests/LineActivities/CreateLineActivityRequest.php` |
| `app/Http/Requests/LineSkuActivities/UpdateLineSkuActivityRequest.php` | **Se elimina** |
| `app/Http/Resources/LineSkuActivities/LineSkuActivityResource.php` | `app/Http/Resources/LineActivities/LineActivityResource.php` |
| `app/Http/Controllers/LineSkuActivitiesController.php` | `app/Http/Controllers/LineActivitiesController.php` |

Interface: `getLineActivities(string $lineCode)`, `createLineActivity(string $lineCode, array $data)`, `getLineActivityById(string $id)`, `deleteLineActivityById(string $id)`.

Endpoints en `routes/lines.php`, grupo `// FUNCTIONALITYS` (junto a `fields`):

| Método | Ruta | Body | Permiso | Respuesta |
| ------ | ---- | ---- | ------- | --------- |
| `GET` | `/lines/{code}/activities` | — | `lines.view` | 200, `LineActivityResource::collection`, orden por `activities.name` |
| `POST` | `/lines/{code}/activities` | `activity_id` | `lines.manage` | 201, `LineActivityResource` |
| `DELETE` | `/line-activities/{id}` | — | `lines.manage` | 200, `data: null` |

Se eliminan de `routes/skus.php`: `GET|POST /performances/{id}/activities`, `PATCH|DELETE /line-sku-activities/{id}`. No hay `PATCH /line-activities/{id}`.

Request `CreateLineActivityRequest`: `activity_id` required|integer|exists:activities,id (mensajes de SPEC 14). Sin `quantity`.

Reglas del Service (inyecta `LinesServiceInterface` y `ActivitiesServiceInterface`):

- Línea inexistente → `NotFoundError('La línea no existe')` (reutiliza el lookup por código de `LinesServiceInterface`).
- Actividad ya asignada → `BadRequestError('La actividad ya está asignada a la línea')`.
- `getLineActivityById` inexistente → `NotFoundError('La actividad de la línea no existe')`.
- `deleteLineActivityById`: con personal asignado (`withTrashed`) → `BadRequestError('No se puede quitar una actividad con personal asignado')`; con posiciones de esa línea y actividad → `BadRequestError('No se puede quitar una actividad con posiciones asignadas')`.

Mensajes de éxito: `Actividades de la Línea Obtenidas Correctamente`, `Actividad Asignada Correctamente`, `Actividad Quitada de la Línea Correctamente`.

`LineActivityResource`:

```php
[
    'id' => $this->id,
    'line_id' => $this->line_id,
    'activity_id' => $this->activity_id,
    'activity' => $this->activity->name,
    'unit' => $this->activity->unit,
]
```

### `Activities`

- `GET /activities?line_id=N`: `whereHas('lineActivities', line_id = N)`. Reemplaza `?line_sku_id=`.
- `deleteActivityById`: `lineActivities()->exists()` → `BadRequestError('No se puede eliminar una actividad asignada a líneas')`.

### `Positions`

Requests (`Create`/`Update`):

```text
line_id   integer   required|integer|exists:lines,id
code      string    required|max:255|unique:positions,code   (Update: ->ignore({id}))
```

Mensajes: `La línea es requerida.`, `La línea debe ser un número entero.`, `La línea no existe.`, `El código ya existe.`

Regla del Service: la actividad debe estar en `line_activities` de la línea → `BadRequestError("La actividad 'X' no está asignada a la línea 'L'")`.

`GET /positions`: `with(['line', 'activity'])`; filtros `code`, `activity`, `lineCode` (`line.code =`), `line` (`line.name LIKE`), `line_id` (igualdad). Se quitan `sku` y `line_sku_id`.

`PositionResource`: `id`, `code`, `activity_id`, `activity`, `unit`, `line_id`, `line` (nombre), `status`. Sin `line_sku_id` ni `sku`.

`POST /positions/uploadFile` — encabezados `codigo`, `actividad`, `linea` (sin `sku`). Consultas fijas: `Line::pluck('id','code')`, `Activity::pluck('id','name')`, set `"{line_id}|{activity_id}"` de `line_activities`, set de `positions.code`. Errores por línea: los de `codigo`, `actividad`, `linea`, más `el código 'C' ya existe`, `el código 'C' está repetido en el archivo`, `la actividad 'A' no está asignada a la línea 'L'`. Insert con `line_id`. Plantilla `templates/` correspondiente sin columna `sku`.

### `WeeklyPlanTaskEmployees`

Renombre `line_sku_activity_id` → `line_activity_id` en `ConfirmWeeklyPlanTaskEmployeesRequest`, `UpdateWeeklyPlanTaskEmployeeActivityRequest`, `WeeklyPlanTaskEmployeeResource` (`activity`/`unit` desde `lineActivity.activity`), `ConfirmWeeklyPlanTaskEmployeeResource` / `LastEmployeesConfigurationResource`.

La línea de la tarea es `$task->performance->line` (`getTaskLine`).

`confirmEmployees`:

- Posiciones: `Position::where('line_id', $line->id)->whereIn('code', $codes)`.
- Actividades: `LineActivity::whereIn('id', …)`.
- Línea comodín: primera posición de `$line->positions()`; sin posiciones → `BadRequestError('La línea debería de tener por lo menos una posición')`.
- Errores por empleado: posición inexistente (no comodín), `La actividad de la línea 'N' no existe`.
- **Se elimina** la validación de cupos (`getAssignedCounts`, `collectQuotaErrors`).

`confirmEmployeesByPosition`:

- Posiciones `with('activity')` de la línea; actividades `LineActivity::where('line_id', $line->id)->whereIn('activity_id', …)`.
- Errores: posición inexistente, posición sin actividad, `La actividad 'X' de la posición 'Y' no está asignada a la línea de la tarea`.
- **Sin** validación de cupos.

`updateEmployeeActivity`:

- `LineActivitiesServiceInterface::getLineActivityById` (404 `La actividad de la línea no existe`).
- `line_id` distinto al de la línea de la tarea → `BadRequestError("La actividad 'X' no pertenece a la línea de la tarea")`.
- **Sin** validación de cupo.

`getLastEmployeesConfiguration(string $lineCode)`:

- Ruta `GET /weekly-plan-tasks/lines/{code}/lastEmployeesConfiguration` (permiso `weekly-plan-tasks.view`). Se elimina `/weekly-plan-tasks/performances/{id}/lastEmployeesConfiguration`.
- Línea inexistente → 404 `La línea no existe`. Última tarea finalizada cuyo `performance.line_id` es la línea; sin tarea → `NotFoundError('La línea no tiene tareas finalizadas')`.

Eager loading `with(['catalogPosition.activity', 'lineActivity.activity'])` en `WeeklyPlanTaskEmployeesService::getTaskEmployees` y `WeeklyPlanTaskAssistantService::getTaskEmployees`.

### `Lines`, `LineSkus` y conteos derivados

- `LineResource`: `activities` = cantidad de actividades asignadas (`lineActivities_count`), `positions` = conteo de posiciones. `LinesService` usa `withCount(['lineActivities', 'positions'])`.
- `LineSkuResource` y `LineSkusService`: se quitan `activities`, `positions`, `withSum` y `withCount`.
- `WeeklyPlanTaskResource.positions` → `performance.line.positions` (eager load `performance.line.positions` en `WeeklyPlanTasksService`).
- `LineDependencyResource.positions` → conteo de posiciones de `dependantLine` (`withCount('positions')` en `LineDependenciesService`).

### Seeders

- `CatalogSeeder::TABLES`: `line_activities` en lugar de `line_sku_activities`.
- `data/catalog/line_activities.json`: generado desde el `line_sku_activities.json` actual, pares únicos (`line_id`, `activity_id`) resueltos vía `line_stock_keeping_units.json`, sin `quantity` → 24 filas. Se elimina `line_sku_activities.json`.
- `data/catalog/positions.json`: generado desde el actual, `line_sku_id` → `line_id`, una fila por `code` → 17 filas (verificado: ningún código cambia de línea, actividad ni estado entre SKUs).
- `OperationSeeder`: `lineSkus()` deja de cargar/ordenar por actividades del `LineSku`; `assignCrew` asigna un empleado por cada posición de la línea con `line_activity_id` = actividad de línea de la posición. Línea sin posiciones → cuadrilla de 6–10 sin asignar (igual que hoy). Comodín → `position_id` = primera posición de la línea.

---

## Plan de implementación

Todos los pasos van juntos; el esquema cambia en el paso 1.

1. **Migraciones.** Eliminar la de SPEC 20; quitar `quantity` de `create_line_activities_table`. Verificación: `php artisan migrate:fresh` sin error; `database-schema` muestra `line_activities` sin `quantity`, `positions.line_id`, `weekly_plan_task_employees.line_activity_id`, y no `line_sku_activities`.
2. **Modelos y factory.** `php artisan make:model LineActivity --no-interaction`; eliminar `LineSkuActivity`.
3. **Feature `LineActivities`.** Renombres, Provider, rutas en `routes/lines.php`, eliminar las de `routes/skus.php`. Verificación: `php artisan route:list --path=activities`.
4. **`Activities`.**
5. **`Positions`** (incluye Excel y plantilla).
6. **`WeeklyPlanTaskEmployees`** sin cupos + ruta `lastEmployeesConfiguration` + `WeeklyPlanTaskAssistantService`.
7. **`Lines` / `LineSkus` / conteos derivados.**
8. **Seeders** + `php artisan migrate:fresh --seed`.
9. **Documentación.** `public/openapi.yaml` + un único `references/line-activities-without-quotas.md` para frontend, con:
   - Resumen del cambio (por `LineSku` → por línea, sin cupos) y referencia a la rama `line-sku-activities`.
   - Tabla de endpoints eliminados / nuevos / modificados, con permisos.
   - Bodies y respuestas antes/después (`line_sku_activity_id` → `line_activity_id`, `line_sku_id` → `line_id`, sin `quantity`).
   - Reglas y mensajes de error de actividades de línea, posiciones (CRUD y Excel sin columna `sku`) y confirmación de personal (sin cupos).
   - Filtros de listados cambiados (`/activities?line_id=`, `/positions` sin `sku`/`line_sku_id`).
   - Campos de `GET /lines` y `GET /performances` que cambian.
   - Pasos de despliegue (`migrate:fresh --seed`, desplegar junto con frontend).
10. `vendor/bin/pint --dirty --format agent`.

---

## Criterios de aceptación

- [ ] `php artisan migrate:fresh --seed` termina sin error.
- [ ] `line_activities` existe sin `quantity`; `line_sku_activities` no existe; `positions` tiene `line_id` y `unique(code)`; `weekly_plan_task_employees` tiene `line_activity_id`.
- [ ] Tras el seed: 24 `line_activities`, 17 `positions`, tareas con personal y `line_activity_id` no nulo donde la línea tiene posiciones.
- [ ] `grep -rn "LineSkuActivit\|line_sku_activit\|lineSkuActivit\|collectQuotaErrors\|getAssignedCounts" app routes database` sin coincidencias.
- [ ] `GET /lines/{code}/activities` devuelve las actividades de la línea sin `quantity`; `GET /performances/{id}/activities` → 404 de ruta.
- [ ] `POST /lines/{code}/activities` con actividad ya asignada → 400; línea inexistente → 404.
- [ ] `PATCH /line-activities/{id}` no existe.
- [ ] `DELETE /line-activities/{id}` con personal o posiciones → 400; sin referencias → 200.
- [ ] `GET /activities?line_id=N` filtra por línea.
- [ ] `POST /positions` con `line_id` y actividad asignada a la línea → 201; actividad no asignada → 400; código repetido → 422 `El código ya existe.`
- [ ] `POST /positions/uploadFile` con columnas `codigo`, `actividad`, `linea` crea posiciones con `line_id`; errores acumulados en un único 400.
- [ ] `POST /weekly-plan-tasks/{id}/confirmEmployees` con N empleados en la misma actividad (más que cualquier cupo anterior) → 201.
- [ ] `confirmEmployees` sin `line_activity_id` → 422 `La actividad del empleado es requerida`; con id inexistente → 400.
- [ ] `confirmEmployeesByPosition` con actividad de posición no asignada a la línea → 400; sin límite de cantidad.
- [ ] `PATCH /weekly-plan-task-employees/{id}` con actividad de otra línea → 400; de la misma → 200 sin importar cuántos tengan esa actividad.
- [ ] `GET /weekly-plan-tasks/lines/{code}/lastEmployeesConfiguration` devuelve `line_activity_id`; sin tareas finalizadas → 404.
- [ ] `GET /weekly-plan-tasks/{id}/employees` y la tool `GetWeeklyPlanTaskEmployees` devuelven `line_activity_id`, `activity`, `unit` sin N+1.
- [ ] `GET /lines` devuelve `activities` y `positions`; `GET /performances` no.
- [ ] `openapi.yaml` refleja el cambio.
- [ ] Existe un único `references/line-activities-without-quotas.md` con toda la información del cambio; ningún otro `references/*.md` fue modificado.
- [ ] `vendor/bin/pint --dirty --format agent` sin cambios pendientes.

---

## Decisiones

- **Sí:** actividades y posiciones por línea. Pedido del usuario.
- **Sí:** eliminar `quantity`. Pedido del usuario: solo actividades, sin cupos.
- **Sí:** eliminar `PATCH /line-activities/{id}`: solo actualizaba `quantity`.
- **Sí:** editar/eliminar migraciones y `migrate:fresh --seed` en lugar de migración hacia adelante. Pedido del usuario.
- **Sí:** seeders desde el JSON actual (colapsado), no desde el JSON previo a SPEC 20 (54 posiciones): el actual es la configuración más reciente. *Confirmar al aprobar.*
- **Sí:** mantener nombres de ruta previos a SPEC 20 (`/lines/{code}/activities`, `/line-activities/{id}`, `/weekly-plan-tasks/lines/{code}/lastEmployeesConfiguration`), ahora con middleware de permisos `lines.*` / `weekly-plan-tasks.view`.
- **Sí:** `LineResource.activities` pasa a ser conteo de actividades (antes suma de cupos).
- **No:** validar en `confirmEmployees` que la actividad sea de la línea (paridad con `d04bfc5`, comodines).
- **Sí:** conservar lógica por `LineSku` en rama `line-sku-activities`.

---

## Riesgos

| Riesgo | Mitigación |
| ------ | ---------- |
| `migrate:fresh` borra toda la BD donde se ejecute. | Solo en entornos donde el usuario lo decida; respaldo antes en producción. |
| Editar migraciones ya ejecutadas en otro entorno deja ese entorno inconsistente. | Ese entorno también corre `migrate:fresh --seed`. |
| El frontend usa `line_sku_activity_id`, `/performances/{id}/activities` y `quantity`. | Desplegar junto con el frontend. |
| Rama `line-sku-activities` diverge de `main`. | Aceptado: queda como referencia de la lógica por `LineSku`. |
