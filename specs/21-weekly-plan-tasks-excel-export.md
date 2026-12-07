# SPEC 21 — Exportar a Excel las tareas de un plan semanal

> **Estado:** Implementado
> **Depende de:** —
> **Fecha:** 2026-12-07
> **Rama:** se implementa en la rama actual (`patch/excel-reports`); `/spec-impl` no debe crear ni cambiar de rama.
> **Objetivo:** Exponer `GET /weekly-plans/{id}/exportTasks`, que descarga un `.xlsx` con una fila por cada `WeeklyPlanTask` del `WeeklyPlan` indicado.

---

## Por qué existe esta spec

Hoy las tareas de un plan solo se consultan por JSON (`GET /weekly-plan-tasks`, `tasksForCalendar`). Producción necesita el plan completo en Excel para revisarlo y compartirlo fuera del sistema.

El archivo reusa los datos que ya expone `WeeklyPlanTaskResource` (línea, SKU, cliente, cajas, tarimas, libras), menos los campos internos, de tiempos y las libras de desecho, y agrega quién creó la tarea (`created_by`).

Flujo del usuario:

1. En el frontend, el usuario abre un plan semanal y pulsa "Exportar".
2. El frontend llama `GET /weekly-plans/{id}/exportTasks` con el JWT.
3. El navegador descarga `Planificación Semanal {week}-{year}.xlsx`.

---

## Alcance

**Dentro:**

- Ruta `GET /weekly-plans/{id}/exportTasks` en `routes/weeklyplans.php`, grupo `// FUNCTIONALITYS`, permiso `weekly-plans.view`.
- `WeeklyPlansServiceInterface` / `WeeklyPlansService::getWeeklyPlanTasksForExport`.
- Relación `WeeklyPlanTask::createdBy()` (`belongsTo User`, FK `created_by`).
- Clase `App\Exports\WeeklyPlanTasksExport` (`maatwebsite/excel`, carpeta nueva `app/Exports/`).
- `WeeklyPlansController::exportTasks`.
- `config/cors.php`: agregar `Content-Disposition` a `exposed_headers`.
- Documentación en `public/openapi.yaml`.

**Fuera de alcance:**

- Filtros (status, línea, fecha). Se exportan todas las tareas del plan.
- Hojas extra con empleados, tomas (`pallet`/`lot`/`product`), tiempos muertos u observaciones.
- Exportación en CSV o guardado en S3.
- Exportar borradores (`DraftWeeklyPlan`).
- Importar el archivo de vuelta.
- Tests automatizados. El repositorio sigue sin carpeta `tests/`.

---

## Modelo de datos

No hay migraciones ni tablas nuevas. Solo se agrega una relación.

### `App\Models\WeeklyPlanTask`

```php
public function createdBy()
{
    return $this->belongsTo(User::class, 'created_by');
}
```

### Endpoint

```text
GET /weekly-plans/{id}/exportTasks
Middleware: jwt.auth, permission:weekly-plans.view
```

| Caso | Respuesta |
| ---- | --------- |
| Plan existe (con o sin tareas) | 200, binario `.xlsx`, `Content-Disposition: attachment; filename="Planificación Semanal {week}-{year}.xlsx"` |
| Plan no existe | 404 JSON vía `ResponseHandler::error` (`NotFoundError` existente de `getWeeklyPlanById`) |
| Sin JWT / sin permiso | 401 / 403 de los middlewares |
| Cualquier otro error | 500 JSON vía `ResponseHandler::error` |

Un plan sin tareas devuelve un archivo con solo la fila de encabezados.

### `WeeklyPlansService::getWeeklyPlanTasksForExport(string $id): array`

Devuelve datos crudos, sin formato:

```php
[
    'plan'  => WeeklyPlan,                         // para week/year del nombre de archivo
    'tasks' => Collection<int, WeeklyPlanTask>,    // ordenadas
]
```

- Reusa `getWeeklyPlanById($id)` (404 si no existe).
- Todas las tareas del plan, cualquier `status`, incluidas las que no tienen `operation_date`.
- Eager loading: `performance.sku.client`, `performance.line`, `createdBy`.
- `withSum`: `performanceRecords as performance_records_sum_net_weight` (`net_weight`), `lotRecords` (`trimmed_lbs`), `productRecords` (`trimmed_lbs`). Mismos alias que usa `WeeklyPlanTaskResource`.
- Orden: `operation_date` ascendente con las tareas sin fecha al final; luego `performance.line.name`; luego `id`. El orden por nombre de línea se aplica sobre la colección ya cargada (`sortBy` multi-criterio), sin join.

### `App\Exports\WeeklyPlanTasksExport`

Implementa `FromCollection`, `WithHeadings`, `WithMapping`, `WithColumnFormatting`, `WithStyles`, `ShouldAutoSize`. Recibe la colección de tareas por constructor. Todo el formateo de salida vive aquí (equivalente a un Resource).

