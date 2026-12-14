# Bitácora de sesiones — Módulo de Servicios

Cada sesión de agente agrega una entrada **al inicio** de esta lista, en máximo 8 líneas:
- Fecha y hora · sesión (A backend o B frontend) · tareas (IDs del backlog)
- Archivos creados o modificados
- Cómo se verificó (`php -l`, curl, pantalla)
- Pendientes o dudas para la siguiente sesión

---

## 2026-12-14 · Preparación (Cristian)
- Rama `feature/servicios-mvp` desde `dev`. Contexto del módulo en `Docs/desarrollo/servicios/`.
- Tablas creadas con `migrations/srv_001_ddl.sql`; módulos y permisos con `srv_002_modulos_permisos.sql`; constantes `SRV_SERVICIOS` y `SRV_ORDENES` en Config.

## 2026-12-14 · Hallazgo de BD (Cristian)
- Cotejamientos mixtos: `rol` usa utf8mb4_swedish_ci; las variables de MySQL 8, utf8mb4_0900_ai_ci; las tablas srv_, utf8mb4_general_ci.
- Al comparar o hacer JOIN entre columnas de texto de tablas distintas (p. ej. vin contra wms_numeros_series.numero_serie), usa `COLLATE utf8mb4_general_ci` en la comparación o compara contra un parámetro. Los JOIN por ID numérico no tienen problema.
