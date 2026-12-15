# SPEC 26 — Captura por GRN en líneas `product`

> **Estado:** Aprobado
> **Depende de:** SPEC 08, SPEC 11, SPEC 23, SPEC 25
> **Fecha:** 2026-12-11
> **Objetivo:** Agrupar los registros de producto bajo un registro GRN (fecha, peso de ingreso, MP aplicada, saldo) en el que cada producto es una materia prima recortada del catálogo (`raw_materials.is_trimmed = true`), y exponer el resumen de producción por materia prima.

---

## Por qué existe esta spec

En la SPEC 11 cada `WeeklyPlanTaskProductRecord` es una fila suelta con `raw_material` en texto libre y sus propias libras de materia prima. En planta el flujo real es por GRN: entra un GRN con un peso, se aplica MP y de esa MP salen una o varias materias primas recortadas (brócoli natural, partido, crown, contratista, etc.):

| No. | Fecha de ingreso | GRN | Peso ingreso | MP aplicada | Hora inicio | Brócoli natural `BRO-SM/3060N` | … | Rechazo | % Recuperación | % Rechazo | Saldo |
|:---:|:---:|:---:|---:|---:|---:|---:|---|---:|---:|---:|:---:|
| 1 | 10/05/2026 | 80592 | 7979 | 7979 | 07:00 | 4287 | | 542.00 | 53.73 | 6.79 | - |

- Cada fila es un **GRN** (`WeeklyPlanTaskGrnRecord`, modelo nuevo y "superior").
- Cada columna de materia prima con valor es un **producto** (`WeeklyPlanTaskProductRecord`) del GRN, con sus libras recortadas, rechazo, empacado y porcentajes.
- Los porcentajes de cada producto se calculan contra la **MP aplicada del GRN** (4287 / 7979 = 53.73 %).

Y al final, el **Resumen de producción línea** agrupa por materia prima:

| Materia prima | MP | Libras recortadas | % Recuperación | Rechazo | % Rechazo | Empacado | % Recuperación |
|---|---:|---:|---:|---:|---:|---:|---:|
| BROCOLI NATURAL | 18436.50 | 9,659 | 52.39% | 1432.00 | 7.77% | 9216.00 | 95.41% |

---

## Alcance

**Dentro:**

- Tabla y modelo nuevos `weekly_plan_task_grn_records` / `WeeklyPlanTaskGrnRecord`.
- Rediseño de `weekly_plan_task_product_records`: pasa a ser hijo del GRN, con `raw_material_id` (FK a `raw_materials`). Se borran los registros existentes.
- Campos dinámicos por línea (SPEC 08) en ambos niveles. El nivel de cada campo se decide por **key fija en código**: las keys de `WeeklyPlanTaskGrnRecord::SYSTEM_KEYS` son del GRN; cualquier otra (incluidos campos custom) es del producto.
- Cambios en `capture_fields` de la familia `product`: altas `entry_date`, `grn`, `intake_lbs`, `applied_raw_lbs`, `grn_balance` y `raw_material_id`; bajas `raw_material`, `raw_lbs`, `classified_lbs`; `depends_on` de los porcentajes pasa a `applied_raw_lbs`.
- Feature nueva `WeeklyPlanTaskGrnRecords`: CRUD del GRN (sin productos en el body). El GRN se crea primero y los productos se agregan después.
- Rediseño de la feature `WeeklyPlanTaskProductRecords`: CRUD de productos ligados a un GRN (`weekly_plan_task_grn_record_id`). Cada escritura recalcula los agregados del GRN.
- `GET /weekly-plan-tasks/{id}/productSummary`: fila TOTAL de GRNs + resumen por materia prima.
- `ProductCalculator` reescrito y `ProductSummaryCalculator` nuevo.
- `GET /lines/{code}/fields`: cada campo de una línea `product` expone `level` (`header` | `item`).
- Ajuste mínimo de consumidores para que sigan funcionando: `recorded_pounds`, `CaptureSummaryCalculator::product`, tools IA (`ListProductRecords`, `SummarizeProductRecords`), `DailyLineReportsService`, `WeeklyPlanTaskAssistantService`, `DashboardsService`, `WeeklyPlansService`, Excel de control de producción (SPEC 23).
- Bloquear el borrado de una materia prima con productos registrados.
- `CaptureFieldsSeeder`, `public/openapi.yaml` y guía `references/weekly-plan-task-grn-records.md` (reemplaza `references/weekly-plan-task-product-records.md`).

