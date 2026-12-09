# SPEC 24 — Devoluciones de material de empaque por tareas incompletas

> **Estado:** Implementado
> **Depende de:** SPEC 02, SPEC 05
> **Fecha:** 2026-12-09
> **Objetivo:** Cuando una `WeeklyPlanTask` finaliza con menos cajas de las planificadas, avisar por correo cuánto material de empaque se debe devolver y exponer endpoints para consultar lo entregado (lote y destino) y registrar la devolución como `PackingMaterialTransaction` de tipo 2.

---

## Por qué existe esta spec

Hoy `PackingMaterialTransaction.type` solo toma el valor `1` (entrega). Bodega entrega el material calculado con `GET /weekly-plan-tasks/{id}/packingMaterialItems` (`boxes × presentation / lbs_per_item`). Si la tarea termina con menos cajas (ej. 250 planificadas, 200 producidas), el material sobrante queda en planta sin registro.

Esta spec agrega el flujo inverso:

1. Producción finaliza la tarea (`POST /weekly-plan-tasks/{id}/end`).
2. Si `produced_boxes < boxes`, la línea no es `product` y hubo al menos una entrega, se envía un correo a bodega con lo que se debe devolver por material.
3. En el frontend, el usuario abre la devolución. El frontend llama `GET /weekly-plan-tasks/{id}/packingMaterialReturnItems`, que devuelve una fila por item entregado (lote, destino, material, cantidad entregada, cantidad sugerida a devolver).
4. El usuario ajusta cantidades, firma y envía `POST /weekly-plan-tasks/{id}/packingMaterialReturn`. Se crea una `PackingMaterialTransaction` con `type = 2` y sus items.

---

## Alcance

**Dentro:**

- Enum `App\Enums\PackingMaterialTransactionType` (`Delivery = 1`, `Return = 2`) y cast de `type` en `PackingMaterialTransaction`.
- Relación `WeeklyPlanTask::packingMaterialTransactions()`.
- Calculadora `App\Calculators\PackingMaterialReturnCalculator`.
- `GET /weekly-plan-tasks/{id}/packingMaterialReturnItems` (permiso `weekly-plan-tasks.view`).
- `POST /weekly-plan-tasks/{id}/packingMaterialReturn` (permiso `packing-material-transactions.manage`).
- Correo `App\Mail\PackingMaterialReturnRequired` al finalizar una tarea incompleta, a una lista nueva de destinatarios (`MAIL_PACKING_MATERIAL_RETURN_RECIPIENTS`).
- `POST /packing-material-transactions` solo acepta `type = 1`.
- Documentación en `public/openapi.yaml` y `references/route-permissions.md`.

**Fuera de alcance:**

- Más de una devolución por tarea o devoluciones parciales sucesivas.
- Devoluciones sin tarea asociada (`weekly_plan_task_id` nulo).
- Devoluciones para líneas `capture_type = product` (cierran con `produced_boxes = 0`, ver Decisiones).
- Inventario o saldo de bodega por lote.
- Editar o anular una devolución desde un endpoint propio (se usa el CRUD existente de `/packing-material-transactions`).
- Correo encolado (`ShouldQueue`). El envío es síncrono, igual que SPEC 02.
- Cambiar el `status` de la tarea al registrar la devolución.
- Exportar devoluciones a Excel.
- Tests automatizados. El repositorio sigue sin carpeta `tests/`.

---

## Modelo de datos

No hay migraciones. La columna `packing_material_transactions.type` (`integer`, default `1`) ya existe.

### `App\Enums\PackingMaterialTransactionType`

```php
enum PackingMaterialTransactionType: int
{
    case Delivery = 1;
    case Return = 2;
}
```

### `PackingMaterialTransaction`

- `casts`: `'type' => PackingMaterialTransactionType::class`.
- `PackingMaterialTransactionResource` devuelve `'type' => $this->type->value` (el JSON sigue siendo `1` / `2`).
- `PackingMaterialTransactionsService::createPackingMaterialTransaction` compara contra `PackingMaterialTransactionType::Delivery` para mover la tarea a `status = 2` (comportamiento actual intacto).
- `CreatePackingMaterialTransactionRequest`: `type` pasa a `['required', 'integer', 'in:1']`, mensaje `El tipo de transacción debe ser entrega. Las devoluciones se registran desde la tarea.`
- El filtro `?type=` del listado sigue funcionando sin cambios.