Columnas, en este orden:

| Col | Encabezado | Origen | Tipo de celda |
| --- | ---------- | ------ | ------------- |
| A | FECHA DE OPERACIÓN | `operation_date` | Fecha Excel, formato `dd-mm-yyyy`; texto `SIN PROGRAMACIÓN` si es `null` |
| B | LÍNEA | `performance.line.name` | Texto |
| C | CÓDIGO DE LÍNEA | `performance.line.code` | Texto |
| D | SKU | `performance.sku.code` | Texto |
| E | DESCRIPCIÓN | `performance.sku.product_name` | Texto |
| F | CLIENTE | `performance.sku.client.name` | Texto |
| G | CAJAS PLANIFICADAS | `boxes` | Número entero |
| H | CAJAS PRODUCIDAS | `produced_boxes` | Número entero |
| I | TARIMAS PLANIFICADAS | `pallets` | Número `0.00` |
| J | TARIMAS PRODUCIDAS | `produced_pallets` | Número `0.00` |
| K | HORAS | `hours` | Número `0.00` |
| L | LIBRAS PLANIFICADAS | `boxes × performance.sku.presentation` (0 si `presentation` es `null`) | Número `0.00` |
| M | LIBRAS REGISTRADAS | Σ `net_weight` + Σ lot `trimmed_lbs` + Σ product `trimmed_lbs` | Número `0.00` |
| N | LIBRAS PESADAS | `weighed_pounds` | Número `0.00` |
| O | DESTINO | `destination` | Texto |
| P | ESTADO | `WeeklyPlanTask::STATUS_LABELS[status]` | Texto |
| Q | CREADO POR | `createdBy.name` | Texto |

Reglas:

- Un valor `null` (salvo la fecha) queda como celda vacía, nunca `0`.
- Las fórmulas de L y M son las mismas de `WeeklyPlanTaskResource` (`planned_pounds`, `recorded_pounds`). Se escriben como valores, sin fórmulas de Excel.
- Encabezados en negrita (fila 1). Columnas autoajustadas.
- No se exportan: `id`, `waste_pounds`, `timeout_hours`, `start_date`, `end_date`, `open_timeout_id`, `weekly_plan_id`, `line_sku_id`, `status` numérico, `positions`, `operation_date_string`.

### `WeeklyPlansController::exportTasks`

```php
public function exportTasks(string $id, WeeklyPlansServiceInterface $service)
{
    try {
        $data = $service->getWeeklyPlanTasksForExport($id);
        $plan = $data['plan'];

        return Excel::download(
            new WeeklyPlanTasksExport($data['tasks']),
            "Planificación Semanal {$plan->week}-{$plan->year}.xlsx"
        );
    } catch (\Throwable $th) {
        return ResponseHandler::error($th);
    }
}
```

Excepción documentada a la convención: la respuesta exitosa es el binario, no `ResponseHandler::success`.

### `config/cors.php`

```php
'exposed_headers' => ['X-Conversation-Id', 'Content-Disposition'],
```

Permite al frontend leer el nombre del archivo.

---

## Plan de implementación

Cada paso deja el sistema funcional y es commiteable por separado.

1. **Relación `createdBy`.** Agregar en `WeeklyPlanTask`. Verificación: `php artisan tinker --execute 'App\Models\WeeklyPlanTask::with("createdBy")->first()?->createdBy;'` sin error.
2. **Service.** `getWeeklyPlanTasksForExport` en Interface y Service (`#[Override]`), con eager loading, `withSum` y orden. Verificación en tinker: devuelve `plan` y `tasks` ordenadas; id inexistente lanza `NotFoundError`.
3. **Export.** Crear `app/Exports/WeeklyPlanTasksExport.php` con las 17 columnas y formatos.
4. **Controller y ruta.** `exportTasks` en `WeeklyPlansController`; ruta en `routes/weeklyplans.php` (grupo `// FUNCTIONALITYS`). Verificación: `php artisan route:list --path=weekly-plans` muestra `GET weekly-plans/{id}/exportTasks`.
5. **CORS.** Agregar `Content-Disposition` a `exposed_headers`.
6. **Documentación.** `public/openapi.yaml`: path `/weekly-plans/{id}/exportTasks`, respuesta 200 `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet` (binary), 404.
7. `vendor/bin/pint --dirty --format agent`.

---

## Criterios de aceptación