**Fuera de alcance (para specs futuras):**

- Rediseño del Excel de control de producción con la tabla de GRN por columnas de materia prima y el resumen por materia prima.
- Rediseño de los prompts/análisis de IA y dashboards con la lógica de GRN (solo se adaptan para no romperse).
- Mostrar en el resumen materias primas sin registros.
- Observaciones en el resumen por materia prima.
- Hora de inicio manual del GRN (se usa `created_at`, SPEC 25).
- Crear GRN y productos en una sola petición (arreglo anidado).
- Migrar los 40 registros de producto existentes.
- Tests automatizados (el repo no tiene `tests/`).

---

## Modelo de datos

### Migración `create_weekly_plan_task_grn_records_table`

```php
Schema::create('weekly_plan_task_grn_records', function (Blueprint $table) {
    $table->id();
    $table->foreignId('weekly_plan_task_id')->constrained()->cascadeOnDelete();
    $table->foreignId('user_id')->constrained();
    $table->date('entry_date')->nullable();
    $table->string('grn', 50)->nullable();
    $table->float('intake_lbs')->nullable();
    $table->float('applied_raw_lbs')->nullable();
    $table->float('grn_balance')->nullable();
    // Agregados de sus productos, recalculados en cada escritura
    $table->float('trimmed_lbs')->nullable();
    $table->float('rejected_lbs')->nullable();
    $table->float('packed_lbs')->nullable();
    $table->float('recovery_pct')->nullable();
    $table->float('rejection_pct')->nullable();
    $table->string('observations', 500)->nullable();
    $table->timestamps();

    $table->unique(['weekly_plan_task_id', 'grn']);
});
```

"Hora inicio" = `created_at` del GRN (SPEC 25).

### Migración `rebuild_weekly_plan_task_product_records_table`

Borra los registros existentes (`truncate`) y deja la tabla así:

```php
Schema::create('weekly_plan_task_product_records', function (Blueprint $table) {
    $table->id();
    $table->foreignId('weekly_plan_task_grn_record_id')->constrained()->cascadeOnDelete();
    $table->foreignId('weekly_plan_task_id')->constrained()->cascadeOnDelete(); // denormalizado para withSum
    $table->foreignId('user_id')->constrained();
    $table->foreignId('raw_material_id')->constrained()->restrictOnDelete();
    $table->float('trimmed_lbs')->nullable();
    $table->float('rejected_lbs')->nullable();
    $table->float('packed_lbs')->nullable();
    $table->float('recovery_pct')->nullable();
    $table->float('rejection_pct')->nullable();
    $table->json('extra_values')->nullable();
    $table->timestamps();

    $table->unique(['weekly_plan_task_grn_record_id', 'raw_material_id']);
});
```

Se eliminan `raw_material`, `raw_lbs`, `classified_lbs` y `observations` (pasa al GRN). `user_id` se conserva: guarda quién capturó el producto. `down()` restaura la estructura de la SPEC 11 (sin datos).

### Migración `update_product_capture_fields`

Sobre `capture_fields` con `capture_type = product`:

| Acción | key | label | data_type | calculado | depends_on |
|---|---|---|---|---|---|
| alta | `entry_date` | Fecha de ingreso | date | no | — |
| alta | `grn` | GRN | text | no | — |
| alta | `intake_lbs` | Peso en libras al ingreso | number | no | — |
| alta | `applied_raw_lbs` | MP aplicada | number | no | — |
| alta | `grn_balance` | Saldo | number | sí | `intake_lbs`, `applied_raw_lbs` |
| alta | `raw_material_id` | Materia prima | integer | no | — |
| baja (+ sus `line_fields`) | `raw_material`, `raw_lbs`, `classified_lbs` | | | | |
| cambio | `recovery_pct` | | | sí | `trimmed_lbs`, `applied_raw_lbs` |
| cambio | `rejection_pct` | | | sí | `rejected_lbs`, `applied_raw_lbs` |

Se mantienen `trimmed_lbs`, `rejected_lbs`, `packed_lbs`. `CaptureFieldsSeeder` refleja el mismo estado.

### Modelos

`App\Models\WeeklyPlanTaskGrnRecord`

- Fillable: todas las columnas salvo `id` y timestamps. Casts: `entry_date` → `date`.
- `SYSTEM_KEYS` (keys del nivel GRN): `entry_date`, `grn`, `intake_lbs`, `applied_raw_lbs`, `grn_balance`, `observations`.
- Relaciones: `task()`, `user()`, `products()` → `hasMany(WeeklyPlanTaskProductRecord::class)`.