### `WeeklyPlanTask::packingMaterialTransactions()`

```php
public function packingMaterialTransactions()
{
    return $this->hasMany(PackingMaterialTransaction::class);
}
```

### `App\Calculators\PackingMaterialReturnCalculator`

Cálculo puro, inyectado en los Services. Entrada: la `WeeklyPlanTask` con `performance.sku.packingMaterialItems.item`, `performance.line` y los items de sus transacciones `Delivery` (`packingMaterialTransactions.items.packingMaterial`) cargados.

Reglas:

- `missing_boxes = max(boxes − (produced_boxes ?? 0), 0)`.
- Por cada material de la receta del SKU: `return_total = missing_boxes × presentation / lbs_per_item`, redondeado a 2 decimales. `lbs_per_item` `null` o `0` → `0`. `presentation` `null` → `0`.
- Items entregados = items de todas las transacciones `Delivery` de la tarea.
- Asignación por material: se recorren sus items entregados de `id` mayor a menor (último lote entregado primero). Cada item recibe `quantity = min(restante, delivered_quantity)`; el restante baja en esa cantidad. Así la sugerencia nunca supera lo entregado.
- Un material entregado que no está en la receta recibe `quantity = 0`.
- Un material de la receta que no se entregó no genera fila.

Métodos:

```php
/** @return array{missing_boxes: float, rows: array<int, array{item: PackingMaterialTransactionItem, delivered_quantity: float, quantity: float}>} */
public function calculate(WeeklyPlanTask $task): array;
```

`rows` va en orden de `id` ascendente del item entregado. El Service devuelve este arreglo crudo; el Resource lo formatea.

### Endpoint `GET /weekly-plan-tasks/{id}/packingMaterialReturnItems`

```text
Middleware: jwt.auth, permission:weekly-plan-tasks.view
Controller: WeeklyPlanTasksController::packingMaterialReturnItems
Service:    WeeklyPlanTasksService::getPackingMaterialReturnItemsByTaskId(string $id): array
Resource:   App\Http\Resources\WeeklyPlanTasks\WeeklyPlanTaskPackingMaterialReturnItemResource
Mensaje:    'Materiales a devolver obtenidos correctamente'
```

Validaciones del Service, en este orden (todas `BadRequestError` salvo la primera):

| Caso | Respuesta |
| ---- | --------- |
| Tarea no existe | 404 (`getWeeklyPlanTaskById`) |
| Tarea sin SKU | 404 `La tarea del plan semanal no tiene un SKU asociado` (igual que `getPackingMaterialItemsByTaskId`) |
| `status` ≠ `WeeklyPlanTask::STATUS_FINISHED` | 400 `Solo se pueden consultar devoluciones de una tarea finalizada` |
| Línea `capture_type = product` | 400 `La línea de la tarea no admite devoluciones de material de empaque` |
| Ya existe una transacción `Return` para la tarea | 400 `La tarea ya tiene una devolución de material de empaque registrada` |
| Sin transacciones `Delivery` | 400 `La tarea no tiene entregas de material de empaque registradas` |
| OK | 200 |

Respuesta (`data`), una fila por item entregado:

```json
[
  {
    "pm_transaction_item_id": 31,
    "lote": "L-2026-118",
    "destination": "Línea 3",
    "packing_material_id": 7,
    "packing_material_name": "Caja 10 lb",
    "packing_material_code": "CJ-010",
    "delivered_quantity": 250,
    "quantity": 50
  }
]
```

`quantity` es la sugerencia a devolver (puede ser `0`). Una tarea que produjo `≥ boxes` responde 200 con todas las `quantity` en `0`.

### Endpoint `POST /weekly-plan-tasks/{id}/packingMaterialReturn`

```text
Middleware: jwt.auth, permission:packing-material-transactions.manage
Controller: PackingMaterialTransactionsController::createReturn
Service:    PackingMaterialTransactionsService::createPackingMaterialReturn(string $taskId, array $data)
Request:    App\Http\Requests\PackingMaterialTransactions\CreatePackingMaterialReturnRequest
Mensaje:    'Devolución de material de empaque registrada correctamente', 201
```

`PackingMaterialTransactionsService` recibe `WeeklyPlanTasksServiceInterface` por constructor para reusar `getWeeklyPlanTaskById`.