- [X] `GET /weekly-plans/{id}/exportTasks` con un plan existente responde 200 con `Content-Type` `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`.
- [X] El `Content-Disposition` trae `Planificación Semanal {week}-{year}.xlsx` con la semana y año del plan.
- [X] El archivo abre en Excel con una hoja, encabezados A–Q en el orden de esta spec, en negrita.
- [X] El número de filas de datos es igual a `WeeklyPlanTask::where('weekly_plan_id', $id)->count()`, incluidas tareas sin `operation_date` y de cualquier `status`.
- [X] Ninguna fila trae tareas de otro plan.
- [X] La columna A es fecha real de Excel (`dd-mm-yyyy`); las tareas sin fecha muestran `SIN PROGRAMACIÓN` y aparecen al final.
- [X] Las filas están ordenadas por fecha, luego nombre de línea, luego id.
- [X] Las columnas G–N son numéricas (se pueden sumar en Excel); los `null` quedan vacíos.
- [X] Para una tarea cualquiera, L y M coinciden con `planned_pounds` y `recorded_pounds` de `GET /weekly-plan-tasks/{id}`.
- [X] P muestra la etiqueta de `STATUS_LABELS`; Q muestra `users.name` del creador o vacío si `created_by` es `null`.
- [X] El archivo no contiene id de tarea, libras de desecho, horas de timeout, inicio ni fin.
- [X] Plan sin tareas → 200 con solo la fila de encabezados.
- [X] Plan inexistente → 404 JSON con el mensaje de `getWeeklyPlanById`.
- [X] Sin JWT → 401; usuario sin `weekly-plans.view` → 403.
- [X] El número de consultas no crece con la cantidad de tareas (sin N+1).
- [X] Desde el frontend (otro origen), `response.headers.get('Content-Disposition')` es legible.
- [X] `public/openapi.yaml` documenta el endpoint.
- [X] `vendor/bin/pint --dirty --format agent` no reporta cambios pendientes.

---

## Decisiones

- **Sí:** `.xlsx` con descarga directa (`Excel::download`). Elegido por el usuario; `maatwebsite/excel` ya está instalado.
- **No:** guardar en S3 y devolver URL. Requiere tabla/limpieza de archivos sin necesidad.
- **No:** CSV. Pierde tipos de celda y formato.
- **Sí:** columnas de `WeeklyPlanTaskResource` sin `id`, libras de desecho, horas de timeout, inicio ni fin, más CREADO POR. Elegido por el usuario.
- **Sí:** CREADO POR = `users.name` vía relación nueva `createdBy()`. Elegido por el usuario.
- **Sí:** ruta `GET /weekly-plans/{id}/exportTasks` con permiso `weekly-plans.view`. Elegido por el usuario: el recurso exportado es el plan.
- **No:** `GET /weekly-plan-tasks/export?weekly_plan_id=`.
- **Sí:** sin filtros; todas las tareas de cualquier status. Elegido por el usuario.
- **Sí:** plan sin tareas → archivo solo con encabezados, no error.
- **Sí:** nombre `Planificación Semanal {week}-{year}.xlsx`. Elegido por el usuario.
- **Sí:** celdas tipadas (fecha Excel, números, encabezados en negrita, autoajuste). Elegido por el usuario.
- **Sí:** orden fecha → línea → id, sin fecha al final. Mismo criterio que SPEC 18.
- **Sí:** el formateo vive en la clase Export, el Service devuelve modelos crudos. Respeta la regla "formateo en Resources, no en Services".
- **Sí:** recalcular `planned_pounds` / `recorded_pounds` en el Export en lugar de llamar a `WeeklyPlanTaskResource`. El Resource carga `positions` y `openTimeout`, que el Excel no usa.
- **Sí:** carpeta nueva `app/Exports/`, convención estándar de `maatwebsite/excel` (par de `app/Imports/`).
- **Sí:** exponer `Content-Disposition` en CORS para que el frontend lea el nombre.
- **No:** tests automatizados. Elegido por el usuario; verificación manual, consistente con specs anteriores.

---

## Riesgos

| Riesgo | Mitigación |
| ------ | ---------- |
| El nombre con tilde y espacios (`Planificación Semanal`) se ve mal en algunos clientes. | Laravel/Symfony envían `filename` ASCII de respaldo y `filename*=UTF-8''…`. Verificar en el navegador del frontend. |
| Las fórmulas de libras se duplican entre `WeeklyPlanTaskResource` y el Export y pueden divergir. | Criterio de aceptación que compara ambas salidas. Si cambian, actualizar las dos. |
| Si el frontend llama el endpoint con `responseType: 'json'`, el binario se corrompe. | El frontend debe pedir `blob`; los errores (404/500) llegan como JSON y deben leerse desde el blob. |
| Planes con muchas tareas cargan todo en memoria. | Un plan semanal tiene decenas a pocos cientos de tareas; aceptable. `FromQuery`/chunking queda fuera. |

---

## Lo que **no** está en esta spec

- Filtros por status, línea o fecha.
- Hojas con empleados, tomas, tiempos muertos u observaciones.
- Export de borradores de plan.
- Generación en cola o almacenamiento en S3.
- Tests automatizados.