`App\Models\WeeklyPlanTaskProductRecord`

- Fillable: `weekly_plan_task_grn_record_id`, `weekly_plan_task_id`, `user_id`, `raw_material_id`, `trimmed_lbs`, `rejected_lbs`, `packed_lbs`, `recovery_pct`, `rejection_pct`, `extra_values`. Casts: `extra_values` → `array`.
- `SYSTEM_KEYS`: `raw_material_id`, `trimmed_lbs`, `rejected_lbs`, `packed_lbs`, `recovery_pct`, `rejection_pct`.
- Relaciones: `grnRecord()`, `task()`, `user()`, `rawMaterial()`.

`WeeklyPlanTask`: nueva `grnRecords()`; se mantiene `productRecords()` (por el `weekly_plan_task_id` denormalizado).

`RawMaterial`: nueva `productRecords()`.

### Nivel de cada campo

- Key en `WeeklyPlanTaskGrnRecord::SYSTEM_KEYS` → `header`. Cualquier otra key asignada a la línea → `item` (custom → `extra_values` del producto).
- `LineFieldResource` agrega `level` (`header` | `item`) solo si la línea es `product`; `null` en otras familias.
- `getCaptureLineFields($task, CaptureType::Product)` además exige que la línea tenga asignado `raw_material_id`; si no → `BadRequestError('La línea no tiene configurada la materia prima')`.

### Validación — `CaptureValueRules`

- Nuevo `forProductTask(?WeeklyPlanTask $task, string $level, bool $isUpdate)`: filtra los `lineFields` del nivel pedido (`header` para el GRN, `item` para el producto) y arma las reglas de `values.*` con `forLineFields`. `allowedKeysRule` solo acepta keys de ese nivel.
- `typeRules` para keys de sistema:
  - `grn` → `string|max:50`.
  - `raw_material_id` → `integer` + `Rule::exists('raw_materials', 'id')->where('is_trimmed', true)`, siempre `required` al crear (aunque el `line_field` no lo marque). Mensaje: `La materia prima no existe o no es de recorte.`
- La tarea se resuelve así: en el GRN, desde `weekly_plan_task_id` (create) o desde el registro (update); en el producto, desde el GRN `weekly_plan_task_grn_record_id` (create) o desde el registro (update).

### Endpoints

En `routes/weeklyplantasks.php`, mismo esquema de permisos que los registros de lote (`index`/`show` → `weekly-plan-tasks.view`; escrituras → `weekly-plan-tasks.execute`).

**GRN** — `apiResource('/weekly-plan-task-grn-records')`:

| Método | Ruta | Body / query | Respuesta |
|---|---|---|---|
| `GET` | `/weekly-plan-task-grn-records` | `?weeklyPlanTaskId=` (obligatorio) | 200, colección `WeeklyPlanTaskGrnRecordResource` con `products` |
| `GET` | `/weekly-plan-task-grn-records/{id}` | — | 200, `WeeklyPlanTaskGrnRecordResource` con `products` |
| `POST` | `/weekly-plan-task-grn-records` | `weekly_plan_task_id`, `values` | 201, GRN creado (`products: []`) |
| `PATCH`/`PUT` | `/weekly-plan-task-grn-records/{id}` | `values` | 200, `data: null` |
| `DELETE` | `/weekly-plan-task-grn-records/{id}` | — | 200, `data: null` (borra sus productos por cascade) |

**Productos** — `apiResource('/weekly-plan-task-product-records')` (misma ruta que la SPEC 11, contrato nuevo):

| Método | Ruta | Body / query | Respuesta |
|---|---|---|---|
| `GET` | `/weekly-plan-task-product-records` | `?weeklyPlanTaskGrnRecordId=` (obligatorio) | 200, colección `WeeklyPlanTaskProductRecordResource` |
| `GET` | `/weekly-plan-task-product-records/{id}` | — | 200, `WeeklyPlanTaskProductRecordResource` |
| `POST` | `/weekly-plan-task-product-records` | `weekly_plan_task_grn_record_id`, `values` | 201, producto creado |
| `PATCH`/`PUT` | `/weekly-plan-task-product-records/{id}` | `values` | 200, `data: null` |
| `DELETE` | `/weekly-plan-task-product-records/{id}` | — | 200, `data: null` |

**Resumen:** `GET /weekly-plan-tasks/{id}/productSummary` (grupo `// FUNCTIONALITYS`, `weekly-plan-tasks.view`).

