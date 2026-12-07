# SPEC 23 — Exportar a Excel el control de producción de una tarea

> **Estado:** Aprobado
> **Depende de:** SPEC 07, SPEC 08, SPEC 09, SPEC 10, SPEC 11, SPEC 21, SPEC 22
> **Fecha:** 2026-12-07
> **Objetivo:** Exponer `GET /weekly-plan-tasks/{id}/exportTemplate`, que descarga un `.xlsx` "Control de Unidades de Producción" de una `WeeklyPlanTask`, con el encabezado, la producción de la línea según su `capture_type`, los tiempos ineficientes y el material de empaque.

---

## Por qué existe esta spec

En planta, el control de producción de cada tarea se llena a mano en `references/template_weekly_plan_task.xlsx`. Ese archivo tiene una hoja por línea/turno (T1A, T1B, T2A, T2B, URSH B). Hoy esos datos ya se capturan en el sistema (tomas de SPEC 09/10/11, tiempos muertos de SPEC 07, receta de empaque del SKU), pero no hay forma de sacarlos con el formato de la plantilla.

La sección "1. Producción Línea" cambia según el tipo de captura de la línea (`Line.capture_type`: `pallet`, `lot`, `product`). Cada tipo lee sus tomas de una tabla distinta. Las columnas salen de los campos configurados para la línea (`LineField`, SPEC 08).

Flujo del usuario:

1. En el frontend, el usuario abre una tarea y pulsa "Control de producción".
2. El frontend llama `GET /weekly-plan-tasks/{id}/exportTemplate` con el JWT.
3. El navegador descarga `Control de Producción {LÍNEA} {dd-mm-yyyy}.xlsx`.

---

## Alcance

**Dentro:**

- Permiso nuevo `weekly-plan-tasks.production-control` en `PermissionSeeder::permissions()`.
- Ruta `GET /weekly-plan-tasks/{id}/exportTemplate` en `routes/weeklyplantasks.php`, grupo `// FUNCTIONALITYS`, permiso `weekly-plan-tasks.production-control`.
- `WeeklyPlanTasksServiceInterface` / `WeeklyPlanTasksService::getWeeklyPlanTaskForProductionControl`.
- Método `CaptureType::recordsRelation()` en `app/Enums/CaptureType.php`.
- Clase `App\Exports\WeeklyPlanTaskProductionControlExport` (`maatwebsite/excel`), que arma el layout desde código.
- `WeeklyPlanTasksController::exportTemplate`.
- Documentación en `public/openapi.yaml`.
- Secciones del archivo: Encabezado, 1. Producción Línea, 2. Tiempos Ineficientes, 3. Material de Empaque.

**Fuera de alcance:**

- Sección "4. Producto semielaborado".
- Tabla lateral de GRN (PRODUCTO / FECHA / GRN / L.B AL INGRESO / L.B / SALDO) de las hojas T1B, T2A y T2B.
- Bloque de tripulación (plantilla, asignado, comodín, contratista, % rotación).
- Leyenda y colores "NO PROGRAMADO" / "TARIMA INCOMPLETA".
- Separar los tiempos ineficientes por área (túnel, empaque directo, inspección) y la columna TIPO de tiempos (no existe en BD).
- Guardar en BD los daños de material de empaque, el tipo de proceso, el auditor o las horas por área.
- Exportar varias tareas en un mismo archivo (una hoja por tarea).
- Rellenar el `.xlsx` de `references/` (se arma desde código).
- Asignar el permiso nuevo a usuarios en `database/seeders/data/users/user_permissions.json`.
- Tests automatizados. El repositorio sigue sin carpeta `tests/`.

---

## Modelo de datos

No hay migraciones ni tablas nuevas. Solo un permiso nuevo (registro en `permissions` vía seeder) y un método en el enum.

### Permiso

`database/seeders/PermissionSeeder.php`, en `permissions()`, junto a los de `weekly-plan-tasks`:

```php
'weekly-plan-tasks.production-control',
```

Los usuarios `role = admin` pasan siempre (`HasPermission`). No se asigna a nadie más.

