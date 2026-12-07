# SPEC 22 — Exportar a Excel los materiales de empaque de un plan semanal

> **Estado:** Implementado
> **Depende de:** SPEC 21
> **Fecha:** 2026-12-07
> **Objetivo:** Exponer `GET /weekly-plans/{id}/exportPackingMaterialItems`, que descarga un `.xlsx` con una fila por cada item de empaque de cada `WeeklyPlanTask` del `WeeklyPlan` indicado.

---

## Por qué existe esta spec

Hoy los materiales de empaque solo se consultan por tarea y en JSON (`GET /weekly-plan-tasks/{id}/packingMaterialItems`). Producción/bodega necesita ver en un solo archivo todos los materiales que requiere el plan completo.

El archivo reusa el cálculo de `WeeklyPlanTaskPackingMaterialItemResource` (cantidad = `boxes × presentation / lbs_per_item`, destino = nombre de la línea), aplicado a todas las tareas del plan.

Flujo del usuario:

1. En el frontend, el usuario abre un plan semanal y pulsa "Exportar materiales de empaque".
2. El frontend llama `GET /weekly-plans/{weeklyPlanId}/exportPackingMaterialItems` con el JWT.
3. El navegador descarga `Materiales de Empaque {week}-{year}.xlsx`.

---

## Alcance

**Dentro:**

- Ruta `GET /weekly-plans/{id}/exportPackingMaterialItems` en `routes/weeklyplans.php`, grupo `// FUNCTIONALITYS`, permiso `weekly-plans.view`.
- `WeeklyPlansServiceInterface` / `WeeklyPlansService::getWeeklyPlanPackingMaterialItemsForExport`.
- Clase `App\Exports\WeeklyPlanPackingMaterialItemsExport` (`maatwebsite/excel`, carpeta `app/Exports/` creada en SPEC 21).
- `WeeklyPlansController::exportPackingMaterialItems`.
- Documentación en `public/openapi.yaml`.

**Fuera de alcance:**

- Hoja de resumen agrupado por material (suma de cantidades).
- Filtros (status, línea, fecha). Se exportan todas las tareas del plan.
- Columna `lote` (siempre vacía en el Resource), `packing_material_id`, `lbs_per_item`, cajas, línea o cliente como columnas.
- Cambios a `GET /weekly-plan-tasks/{id}/packingMaterialItems` o a `WeeklyPlanTaskPackingMaterialItemResource`.
- CORS: `Content-Disposition` ya está expuesto desde SPEC 21.
- Exportar borradores (`DraftWeeklyPlan`), CSV o guardado en S3.
- Tests automatizados. El repositorio sigue sin carpeta `tests/`.

---

## Modelo de datos

No hay migraciones, tablas ni relaciones nuevas. Se usan las existentes: `WeeklyPlanTask.performance` → `sku.packingMaterialItems.item` y `performance.line`.

### Endpoint

```text
GET /weekly-plans/{id}/exportPackingMaterialItems
Middleware: jwt.auth, permission:weekly-plans.view
```

| Caso | Respuesta |
| ---- | --------- |
| Plan existe (con o sin items) | 200, binario `.xlsx`, `Content-Disposition: attachment; filename="Materiales de Empaque {week}-{year}.xlsx"` |
| Plan no existe | 404 JSON vía `ResponseHandler::error` (`NotFoundError` existente de `getWeeklyPlanById`) |
| Sin JWT / sin permiso | 401 / 403 de los middlewares |
| Cualquier otro error | 500 JSON vía `ResponseHandler::error` |

Un plan sin tareas, o cuyas tareas no tienen items, devuelve un archivo con solo la fila de encabezados.

### `WeeklyPlansService::getWeeklyPlanPackingMaterialItemsForExport(string $id): array`

Devuelve datos crudos, sin formato:

```php
[
    'plan'  => WeeklyPlan,                         // para week/year del nombre de archivo
    'tasks' => Collection<int, WeeklyPlanTask>,    // sin ordenar; el orden de filas lo define el Export
]
```

- Reusa `getWeeklyPlanById($id)` (404 si no existe).
- Todas las tareas del plan, cualquier `status`, incluidas las que no tienen `operation_date`.
- Eager loading: `performance.sku.packingMaterialItems.item`, `performance.line`.
- No lanza error si una tarea no tiene SKU o receta (a diferencia de `getPackingMaterialItemsByTaskId`).

### `App\Exports\WeeklyPlanPackingMaterialItemsExport`

Implementa `FromCollection`, `WithHeadings`, `WithMapping`, `WithColumnFormatting`, `WithStyles`, `WithStrictNullComparison`, `ShouldAutoSize`. Recibe la colección de tareas por constructor. Todo el formateo de salida vive aquí.