Mensajes:

- GRN: `Registros GRN Obtenidos Correctamente`, `Registro GRN Obtenido Correctamente`, `Registro GRN Creado Correctamente`, `Registro GRN Actualizado Correctamente`, `Registro GRN Eliminado Correctamente`.
- Producto: los de la SPEC 11 (`Registros de Producto Obtenidos Correctamente`, etc.).
- Resumen: `Resumen de Producción Obtenido Correctamente`.

Flujo:

```json
POST /weekly-plan-task-grn-records
{
  "weekly_plan_task_id": 315,
  "values": { "entry_date": "2026-05-10", "grn": "80592", "intake_lbs": 7979, "applied_raw_lbs": 7979, "observations": null }
}

POST /weekly-plan-task-product-records
{
  "weekly_plan_task_grn_record_id": 41,
  "values": { "raw_material_id": 4, "trimmed_lbs": 4287, "rejected_lbs": 542, "packed_lbs": 4100 }
}
```

`PATCH` (ambos): mezcla `values` con lo guardado; `null` explícito borra.

Requests:

```text
CreateWeeklyPlanTaskGrnRecordRequest:
  weekly_plan_task_id             required|integer|exists:weekly_plan_tasks,id
  values                          required|array
  values.{key}                    CaptureValueRules::forProductTask(task, 'header', false)
UpdateWeeklyPlanTaskGrnRecordRequest:
  values                          required|array
  values.{key}                    CaptureValueRules::forProductTask(task, 'header', true)

CreateWeeklyPlanTaskProductRecordRequest:
  weekly_plan_task_grn_record_id  required|integer|exists:weekly_plan_task_grn_records,id
  values                          required|array
  values.{key}                    CaptureValueRules::forProductTask(task, 'item', false)
UpdateWeeklyPlanTaskProductRecordRequest:
  values                          required|array
  values.{key}                    CaptureValueRules::forProductTask(task, 'item', true)
```

### Reglas de negocio

Comunes: toda escritura en `DB::transaction`; escribir con la tarea fuera de status `4` → 400 `Solo se pueden registrar GRN en una tarea en progreso` (GRN) o `Solo se pueden registrar productos en una tarea en progreso` (producto).

**`WeeklyPlanTaskGrnRecordsService`** (depende de `WeeklyPlanTasksServiceInterface` y `ProductCalculator`):

- Listado sin `weeklyPlanTaskId` → 400 `El id de la tarea del plan semanal es obligatorio`. Orden `created_at`, con `user` y `products.rawMaterial`.
- GRN inexistente → 404 `El registro GRN no existe`.
- `grn` repetido en la tarea → 400 `El GRN ya está registrado en esta tarea`.
- `applied_raw_lbs` > `intake_lbs` (ambos no null) → 400 `La MP aplicada no puede superar el peso de ingreso`.
- En `PATCH`, si la nueva `applied_raw_lbs` queda por debajo de Σ(`trimmed_lbs` + `rejected_lbs`) de sus productos → 400 `Las libras recortadas y el rechazo de los productos no pueden superar la MP aplicada`.
- Crear: guarda el GRN con `grn_balance` calculado y agregados en `null` (aún sin productos).
- Editar: guarda, **recalcula los % de todos sus productos** (cambia el denominador) y los agregados del GRN.
- Expone `recalculateGrnRecord(WeeklyPlanTaskGrnRecord $grn): void` en la interface (recalcula % de productos + agregados), usado también por el service de productos.

**`WeeklyPlanTaskProductRecordsService`** (depende de `WeeklyPlanTaskGrnRecordsServiceInterface`, `WeeklyPlanTasksServiceInterface` y `ProductCalculator`):

- Listado sin `weeklyPlanTaskGrnRecordId` → 400 `El id del registro GRN es obligatorio`. Orden `created_at`, con `user` y `rawMaterial`.
- Producto inexistente → 404 `El registro de producto no existe`; GRN inexistente al crear → 404 de `getWeeklyPlanTaskGrnRecordById`.
- `raw_material_id` ya registrado en el mismo GRN (otro producto) → 400 `La materia prima ya está registrada en este GRN`.
- Con el producto nuevo o editado, Σ(`trimmed_lbs` + `rejected_lbs`) de los productos del GRN > `applied_raw_lbs` (con `applied_raw_lbs` no null; null cuenta como 0) → 400 `Las libras recortadas y el rechazo de los productos no pueden superar la MP aplicada`.
- `packed_lbs` > `trimmed_lbs` (ambos no null) → 400 `Lo empacado no puede superar las libras recortadas`.
- Crear: separa columnas / `extra_values`, valida, calcula % contra `applied_raw_lbs` del GRN, guarda con `user_id = auth()->user()->id` y `weekly_plan_task_id` del GRN, y recalcula los agregados del GRN.
- Editar: mezcla, valida, recalcula y guarda; recalcula los agregados del GRN.
- Eliminar: borrado físico; recalcula los agregados del GRN.