### `App\Enums\CaptureType::recordsRelation(): string`

```php
public function recordsRelation(): string
{
    return match ($this) {
        self::Pallet => 'performanceRecords',
        self::Lot => 'lotRecords',
        self::Product => 'productRecords',
    };
}
```

### Endpoint

```text
GET /weekly-plan-tasks/{id}/exportTemplate
Middleware: jwt.auth, permission:weekly-plan-tasks.production-control
```

| Caso | Respuesta |
| ---- | --------- |
| Tarea existe (cualquier `status`) | 200, binario `.xlsx`, `Content-Disposition: attachment; filename="Control de Producción {line.name} {dd-mm-yyyy}.xlsx"` |
| Tarea sin `operation_date` | 200; el nombre usa `SIN PROGRAMACIÓN` en lugar de la fecha |
| Tarea no existe | 404 JSON vía `ResponseHandler::error` (`NotFoundError` existente de `getWeeklyPlanTaskById`) |
| Sin JWT / sin permiso | 401 / 403 de los middlewares |
| Cualquier otro error | 500 JSON vía `ResponseHandler::error` |

En el nombre de archivo, los caracteres `\ / : * ? " < > |` del nombre de la línea se reemplazan por `-`.

### `WeeklyPlanTasksService::getWeeklyPlanTaskForProductionControl(string $id): WeeklyPlanTask`

Devuelve el modelo crudo, sin formato.

- Reusa `getWeeklyPlanTaskById($id)` (404 si no existe).
- Eager loading:
  - `performance.line.lineFields.captureField` (los `lineFields` ordenados por `order`, luego `id`, igual que `LineFieldsService`).
  - `performance.sku.client`.
  - `performance.sku.packingMaterialItems.item`.
  - `timeouts.timeout` (ordenados por `start_date` ascendente, luego `id`).
  - La relación de tomas del tipo de la línea: `performance.line.capture_type->recordsRelation()`, ordenada por `id` ascendente (orden de captura).
- No lanza error si la tarea no tiene SKU, cliente, receta, tomas, tiempos o `LineField`.

### `App\Exports\WeeklyPlanTaskProductionControlExport`

Implementa `WithEvents`, `WithTitle`. Recibe la `WeeklyPlanTask` por constructor. Escribe la hoja en `AfterSheet` con PhpSpreadsheet (celdas, merges, estilos, formatos). Todo el formateo de salida vive aquí.

