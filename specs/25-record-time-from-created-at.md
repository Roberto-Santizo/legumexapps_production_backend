# SPEC 25 — Hora de las tomas desde `created_at`

> **Estado:** Implementado
> **Depende de:** SPEC 08, SPEC 09, SPEC 10, SPEC 11, SPEC 23
> **Fecha:** 2026-12-10
> **Objetivo:** Eliminar el campo de captura "Hora" (`recorded_at`) que se llenaba a mano; la hora de cada toma es la de creación del registro.

---

## Cambios

- Migración `remove_recorded_at_capture_field`: borra los `line_fields` y `capture_fields` con `key = recorded_at` y elimina la columna `recorded_at` de `weekly_plan_task_performance_records` y `weekly_plan_task_lot_records`. La hora manual histórica se pierde.
- `WeeklyPlanTaskPerformanceRecord` / `WeeklyPlanTaskLotRecord`: `recorded_at` fuera de `Fillable` y `SYSTEM_KEYS`. Enviar `values.recorded_at` ahora → 422 (clave no asignada a la línea).
- Resources de los 3 records (pallet, lot, product): `recorded_at` = `created_at` en `H:i` (solo lectura).
- Export "Control de Producción": primera columna fija `HORA` (`created_at` de la toma) para todo `capture_type`.
- Seeders (`CaptureFieldsSeeder`, catálogo JSON, `OperationSeeder`) sin `recorded_at`.
- `public/openapi.yaml` actualizado.

## Criterios de aceptación

- [X] No existe `capture_fields.key = recorded_at` ni las columnas `recorded_at`.
- [X] Crear un record pallet/lot sin `recorded_at` → 201 con `recorded_at` = hora actual.
- [X] Records de producto exponen `recorded_at`.
- [X] Export incluye columna `HORA`.