### `App\Calculators\ProductCalculator` (reescrito)

```php
/** @return array{recovery_pct: ?float, rejection_pct: ?float} */
public function calculateProduct(array $productValues, ?float $appliedRawLbs, array $assignedKeys): array

/** @return array{grn_balance: ?float} */
public function calculateGrn(array $grnValues, array $assignedKeys): array

/**
 * @param  array<int, array<string, mixed>>  $products  product columns already calculated
 * @return array{trimmed_lbs: ?float, rejected_lbs: ?float, packed_lbs: ?float, recovery_pct: ?float, rejection_pct: ?float}
 */
public function aggregateGrn(array $products, ?float $appliedRawLbs): array
```

| Campo | Fórmula | Condición (si no → `null`) |
|---|---|---|
| producto `recovery_pct` | `trimmed_lbs / applied_raw_lbs × 100` | asignado, `trimmed_lbs` no null, `applied_raw_lbs` > 0 |
| producto `rejection_pct` | `rejected_lbs / applied_raw_lbs × 100` | asignado, `rejected_lbs` no null, `applied_raw_lbs` > 0 |
| GRN `grn_balance` | `intake_lbs − applied_raw_lbs` | asignado, ambos no null |
| GRN `trimmed_lbs` / `rejected_lbs` / `packed_lbs` | Σ productos | algún producto no null |
| GRN `recovery_pct` / `rejection_pct` | Σ productos / `applied_raw_lbs × 100` | `applied_raw_lbs` > 0 y suma no null |

Escala 0–100, precisión completa en BD, 2 decimales en Resources.

### `App\Calculators\ProductSummaryCalculator` (nuevo)

```php
/**
 * @param  Collection<int, WeeklyPlanTaskGrnRecord>  $grnRecords  with products.rawMaterial
 * @return array{totals: array<string, ?float>, byRawMaterial: array<int, array<string, mixed>>}
 */
public function summarize(Collection $grnRecords): array
```

**MP asignada a cada producto** (para el resumen): la `applied_raw_lbs` del GRN se reparte entre sus productos **proporcional a `trimmed_lbs`**. Si Σ `trimmed_lbs` del GRN es 0 o null, se reparte en partes iguales. GRN sin `applied_raw_lbs` aporta 0.

`totals` (fila TOTAL de la tabla de GRNs):

- `intake_lbs`, `applied_raw_lbs`, `trimmed_lbs`, `rejected_lbs`, `packed_lbs`: sumas.
- `recovery_pct` = Σ trimmed / Σ applied × 100; `rejection_pct` = Σ rejected / Σ applied × 100.

`byRawMaterial` (solo materias primas con productos, orden por `product_name`):

```json
{
  "raw_material_id": 4,
  "code": "BRO-SM/3060N",
  "product_name": "BROCOLI NATURAL",
  "applied_raw_lbs": 18436.5,
  "trimmed_lbs": 9659,
  "recovery_pct": 52.39,
  "rejected_lbs": 1432,
  "rejection_pct": 7.77,
  "packed_lbs": 9216,
  "packed_recovery_pct": 95.41
}
```

`recovery_pct` = trimmed / applied asignada; `rejection_pct` = rejected / applied asignada; `packed_recovery_pct` = packed / trimmed. Denominador 0 o null → `null`.

El Service lo expone como `getWeeklyPlanTaskProductSummary($id)` en `WeeklyPlanTaskGrnRecordsService`; la tarea debe existir (404 de `getWeeklyPlanTaskById`) y su línea ser `product` (400 `La línea de la tarea no captura por producto`). Redondeo a 2 decimales en `WeeklyPlanTaskProductSummaryResource`.

### Resources

`WeeklyPlanTaskGrnRecordResource`: `id`, `weekly_plan_task_id`, `entry_date` (`Y-m-d`), `grn`, `intake_lbs`, `applied_raw_lbs`, `grn_balance`, `trimmed_lbs`, `rejected_lbs`, `packed_lbs`, `recovery_pct`, `rejection_pct`, `observations`, `start_time` (`created_at` `H:i`), `user_id`, `user_name`, `products` (colección), `created_at`, `updated_at`.