Una sola hoja. Título = `performance.line.code`, sin los caracteres `[ ] : * ? / \` y recortado a 31 caracteres.

El layout imita la plantilla: etiquetas en negrita, títulos de sección en negrita con relleno, encabezados de tabla en negrita, con relleno, centrados y con bordes. Las tablas llevan bordes. Las columnas tienen ancho fijo legible, sin depender de `ShouldAutoSize`.

Reglas generales de celdas:

- Un valor `null` queda como celda vacía, nunca `0`.
- Fechas como fecha real de Excel `dd-mm-yyyy`. Fecha y hora (`datetime`) como `dd-mm-yyyy hh:mm`, porque las tareas y los tiempos pueden cruzar la medianoche. Horas solas (`time`) como `hh:mm`.
- Los datos se escriben como valores. Solo las filas TOTAL y el % DESPERDICIO usan fórmulas de Excel.

#### Encabezado

Fila 1: `CONTROL DE UNIDADES DE PRODUCCIÓN`, centrado, combinado sobre el ancho del documento.

Luego, pares etiqueta → valor en dos bloques (izquierdo y derecho), en este orden:

| Fila | Izquierda | Valor | Derecha | Valor |
| ---- | --------- | ----- | ------- | ----- |
| 3 | FECHA: | `operation_date` (fecha); `SIN PROGRAMACIÓN` si es `null` | LÍNEA: | `performance.line.name` |
| 4 | CÓDIGO PRODUCTO: | `performance.sku.code` | CLIENTE: | `performance.sku.client.name` |
| 5 | PRODUCTO: | `performance.sku.product_name` | PRESENTACIÓN: | `performance.sku.presentation` (número `0.00`) |
| 6 | HORA INICIO: | `start_date` (`dd-mm-yyyy hh:mm`) | HORA FIN: | `end_date` (`dd-mm-yyyy hh:mm`) |
| 7 | TURNO: | `performance.line.shift` (número tal cual) | TIPO DE PROCESO: | vacío |
| 8 | AUDITOR DE LÍNEA: | vacío | | |
| 9 | HORA INGRESO TÚNEL: | vacío | HORA INICIO: / HORA FIN: | vacíos |
| 10 | HORA DE INGRESO EMPAQUE DIRECTO: | vacío | HORA INICIO: / HORA FIN: | vacíos |
| 11 | HORA DE INGRESO INSPECCIÓN: | vacío | HORA INICIO: / HORA FIN: | vacíos |

Los campos vacíos tienen borde inferior para llenarlos a mano.

#### 1. Producción Línea

Título de sección `1. PRODUCCIÓN LÍNEA`, una fila en blanco y la tabla.

Columnas = los `LineField` de `performance.line`, en su `order` (luego `id`):

- Encabezado: `LineField.label`; si es `null` o vacío, `captureField.label`.
- Valor de cada toma:
  - `captureField.is_system = true` → atributo del record con nombre `captureField.key`.
  - `captureField.is_system = false` → `extra_values[captureField.key]`.
- Formato según `captureField.data_type`:

| `data_type` | Celda |
| ----------- | ----- |
| `integer` | Número `0` |
| `number` | Número `0.00` |
| `date` | Fecha Excel `dd-mm-yyyy` |
| `time` | Hora Excel `hh:mm` |
| `boolean` | Texto `SÍ` / `NO` |
| `text`, `select` | Texto |

Records según `performance.line.capture_type` (vía `recordsRelation()`):

| `capture_type` | Relación | Modelo |
| -------------- | -------- | ------ |
| `pallet` | `performanceRecords` | `WeeklyPlanTaskPerformanceRecord` |
| `lot` | `lotRecords` | `WeeklyPlanTaskLotRecord` |
| `product` | `productRecords` | `WeeklyPlanTaskProductRecord` |

Una fila por toma, en orden de `id`.

Fila `TOTAL` al final (etiqueta en la primera columna, negrita):

- `=SUM(...)` sobre el rango de datos en las columnas `integer` y `number`.
- Excepto las claves `pallet_number`, `recovery_pct`, `overripe_pct`, `rejection_pct` (no tiene sentido sumarlas): quedan vacías.
- Sin tomas, la tabla tiene solo encabezados y la fila TOTAL, con `=SUM` de un rango vacío (resultado 0).

Si la línea no tiene `LineField`, la tabla se arma con todos los `CaptureField` con `is_system = true` de su `capture_type`, más `observations`, ordenados por `id`, con su `label`.

#### 2. Tiempos Ineficientes

Título `2. TIEMPOS INEFICIENTES`, una fila en blanco y la tabla. Una fila por `WeeklyPlanTaskTimeout` de la tarea, ordenadas por `start_date`, luego `id`.

| Encabezado | Origen | Celda |
| ---------- | ------ | ----- |
| DESCRIPCIÓN | `timeout.name` | Texto |
| HORA INICIO | `start_date` | `dd-mm-yyyy hh:mm` |
| HORA FIN | `end_date` | `dd-mm-yyyy hh:mm`; vacío si el tiempo sigue abierto |
| TIEMPO HORAS | `duration_hours` | Número `0.00`; vacío si es `null` |
| OBSERVACIONES | `observation` | Texto |

Fila `TOTAL` con `=SUM` en TIEMPO HORAS.

#### 3. Material de Empaque

Título `3. MATERIAL DE EMPAQUE`, una fila en blanco y la tabla. Una fila por cada `packingMaterialItems` del SKU, en orden de `id`.

| Encabezado | Origen | Celda |
| ---------- | ------ | ----- |
| CÓDIGO | `item.code` | Texto |
| DESCRIPCIÓN | `item.name` | Texto |
| TIPO | vacío | Texto |
| CONSUMO | `cajas × sku.presentation / lbs_per_item`, redondeado a 2 decimales | Número `0.00`; vacío si `lbs_per_item` es `null` o `0` |
| DAÑO EN LÍNEA | vacío | Número `0.00` |
| DAÑO DE FÁBRICA | vacío | Número `0.00` |
| % DESPERDICIO | `=IFERROR((DAÑO EN LÍNEA + DAÑO DE FÁBRICA) / CONSUMO, "")` | Porcentaje `0.00%` |

- `cajas` = `produced_boxes` si `status` es `WeeklyPlanTask::STATUS_FINISHED`; si no, `boxes`. Un `null` cuenta como `0`.
- `presentation` `null` cuenta como `0`.
- Sin SKU o sin receta: la tabla tiene solo encabezados.

### `WeeklyPlanTasksController::exportTemplate`

```php
public function exportTemplate(string $id, WeeklyPlanTasksServiceInterface $service)
{
    try {
        $task = $service->getWeeklyPlanTaskForProductionControl($id);

        return Excel::download(
            new WeeklyPlanTaskProductionControlExport($task),
            WeeklyPlanTaskProductionControlExport::fileName($task)
        );
    } catch (\Throwable $th) {
        return ResponseHandler::error($th);
    }
}
```

`fileName()` es un método estático del Export que arma el nombre con las reglas de la sección Endpoint.

Misma excepción documentada que SPEC 21 y 22: la respuesta exitosa es el binario, no `ResponseHandler::success`.

---

## Plan de implementación

Cada paso deja el sistema funcional y es commiteable por separado.

1. **Permiso.** Agregar `weekly-plan-tasks.production-control` a `PermissionSeeder::permissions()`. Verificación: `php artisan db:seed --class=PermissionSeeder --no-interaction` y el permiso existe en `permissions`.
2. **Enum.** `CaptureType::recordsRelation()`.
3. **Service.** `getWeeklyPlanTaskForProductionControl` en Interface y Service (`#[Override]`), con el eager loading descrito. Verificación en tinker: una tarea de línea `pallet` trae `performanceRecords` y `performance.line.lineFields.captureField` cargados; id inexistente lanza `NotFoundError`.
4. **Export — esqueleto y encabezado.** Crear `app/Exports/WeeklyPlanTaskProductionControlExport.php` con `title()`, `fileName()` y el encabezado.
5. **Export — 1. Producción Línea.** Columnas desde `LineField` (con el fallback), valores por `is_system` / `extra_values`, formatos por `data_type`, fila TOTAL.
6. **Export — 2. Tiempos Ineficientes.** Tabla y fila TOTAL.
7. **Export — 3. Material de Empaque.** Tabla, cálculo de CONSUMO y fórmula de % DESPERDICIO.
8. **Controller y ruta.** `exportTemplate` en `WeeklyPlanTasksController`; ruta en `routes/weeklyplantasks.php` (grupo `// FUNCTIONALITYS`). Verificación: `php artisan route:list --path=weekly-plan-tasks` muestra `GET weekly-plan-tasks/{id}/exportTemplate`.
9. **Documentación.** `public/openapi.yaml`: path `/weekly-plan-tasks/{id}/exportTemplate`, respuesta 200 `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet` (binary), 401, 403, 404.
10. `vendor/bin/pint --dirty --format agent`.