Body (`multipart/form-data`, mismos campos que la entrega salvo `type` y `weekly_plan_task_id`, que los pone el Service):

| Campo | Reglas |
| ----- | ------ |
| `reference` | required, string |
| `responsable` | required, string |
| `observations` | nullable, string |
| `responsable_signature` | required, image, png, max 1024 |
| `user_signature` | required, image, png, max 1024 |
| `items` | required, array, min:1 |
| `items.*.quantity` | required, numeric, gt:0 |
| `items.*.lote` | required, string |
| `items.*.destination` | nullable, string |
| `items.*.packing_material_id` | required, integer, exists:packing_materials,id |

Mensajes en español, mismo estilo que `CreatePackingMaterialTransactionRequest`.

Validaciones del Service (después del FormRequest):

- Tarea no existe → 404.
- `status` ≠ `STATUS_FINISHED`, línea `product`, devolución ya existente o sin entregas → mismos 400 que el GET.
- Cada par (`packing_material_id`, `lote`) del body debe existir en los items `Delivery` de la tarea. Si no → 400 con un mensaje por item: `Item {n}: el material {code} con lote {lote} no fue entregado para esta tarea`.
- Por par (`packing_material_id`, `lote`), la suma de `quantity` del body ≤ suma entregada de ese par. Si no → 400: `Item {n}: la cantidad a devolver ({x}) supera lo entregado ({y}) para el material {code} lote {lote}`.
- Se juntan todos los errores por item y se lanza un único `BadRequestError`.
- La cantidad no se limita a la sugerencia del calculador.

Escritura:

- Firmas a S3 con el `uploadSignature` existente; si falla la transacción se borran (igual que la entrega).
- `DB::transaction`: crea `PackingMaterialTransaction` (`type = Return`, `weekly_plan_task_id = {id}`, `user_id = auth()->id()`) y sus `PackingMaterialTransactionItem`.
- La comprobación "ya existe devolución" se repite dentro de la transacción con `lockForUpdate()` sobre la tarea para evitar dos devoluciones simultáneas.
- No cambia el `status` de la tarea.

### Correo `App\Mail\PackingMaterialReturnRequired`

Configuración:

- `.env.example`: `MAIL_PACKING_MATERIAL_RETURN_RECIPIENTS=` (lista separada por comas).
- `config/mail.php`: `packing_material_return_recipients`, parseada igual que `weekly_plan_task_recipients`.
- `MailHandler::notifyPackingMaterialReturnRecipients(Mailable $mailable): void`: mismas garantías que `notifyWeeklyPlanTaskRecipients` (sale en silencio sin destinatarios, nunca propaga errores, los escribe en el log). Ambos métodos comparten un helper privado `send(array $recipients, Mailable $mailable)`.

Disparo: al final de `WeeklyPlanTasksService::endWeeklyPlanTask`, después de guardar la tarea en `status = 5`. Se envía solo si se cumplen todas:

- La línea no es `capture_type = product`.
- `produced_boxes < boxes`.
- La tarea tiene al menos una transacción `Delivery`.
- Hay al menos un material con `quantity > 0` según el calculador.

Un error al calcular o enviar el correo nunca hace fallar el cierre de la tarea (se registra en el log).

Contenido (`resources/views/emails/packing-material-return-required.blade.php`, mismo estilo y logo que `weekly-plan-task-changed`):

- Asunto: `Devolución de material de empaque pendiente — tarea #{id}`.
- Encabezado: plan (`Semana {week} · {year}`), línea, producto (`sku.product_name`), fecha de operación.
- Cajas planificadas, cajas producidas, cajas faltantes.
- Tabla agrupada por material (suma de las filas del calculador): código, nombre, entregado, a devolver. Solo materiales con a devolver `> 0`.
- Cantidades con 2 decimales.

---

## Plan de implementación

Cada paso deja el sistema funcional y es commiteable por separado.