`WeeklyPlanTaskProductRecordResource`: `id`, `weekly_plan_task_grn_record_id`, `weekly_plan_task_id`, `raw_material_id`, `raw_material_code`, `raw_material_name`, `trimmed_lbs`, `rejected_lbs`, `packed_lbs`, `recovery_pct`, `rejection_pct`, `extra_values` (objeto), `user_id`, `user_name`, `created_at`, `updated_at`.

### Ajuste de consumidores

- `recorded_pounds`: sin cambios (`withSum('productRecords', 'trimmed_lbs')` sigue válido por `weekly_plan_task_id`).
- `CaptureType::Product->recordsRelation()` pasa a `grnRecords`; quien cargue la relación usa `grnRecords.products.rawMaterial`.
- `CaptureSummaryCalculator::product`: recibe GRNs; totales (`applied_raw_lbs`, `trimmed_lbs`, `rejected_lbs`, `packed_lbs`) y porcentajes desde columnas del GRN; `groups` = `byRawMaterial` de `ProductSummaryCalculator`.
- Tools IA `ListProductRecords` / `SummarizeProductRecords`, `DailyLineReportsService`, `WeeklyPlanTaskAssistantService`, `DashboardsService`, `WeeklyPlansService`: cambian consultas y keys (`raw_material` → nombre de `rawMaterial`) para no romperse; sin cambio de contenido.
- Excel SPEC 23, sección 1 en líneas `product`: una fila por producto; columnas = HORA (`created_at` del GRN) + campos `header` (repetidos por producto) + campos `item` en orden de `line_fields`; `raw_material_id` se pinta como `product_name`. Fila TOTAL con la lógica actual.
- `RawMaterialsService::deleteRawMaterialById`: si tiene productos → 400 `La materia prima tiene registros de producción y no se puede eliminar`.

---

## Plan de implementación

Cada paso deja el sistema funcional y es commiteable por separado.

1. **Migraciones y modelos.** `make:model WeeklyPlanTaskGrnRecord -m`; migración de reconstrucción de `weekly_plan_task_product_records`; migración `update_product_capture_fields`; modelos, relaciones (`grnRecords`, `products`, `rawMaterial`, `RawMaterial::productRecords`); `CaptureFieldsSeeder`. Verificación: `php artisan migrate` y `database-schema`.
2. **Calculators.** Reescribir `ProductCalculator`; crear `ProductSummaryCalculator`.
3. **Validación y nivel de campos.** `CaptureValueRules::forProductTask`, reglas de `grn` y `raw_material_id`; `level` en `LineFieldResource`; chequeo de `raw_material_id` en `getCaptureLineFields`.
4. **Feature `WeeklyPlanTaskGrnRecords`.** Interface (incluye `recalculateGrnRecord`), Service, Provider (en `bootstrap/providers.php`), Requests, Resource, Controller y `apiResource`. Verificación: `route:list --path=weekly-plan-task-grn-records`.
5. **Rediseño de `WeeklyPlanTaskProductRecords`.** Requests, Service (dependiendo de `WeeklyPlanTaskGrnRecordsServiceInterface`), Resource y Controller con el contrato nuevo; filtro `weeklyPlanTaskGrnRecordId`.
6. **Resumen.** `productSummary` en Service/Controller, `WeeklyPlanTaskProductSummaryResource` y ruta.
7. **Consumidores.** `CaptureType::recordsRelation`, `CaptureSummaryCalculator::product`, tools IA, servicios de reportes/dashboards/planes, Excel SPEC 23, borrado de materia prima.
8. **Documentación.** `public/openapi.yaml` (rutas GRN nuevas, contrato nuevo de productos, schemas y errores); `references/weekly-plan-task-grn-records.md` (flujo GRN → productos, resumen) reemplaza `references/weekly-plan-task-product-records.md`; actualizar `references/line-capture-fields.md` (campos `product` y `level`).
9. `vendor/bin/pint --dirty --format agent`.

---

## Criterios de aceptación