`collection()` aplana tareas → filas (una por cada `packingMaterialItem` del SKU de cada tarea) y las ordena. Tareas sin `performance`, sin `sku` o sin items no generan filas.

Columnas, en este orden:

| Col | Encabezado | Origen | Tipo de celda |
| --- | ---------- | ------ | ------------- |
| A | SKU | `performance.sku.code` | Texto |
| B | DESCRIPCIÓN | `performance.sku.product_name` | Texto |
| C | FECHA DE PLANIFICACIÓN | `operation_date` de la tarea | Fecha Excel `dd-mm-yyyy`; texto `SIN PROGRAMACIÓN` si es `null` |
| D | CÓDIGO MATERIAL | `item.code` | Texto |
| E | MATERIAL | `item.name` | Texto |
| F | CANTIDAD | `boxes × sku.presentation / lbs_per_item`, redondeado a 2 decimales | Número `0.00`; vacío si `lbs_per_item` es `null` o `0` |
| G | DESTINO | `performance.line.name` | Texto |

Orden de filas (en el orden de las columnas): SKU → DESCRIPCIÓN → FECHA DE PLANIFICACIÓN (ascendente, sin fecha al final) → CÓDIGO MATERIAL → MATERIAL → CANTIDAD → DESTINO. Desempate final por id de tarea para que el orden sea estable.

Reglas:

- La fórmula de F es la misma de `WeeklyPlanTaskPackingMaterialItemResource` (`quantity`). Si `presentation` es `null` se toma como `0`. Se escribe como valor, sin fórmulas de Excel.
- Un valor `null` (salvo la fecha) queda como celda vacía, nunca `0`.
- Encabezados con el mismo estilo de `WeeklyPlanTasksExport` (negrita, relleno, centrado, bordes, autofiltro, fila 1 congelada). Columnas autoajustadas.

### `WeeklyPlansController::exportPackingMaterialItems`

```php
public function exportPackingMaterialItems(string $id, WeeklyPlansServiceInterface $service)
{
    try {
        $data = $service->getWeeklyPlanPackingMaterialItemsForExport($id);
        $plan = $data['plan'];

        return Excel::download(
            new WeeklyPlanPackingMaterialItemsExport($data['tasks']),
            "Materiales de Empaque {$plan->week}-{$plan->year}.xlsx"
        );
    } catch (\Throwable $th) {
        return ResponseHandler::error($th);
    }
}
```

Misma excepción documentada que SPEC 21: la respuesta exitosa es el binario, no `ResponseHandler::success`.

---

## Plan de implementación

Cada paso deja el sistema funcional y es commiteable por separado.

1. **Service.** `getWeeklyPlanPackingMaterialItemsForExport` en Interface y Service (`#[Override]`), con eager loading. Verificación en tinker: devuelve `plan` y `tasks` con `performance.sku.packingMaterialItems.item` cargado; id inexistente lanza `NotFoundError`.
2. **Export.** Crear `app/Exports/WeeklyPlanPackingMaterialItemsExport.php` con aplanado, orden, las 7 columnas, formatos y estilos.
3. **Controller y ruta.** `exportPackingMaterialItems` en `WeeklyPlansController`; ruta en `routes/weeklyplans.php` (grupo `// FUNCTIONALITYS`). Verificación: `php artisan route:list --path=weekly-plans` muestra `GET weekly-plans/{id}/exportPackingMaterialItems`.
4. **Documentación.** `public/openapi.yaml`: path `/weekly-plans/{id}/exportPackingMaterialItems`, respuesta 200 `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet` (binary), 404.
5. `vendor/bin/pint --dirty --format agent`.

---

## Criterios de aceptación