---

## Criterios de aceptación

- [X] `PermissionSeeder` crea `weekly-plan-tasks.production-control` y es idempotente (correrlo dos veces no duplica).
- [X] `GET /weekly-plan-tasks/{id}/exportTemplate` con una tarea existente responde 200 con `Content-Type` `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`.
- [X] El `Content-Disposition` trae `Control de Producción {line.name} {dd-mm-yyyy}.xlsx`; con `operation_date` `null` trae `SIN PROGRAMACIÓN`.
- [X] Un usuario con solo `weekly-plan-tasks.view` recibe 403; con `weekly-plan-tasks.production-control` recibe 200; un admin recibe 200; sin JWT, 401.
- [X] Tarea inexistente → 404 JSON con el mensaje de `getWeeklyPlanTaskById`.
- [X] El archivo abre en Excel con una hoja cuyo nombre es el código de la línea.
- [X] El encabezado muestra fecha, línea, código de producto, producto, cliente, presentación, hora inicio, hora fin y turno de la tarea; tipo de proceso, auditor y horas por área aparecen con etiqueta y valor vacío.
- [X] Las cuatro secciones aparecen en orden: Encabezado, 1. Producción Línea, 2. Tiempos Ineficientes, 3. Material de Empaque. No aparecen tripulación, semielaborado, tabla GRN ni leyenda de colores.
- [X] Para una línea `pallet`, la tabla de producción tiene una fila por `WeeklyPlanTaskPerformanceRecord` de la tarea; para `lot`, por `WeeklyPlanTaskLotRecord`; para `product`, por `WeeklyPlanTaskProductRecord`.
- [X] Las columnas de producción coinciden en orden y etiqueta con `GET` de los `LineField` de la línea (`label` o, si está vacío, el `label` del `CaptureField`).
- [X] Un campo personalizado (`is_system = false`) muestra su valor de `extra_values`.
- [X] Las columnas `integer`/`number` son numéricas en Excel; `date` y `time` son fecha/hora reales de Excel.
- [X] La fila TOTAL de producción suma las columnas numéricas con `=SUM` y deja vacías `pallet_number` y las de porcentaje.
- [X] Una línea sin `LineField` genera la tabla con los campos de sistema de su `capture_type` más observaciones.
- [X] La tabla de tiempos tiene una fila por `WeeklyPlanTaskTimeout` de la tarea, ordenada por inicio; un tiempo abierto deja HORA FIN y TIEMPO HORAS vacíos; la fila TOTAL suma TIEMPO HORAS.
- [X] La tabla de material tiene una fila por item de la receta del SKU; CONSUMO coincide (2 decimales) con `quantity` de `GET /weekly-plan-tasks/{id}/packingMaterialItems` para una tarea no finalizada.
- [X] En una tarea finalizada, CONSUMO usa `produced_boxes`.
- [X] `lbs_per_item` `null` o `0` deja CONSUMO vacío, sin error 500.
- [X] Al escribir valores en DAÑO EN LÍNEA y DAÑO DE FÁBRICA en Excel, % DESPERDICIO se recalcula.
- [X] Una tarea sin tomas, sin tiempos y sin receta descarga con 200, con las tres tablas vacías (solo encabezados y filas TOTAL).
- [X] El número de consultas no crece con la cantidad de tomas, tiempos o items (sin N+1).
- [X] `public/openapi.yaml` documenta el endpoint.
- [X] `vendor/bin/pint --dirty --format agent` no reporta cambios pendientes.

