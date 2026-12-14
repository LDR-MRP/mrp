# Bitácora de sesiones — Módulo de Servicios

Cada sesión de agente agrega una entrada **al inicio** de esta lista, en máximo 8 líneas:
- Fecha y hora · sesión (A backend o B frontend) · tareas (IDs del backlog)
- Archivos creados o modificados
- Cómo se verificó (`php -l`, curl, pantalla)
- Pendientes o dudas para la siguiente sesión

---

## 2026-12-14 15:30 (America/Mexico_City) · A backend · Corrección de firma autorizada
- Modificados `Enums/ServiceOrderActionEnum.php`, `pruebas/test_enums.php` y esta bitácora.
- Renombrado el método de orígenes a `fromStatuses(): array`, incluidos `allowedFor()` y todos sus usos; `from()`/`tryFrom()` permanecen nativos, sin sobrescribir ni envolver.
- Verificación: `docker exec mrp-app php -l` correcto en ambos PHP modificados; `docker exec mrp-app php Docs/desarrollo/servicios/pruebas/test_enums.php` OK, 259 comprobaciones sin BD.
- Confirmados 14 acciones, 10 estatus y 8 orígenes de cancelar; 3 transiciones válidas y 3 inválidas, matriz completa, checklists y conversiones nativas válidas e inválidas.
- Resuelto el bloqueo de la entrada anterior. Pendiente únicamente el TODO VIN de marca/modelo/color ya registrado; sin cambios en RoleEnum ni commit.

## 2026-12-14 15:26 (America/Mexico_City) · A backend · Enums, política y modelos
- Creados `Enums/ServiceOrderStatusEnum.php`, `ServiceOrderActionEnum.php`, `ServiceTypeEnum.php` y `ServiceChecklistEnum.php`.
- Creados `Services/ServiceOrderPolicy.php`, `Models/Srv_{orden,alcance,inspeccion,evidencia,vinConsulta}Model.php` y `pruebas/test_enums.php`.
- Verificación: `docker exec mrp-app php -l` correcto en los 11 archivos PHP nuevos.
- Bloqueo de ejecución: PHP reserva `from()` en enums respaldados por string; la prueba falla al cargar `ServiceOrderActionEnum`. Pendiente decidir el cambio de firma solicitado a Cristian.
- TODO VIN: confirmar la relación completa de marca/modelo/color con WMS y catálogos; por ahora `findByVin()` devuelve solo `numero_serie`, comparado contra un parámetro.
- Sin consultas a BD ni cambios en RoleEnum; pendiente completar la prueba tras resolver la firma.

## 2026-12-14 · Preparación (Cristian)
- Rama `feature/servicios-mvp` desde `dev`. Contexto del módulo en `Docs/desarrollo/servicios/`.
- Tablas creadas con `migrations/srv_001_ddl.sql`; módulos y permisos con `srv_002_modulos_permisos.sql`; constantes `SRV_SERVICIOS` y `SRV_ORDENES` en Config.

## 2026-12-14 · Hallazgo de BD (Cristian)
- Cotejamientos mixtos: `rol` usa utf8mb4_swedish_ci; las variables de MySQL 8, utf8mb4_0900_ai_ci; las tablas srv_, utf8mb4_general_ci.
- Al comparar o hacer JOIN entre columnas de texto de tablas distintas (p. ej. vin contra wms_numeros_series.numero_serie), usa `COLLATE utf8mb4_general_ci` en la comparación o compara contra un parámetro. Los JOIN por ID numérico no tienen problema.