- [X] `GET /weekly-plans/{id}/exportPackingMaterialItems` con un plan existente responde 200 con `Content-Type` `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`.
- [X] El `Content-Disposition` trae `Materiales de Empaque {week}-{year}.xlsx` con la semana y año del plan.
- [X] El archivo abre en Excel con una hoja y encabezados A–G en el orden de esta spec, con el mismo estilo de encabezado que el export de SPEC 21.
- [X] El número de filas de datos es igual a la suma, sobre las tareas del plan, de la cantidad de `packingMaterialItems` del SKU de cada tarea.
- [X] Ninguna fila trae tareas de otro plan; se incluyen tareas de cualquier `status` y sin `operation_date`.
- [X] Tareas sin SKU o con SKU sin items no generan filas ni error.
- [X] La columna C es fecha real de Excel (`dd-mm-yyyy`); las tareas sin fecha muestran `SIN PROGRAMACIÓN`.
- [X] Las filas están ordenadas por SKU, descripción, fecha (sin fecha al final), código de material, material, cantidad, destino.
- [X] La columna F es numérica (se puede sumar en Excel); queda vacía cuando `lbs_per_item` es `null` o `0`, sin error 500.
- [X] Para una tarea cualquiera, las filas de esa tarea coinciden (código, nombre, `quantity` a 2 decimales, `destination`) con `GET /weekly-plan-tasks/{id}/packingMaterialItems`.
- [X] Plan sin tareas o sin items → 200 con solo la fila de encabezados.
- [X] Plan inexistente → 404 JSON con el mensaje de `getWeeklyPlanById`.
- [X] Sin JWT → 401; usuario sin `weekly-plans.view` → 403.
- [X] El número de consultas no crece con la cantidad de tareas (sin N+1).
- [X] `public/openapi.yaml` documenta el endpoint.
- [X] `vendor/bin/pint --dirty --format agent` no reporta cambios pendientes.

---

## Decisiones

- **Sí:** una fila por tarea × item (detalle). Elegido por el usuario.
- **No:** agrupar por material ni hoja de resumen. Se puede hacer con tabla dinámica en Excel; si se necesita, va en otra spec.
- **Sí:** ruta `GET /weekly-plans/{id}/exportPackingMaterialItems` con permiso `weekly-plans.view`, el `weeklyPlanId` como path param. Elegido por el usuario; mismo patrón que SPEC 21.
- **No:** `GET /weekly-plan-tasks/exportPackingMaterialItems?weeklyPlanId=`.
- **Sí:** todas las tareas del plan, cualquier status, sin filtros. Elegido por el usuario.
- **Sí:** tareas sin SKU/receta se omiten; `lbs_per_item` `null`/`0` deja CANTIDAD vacía. Elegido por el usuario; nunca 500 por datos incompletos.
- **Sí:** columnas SKU, DESCRIPCIÓN, FECHA DE PLANIFICACIÓN, CÓDIGO MATERIAL, MATERIAL, CANTIDAD, DESTINO. Elegido por el usuario.
- **Sí:** FECHA DE PLANIFICACIÓN = `operation_date` de la tarea (única fecha de planificación por tarea).
- **Sí:** DESTINO = nombre de la línea, igual que `destination` del Resource (no el campo `destination` de la tarea).
- **Sí:** CANTIDAD decimal `0.00`, mismo valor que el JSON. Elegido por el usuario.
- **No:** redondear CANTIDAD hacia arriba. Divergiría del JSON.
- **Sí:** orden de filas en el orden de las columnas. Elegido por el usuario. Desempate por id de tarea.
- **Sí:** nombre `Materiales de Empaque {week}-{year}.xlsx`. Elegido por el usuario.
- **Sí:** el aplanado y orden de filas viven en la clase Export; el Service devuelve modelos crudos. Respeta "formateo en Resources, no en Services".
- **Sí:** recalcular `quantity` en el Export en lugar de llamar al Resource (el Resource trabaja por tarea y no tolera `lbs_per_item` 0).
- **Sí:** mismo estilo de encabezados que `WeeklyPlanTasksExport`.
- **No:** tests automatizados. Consistente con SPEC 21; verificación manual.

---

## Riesgos

| Riesgo | Mitigación |
| ------ | ---------- |
| La fórmula de cantidad se duplica entre el Resource y el Export y puede divergir. | Criterio de aceptación que compara ambas salidas. Si cambia, actualizar las dos. |
| `lbs_per_item` en 0 provoca división por cero (el Resource actual no lo protege). | El Export deja la celda vacía. El endpoint JSON queda fuera de alcance. |
| Estilos de encabezado duplicados entre los dos Exports. | Aceptable con dos clases; si aparece un tercer export, extraer a un trait en `app/Exports/Concerns/`. |
| Si el frontend llama con `responseType: 'json'`, el binario se corrompe. | El frontend debe pedir `blob`; errores (404/500) llegan como JSON y se leen desde el blob. |
| Planes grandes × recetas largas cargan todo en memoria. | Decenas a pocos cientos de tareas × pocos items; aceptable. Chunking fuera de alcance. |

---

## Lo que **no** está en esta spec

- Resumen agrupado por material.
- Filtros por status, línea o fecha.
- Columnas lote, id de material, lbs por item, cajas, cliente.
- Cambios al endpoint JSON `packingMaterialItems`.
- Export de borradores, generación en cola o S3.
- Tests automatizados.