---

## Decisiones

- **Sí:** el archivo va lleno con los datos capturados de la tarea (reporte). Elegido por el usuario.
- **No:** plantilla en blanco o semillena para llenar a mano.
- **Sí:** el layout se arma desde código (`WithEvents` + PhpSpreadsheet). Elegido por el usuario: soporta cualquier número de filas sin desplazar secciones ni romper fórmulas.
- **No:** rellenar el `.xlsx` de `references/`. Insertar filas dinámicas rompe merges y fórmulas.
- **Sí:** las columnas de producción salen de los `LineField` de la línea. Elegido por el usuario. Así "una plantilla por tipo" se materializa por `capture_type` (qué tabla de tomas se lee) y por la configuración de la línea (qué columnas).
- **No:** columnas fijas por tipo.
- **Sí:** fallback a los campos de sistema del `capture_type` cuando la línea no tiene `LineField`. Evita una tabla sin columnas.
- **Sí:** una sola clase Export con `CaptureType::recordsRelation()` en lugar de tres clases. La única diferencia entre tipos es la relación de tomas; las columnas ya son dinámicas.
- **Sí:** encabezado con los datos del sistema más tipo de proceso, auditor y horas por área como campos vacíos. Elegido por el usuario.
- **Sí:** HORA INICIO / HORA FIN de la tarea como `dd-mm-yyyy hh:mm`. Los turnos PM cruzan la medianoche (ej. T2B 18:00 → 07:00).
- **Sí:** TURNO muestra `line.shift` tal cual. El sistema no define un mapeo número → AM/PM.
- **Sí:** tiempos ineficientes en una sola tabla, sin TIPO ni separación por área. Elegido por el usuario; el sistema no guarda esos datos.
- **Sí:** CONSUMO = receta teórica (`cajas × presentation / lbs_per_item`), con `produced_boxes` si la tarea está finalizada. Elegido por el usuario.
- **No:** CONSUMO desde `PackingMaterialTransactionItem` (lo entregado).
- **Sí:** DAÑO EN LÍNEA, DAÑO DE FÁBRICA y TIPO vacíos, y % DESPERDICIO como fórmula. Elegido por el usuario; se llenan a mano y el % se calcula solo.
- **Sí:** datos como valores y `=SUM` en las filas TOTAL. Elegido por el usuario.
- **No:** fórmulas para Peso neto / Diferencial. Ya vienen calculados en BD.
- **Sí:** se puede descargar en cualquier `status`. Elegido por el usuario.
- **Sí:** permiso exclusivo `weekly-plan-tasks.production-control`, sin asignarlo a usuarios en el JSON. Elegido por el usuario.
- **Sí:** ruta `GET /weekly-plan-tasks/{id}/exportTemplate`. Elegida por el usuario.
- **Sí:** nombre `Control de Producción {line.name} {dd-mm-yyyy}.xlsx`, y la hoja se nombra con `line.code`.
- **Sí:** el Service devuelve el modelo crudo y todo el formato vive en el Export. Respeta "formateo en Resources, no en Services".
- **Sí:** recalcular CONSUMO en el Export, igual que SPEC 22. El Resource no tolera `lbs_per_item` 0.
- **No:** semielaborado, tabla GRN, tripulación, leyenda de colores. Elegido por el usuario; van en otra spec si se necesitan.
- **No:** tests automatizados. Consistente con SPEC 21 y 22; verificación manual.