1. **Enum y cast.** Crear `PackingMaterialTransactionType`; cast en el modelo; `type->value` en `PackingMaterialTransactionResource`; comparación con el enum en `createPackingMaterialTransaction`. Verificación: `GET /packing-material-transactions` sigue devolviendo `type: 1`.
2. **Restringir la entrega.** `CreatePackingMaterialTransactionRequest`: `type` `in:1` con su mensaje. Verificación: `POST /packing-material-transactions` con `type=2` → 422.
3. **Relación.** `WeeklyPlanTask::packingMaterialTransactions()`.
4. **Calculadora.** `PackingMaterialReturnCalculator::calculate`. Verificación en tinker: tarea 250/200 con una entrega de 250 cajas → `quantity` = 50 cajas de material por item; dos lotes del mismo material asignan desde el último.
5. **GET.** Interface + Service (`getPackingMaterialReturnItemsByTaskId` con sus validaciones y eager loading), Resource, controller y ruta en `routes/weeklyplantasks.php` (grupo `// FUNCTIONALITYS`).
6. **Request de devolución.** `CreatePackingMaterialReturnRequest`.
7. **POST.** Inyectar `WeeklyPlanTasksServiceInterface` en `PackingMaterialTransactionsService`; `createPackingMaterialReturn` en Interface y Service; `createReturn` en el controller; ruta en `routes/weeklyplantasks.php`. Verificación: `php artisan route:list --path=weekly-plan-tasks` muestra las dos rutas.
8. **Config de correo.** Variable en `.env.example`, clave en `config/mail.php`, método en `MailHandler`.
9. **Mailable y vista.** `PackingMaterialReturnRequired` y su Blade.
10. **Disparo.** Llamada al final de `endWeeklyPlanTask` con las condiciones descritas, envuelta para no romper el cierre.
11. **Documentación.** `public/openapi.yaml` (dos paths nuevos, `type` `enum: [1]` en la creación de transacciones) y `references/route-permissions.md`.
12. `vendor/bin/pint --dirty --format agent`.

---

## Criterios de aceptación

- [X] `GET /packing-material-transactions` devuelve `type` como entero `1` o `2`.
- [X] `POST /packing-material-transactions` con `type=2` responde 422 con el mensaje en español; con `type=1` sigue creando la entrega y mueve la tarea a `status = 2`.
- [X] `GET /weekly-plan-tasks/{id}/packingMaterialReturnItems` de una tarea finalizada 250/200 con una entrega devuelve una fila por item entregado con `lote`, `destination`, `delivered_quantity` y `quantity = 50 × presentation / lbs_per_item` (2 decimales).
- [X] Con dos lotes del mismo material, `quantity` se asigna primero al item de `id` mayor y ningún item supera su `delivered_quantity`.
- [X] Una tarea finalizada con `produced_boxes ≥ boxes` responde 200 con todas las `quantity` en `0`.
- [X] `lbs_per_item` `null` o `0` deja `quantity = 0` sin error 500.
- [X] El GET responde 400 con el mensaje indicado para: tarea no finalizada, línea `product`, devolución ya registrada, sin entregas. Tarea inexistente → 404.
- [X] `POST /weekly-plan-tasks/{id}/packingMaterialReturn` válido responde 201 y crea una transacción `type = 2` con `weekly_plan_task_id = {id}` y sus items; el `status` de la tarea no cambia.
- [X] Un segundo POST para la misma tarea responde 400 `La tarea ya tiene una devolución de material de empaque registrada`.
- [X] Un item con lote o material no entregado, o con cantidad mayor a lo entregado para ese par, responde 400 con un mensaje por item que indica el número de item; no se crea nada ni quedan firmas en S3.
- [X] Un usuario sin `packing-material-transactions.manage` recibe 403 en el POST; sin `weekly-plan-tasks.view` recibe 403 en el GET; admin pasa en ambos.
- [X] Al finalizar una tarea `pallet` o `lot` con `produced_boxes < boxes` y al menos una entrega, llega un correo a `MAIL_PACKING_MATERIAL_RETURN_RECIPIENTS` con cajas planificadas/producidas/faltantes y la tabla por material.
- [X] No se envía correo si: la línea es `product`, `produced_boxes ≥ boxes`, no hay entregas, o la variable de destinatarios está vacía.
- [X] Si el envío del correo falla, `POST /weekly-plan-tasks/{id}/end` responde igual que antes y el error queda en el log.
- [X] `public/openapi.yaml` documenta ambos endpoints y la restricción de `type`.
- [X] `vendor/bin/pint --dirty --format agent` no reporta cambios pendientes.

---

## Decisiones