- [ ] `php artisan migrate` crea `weekly_plan_task_grn_records` y deja `weekly_plan_task_product_records` vacía con FKs a GRN (cascade), tarea (cascade) y `raw_materials` (restrict).
- [ ] `capture_fields` de `product` ya no tiene `raw_material`, `raw_lbs`, `classified_lbs` y tiene `entry_date`, `grn`, `intake_lbs`, `applied_raw_lbs`, `grn_balance`, `raw_material_id`.
- [ ] `route:list` muestra 5 acciones en `/weekly-plan-task-grn-records`, 5 en `/weekly-plan-task-product-records` y `productSummary`, con sus permisos.
- [ ] `GET /lines/{code}/fields` de una línea `product` devuelve `level: header` en `grn` y `level: item` en `trimmed_lbs` y en un campo custom.
- [ ] `POST` GRN con `intake_lbs = 7979`, `applied_raw_lbs = 7979` responde 201 con `grn_balance = 0`, `products: []` y agregados en `null`.
- [ ] `POST` GRN con una key de nivel `item` (ej. `trimmed_lbs`) → 422 `El campo trimmed_lbs no está configurado para la línea`; `POST` producto con una key `header` → 422 equivalente.
- [ ] `POST` producto con `trimmed_lbs = 4287`, `rejected_lbs = 542` en ese GRN guarda `recovery_pct ≈ 53.73`, `rejection_pct ≈ 6.79` y deja al GRN con esos agregados.
- [ ] Al agregar un segundo producto (GRN con MP 6000; productos 2000 y 1000 recortadas) cada producto tiene % contra 6000 y el GRN `recovery_pct = 50`.
- [ ] `PATCH` GRN con nuevo `applied_raw_lbs` recalcula los % de todos sus productos y sus agregados.
- [ ] `PATCH` o `DELETE` de un producto recalcula los agregados del GRN.
- [ ] `raw_material_id` inexistente o con `is_trimmed = false` → 422 `La materia prima no existe o no es de recorte.`
- [ ] Misma materia prima en otro producto del mismo GRN → 400 `La materia prima ya está registrada en este GRN`; en otro GRN se permite.
- [ ] Mismo `grn` dos veces en la tarea → 400; en tareas distintas se permite.
- [ ] `applied_raw_lbs > intake_lbs` → 400 `La MP aplicada no puede superar el peso de ingreso`.
- [ ] Producto que hace Σ(recortadas + rechazo) > MP aplicada → 400 con su mensaje; `PATCH` GRN que baja `applied_raw_lbs` por debajo de esa suma → 400 con el mismo mensaje.
- [ ] `packed_lbs > trimmed_lbs` → 400 `Lo empacado no puede superar las libras recortadas`.
- [ ] Escribir GRN o producto con tarea fuera de status `4` → 400 con su mensaje.
- [ ] Línea `product` sin `raw_material_id` asignado → 400 `La línea no tiene configurada la materia prima`.
- [ ] `GET /weekly-plan-task-product-records` sin `weeklyPlanTaskGrnRecordId` → 400; id inexistente → 404 `El registro de producto no existe`.
- [ ] `DELETE` del GRN borra sus productos.
- [ ] `productSummary` con los 3 GRN del ejemplo (solo brócoli natural) devuelve `byRawMaterial[0]` con `applied_raw_lbs = 18436.5`, `trimmed_lbs = 9659`, `recovery_pct = 52.39`, `rejected_lbs = 1432`, `rejection_pct = 7.77`.
- [ ] En un GRN con MP 6000 y productos de 2000 y 1000 recortadas, el resumen asigna 4000 y 2000 de MP; con ambos en 0 recortadas asigna 3000 y 3000.
- [ ] `productSummary` en tarea `pallet` → 400; tarea inexistente → 404.
- [ ] `recorded_pounds` de una tarea `product` = Σ `trimmed_lbs` de sus productos en `index`, `show`, `splitTask`, `start`, `end`.
- [ ] Tools IA de producto, reporte diario, dashboards y planes semanales responden sin error con tareas `product` que tienen GRNs.
- [ ] `exportTemplate` de una tarea `product` genera el Excel con una fila por producto y el nombre de la materia prima.
- [ ] Eliminar una materia prima con productos → 400 con su mensaje.
- [ ] `public/openapi.yaml` y `references/weekly-plan-task-grn-records.md` documentan rutas de GRN y productos, flujo GRN → productos, cálculos, resumen y errores.
- [ ] `vendor/bin/pint --dirty --format agent` sin cambios pendientes.

---

## Decisiones