---

## Riesgos

| Riesgo | Mitigación |
| ------ | ---------- |
| Una línea con muchos `LineField` produce una tabla más ancha que las otras secciones. | Las demás secciones tienen columnas fijas desde la columna B. El título de la fila 1 se combina sobre el máximo ancho usado. |
| La fórmula de CONSUMO se duplica entre el Resource, SPEC 22 y este Export. | Criterio de aceptación que compara con `packingMaterialItems`. Si cambia, actualizar los tres. |
| `lbs_per_item` en 0 provoca división por cero. | El Export deja la celda vacía. |
| Un campo personalizado (`extra_values`) con un tipo que no coincide con su `data_type` (ej. texto en un `number`). | Si el valor no es numérico, se escribe como texto. Nunca 500. |
| El nombre de la línea tiene caracteres inválidos para nombre de archivo u hoja. | Se sanitizan con las reglas de la sección Endpoint y del título de la hoja. |
| `Line.capture_type` con un valor fuera del enum. | El cast del modelo ya falla al leerlo. El error llega como 500 vía `ResponseHandler::error`, igual que en el resto del sistema. |
| Si el frontend llama con `responseType: 'json'`, el binario se corrompe. | El frontend debe pedir `blob`. Los errores (403/404/500) llegan como JSON y se leen desde el blob. |

---

## Lo que **no** está en esta spec

- Producto semielaborado.
- Tabla lateral de GRN.
- Tripulación y % de rotación.
- Leyenda y colores de tarimas.
- Tiempos separados por área y su tipo.
- Persistir daños de material, tipo de proceso, auditor u horas por área.
- Varias tareas en un archivo.
- Asignación del permiso a usuarios.
- Tests automatizados.