- **Sí:** cantidad a devolver = cajas faltantes × receta (`(boxes − produced_boxes) × presentation / lbs_per_item`). Elegido por el usuario.
- **No:** entregado − consumo real. Descartado por el usuario.
- **Sí:** la sugerencia se topa a lo entregado y se asigna del último lote al primero. Evita sugerir devolver material que nunca salió de bodega.
- **Sí:** correo al finalizar la tarea, a una lista nueva `MAIL_PACKING_MATERIAL_RETURN_RECIPIENTS`. Elegido por el usuario (bodega no es la misma lista que planificación).
- **Sí:** el correo no se envía si no hubo entregas. Elegido por el usuario.
- **Sí:** se excluyen las líneas `product` del correo (elegido por el usuario) y también del GET/POST. Cierran con `produced_boxes = 0`, así que el cálculo pediría devolver todo; mantener el mismo criterio en los tres puntos evita sugerencias falsas.
- **Sí:** endpoint propio `POST /weekly-plan-tasks/{id}/packingMaterialReturn` que fuerza `type = 2`. Elegido por el usuario.
- **No:** reusar `POST /packing-material-transactions` con `type=2`. Mezclaría validaciones condicionales en la entrega.
- **Sí:** `POST /packing-material-transactions` solo acepta `type = 1`. Deja un único camino para crear devoluciones con sus validaciones.
- **Sí:** el POST vive en `PackingMaterialTransactionsController`/`Service` (reusa `uploadSignature`); la ruta va en `routes/weeklyplantasks.php` por ser sub-recurso de la tarea.
- **Sí:** el GET vive en `WeeklyPlanTasksController`, igual que `packingMaterialItems`.
- **Sí:** GET con una fila por item entregado. Elegido por el usuario.
- **Sí:** validaciones del POST: tarea finalizada, una sola devolución, par material+lote entregado, cantidad ≤ entregada. Elegido por el usuario.
- **Sí:** la cantidad del POST no se limita a la sugerencia; solo a lo entregado. Elegido por el usuario.
- **Sí:** GET responde 400 si la tarea no está finalizada o ya tiene devolución. Elegido por el usuario.
- **Sí:** permisos existentes: `weekly-plan-tasks.view` (GET) y `packing-material-transactions.manage` (POST). Elegido por el usuario.
- **Sí:** enum `PackingMaterialTransactionType` con cast. Elegido por el usuario.
- **Sí:** la devolución no cambia el `status` de la tarea. La tarea ya está en `5`.
- **Sí:** cálculo en `app/Calculators/`, consistente con la convención del proyecto.
- **No:** tests automatizados. Consistente con SPEC 21–23; verificación manual.

---

## Riesgos

| Riesgo | Mitigación |
| ------ | ---------- |
| Transacciones existentes con un `type` distinto de 1/2 rompen el cast del enum. | Antes del paso 1 revisar `SELECT DISTINCT type FROM packing_material_transactions`. Si aparece otro valor, detener y decidir con el usuario. |
| El frontend actual envía `type` distinto de 1 al crear entregas. | Verificar el frontend antes del paso 2; el 422 trae mensaje claro. |
| Dos POST simultáneos crean dos devoluciones. | Re-chequeo dentro de `DB::transaction` con `lockForUpdate()` sobre la tarea. |
| La fórmula de receta se duplica entre `WeeklyPlanTaskPackingMaterialItemResource`, SPEC 22, SPEC 23 y esta calculadora. | Si cambia, actualizar todos. Esta calculadora sí tolera `lbs_per_item` 0. |
| En líneas `lot`, `produced_boxes` se deriva de libras (`trimmed_lbs / presentation`) y puede ser decimal. | `missing_boxes` es `float`; las cantidades se redondean a 2 decimales. |
| Un fallo del correo hace fallar el cierre de la tarea. | `MailHandler` captura y loguea; el cálculo previo al envío va en `try/catch` con log. |
| El mismo lote se entregó en varias transacciones de la tarea. | La validación del POST suma por par material+lote. |

---

## Lo que **no** está en esta spec

- Varias devoluciones por tarea.
- Devoluciones sin tarea.
- Devoluciones para líneas `product`.
- Inventario de bodega por lote.
- Correo encolado.
- Cambio de `status` por la devolución.
- Exportación a Excel de devoluciones.
- Tests automatizados.