- **Sí:** % de cada producto contra la MP aplicada del GRN. Coincide con el Excel; el producto no captura MP propia.
- **No:** libras de MP por producto (`raw_lbs`). En planta un GRN se recorta en varias salidas sin separar la MP.
- **Sí:** MP del resumen repartida proporcional a `trimmed_lbs`; partes iguales si no hay recortadas. El reparte por igual es criterio de esta spec para evitar división por cero.
- **Sí:** empacado por producto (`packed_lbs`); el resumen lo suma por materia prima.
- **Sí:** borrar los registros de producto existentes. Eran texto libre sin GRN; no se migran.
- **Sí:** campos dinámicos (`line_fields`) en ambos niveles, nivel por key fija en código (`WeeklyPlanTaskGrnRecord::SYSTEM_KEYS`); custom → producto.
- **No:** columna `capture_level` en `capture_fields`. Se eligió key fija en código.
- **Sí:** `raw_material_id` como campo de sistema `integer` validado `exists` + `is_trimmed`, siempre obligatorio.
- **No:** nuevo `CaptureFieldDataType`.
- **Sí:** endpoints separados: primero se crea el GRN y después se le van agregando productos. Refleja el flujo de planta (el GRN llega antes de recortarse).
- **No:** GRN con arreglo de productos anidado y sync en `PATCH`. Se descartó tras revisar el borrador.
- **Sí:** productos en `/weekly-plan-task-product-records` con `weekly_plan_task_grn_record_id`, en la misma ruta que la SPEC 11 y el mismo patrón que los demás registros de captura.
- **Sí:** cada escritura de producto, y cada cambio de MP aplicada en el GRN, recalcula los agregados del GRN (y los % de sus productos) dentro de la transacción.
- **Sí:** `user_id` en el producto: GRN y productos los pueden capturar usuarios distintos y en momentos distintos.
- **Sí:** materia prima repetida en un GRN → 400 en el Service (no `distinct` de request), porque se compara contra productos ya guardados.
- **Sí:** hora inicio = `created_at` del GRN (SPEC 25).
- **Sí:** saldo calculado `intake − applied`; MP aplicada ≤ peso ingreso; Σ(recortadas + rechazo) ≤ MP aplicada.
- **Sí:** GRN único por tarea y materia prima única por GRN.
- **No:** obligar a que el GRN tenga al menos 1 producto. Con la creación separada el GRN existe sin productos hasta que se agregan; el resumen y los agregados lo tratan como 0 / `null`.
- **Sí:** observaciones en el GRN; el resumen no las muestra.
- **Sí:** agregados del GRN guardados en sus columnas (fila de la tabla sin recalcular en Resource).
- **Sí:** `weekly_plan_task_id` denormalizado en productos para no tocar `recorded_pounds` ni los `withSum`.
- **Sí:** endpoint propio `productSummary` para fila TOTAL y resumen por materia prima.
- **Sí:** resumen solo con materias primas que tienen registros.
- **Sí:** ajuste mínimo de consumidores; rediseño de Excel/IA en otra spec.
- **Sí:** FK `restrict` a `raw_materials` + 400 controlado al borrar.
- **No:** tests automatizados. El repo no tiene `tests/`.

---

## Riesgos

| Riesgo | Mitigación |
|---|---|
| Solo 1 materia prima tiene `is_trimmed = true`; las variantes (natural, partido, crown, contratista…) no existen en el catálogo. | Cargarlas (con `is_trimmed = true`) antes de capturar; no bloquea la implementación. |
| Líneas `product` con `line_fields` de `raw_material`/`raw_lbs`/`classified_lbs` pierden esos campos al migrar y no tienen `raw_material_id`. | La migración borra los `line_fields` viejos; hay que reconfigurar las líneas `product` (el 400 `La línea no tiene configurada la materia prima` lo hace visible). |
| Existe el campo custom `prod_grn` (GRN como texto) asignado a alguna línea; tras la spec sería campo de producto. | Desasignarlo y usar la key de sistema `grn`. |
| Frontend actual usa `/weekly-plan-task-product-records` con el contrato de la SPEC 11. | La ruta se mantiene pero el body cambia (`weekly_plan_task_grn_record_id`, `raw_material_id`): coordinar el despliegue con el frontend usando la guía nueva. |
| GRN registrados sin productos quedan "huérfanos" si nunca se completan. | Aparecen en el listado con `products: []` y agregados `null`; se pueden borrar. |
| Reparto proporcional distorsiona el % por materia prima cuando un producto tiene mucho rechazo y poco recorte. | Criterio confirmado; revisable en otra spec si planta lo pide. |
| `truncate` de productos borra datos reales si ya se capturó en producción. | Revisar antes de desplegar; son 40 registros de prueba. |
