-- =============================================================================
-- Módulo de Servicios (OT por VIN) - MRP LDR
-- Script: migrations/srv_007_checklist_inicial.sql
-- Contenido: checklist de inspección inicial configurable por tipo de servicio
-- Autor: Cristian Leos            Fecha: 2026-12-17
-- Requiere: srv_003_catalogos.sql
--
-- Qué hace:
--   1. Agrega srv_cat_checklist.checklist ('inicial' | 'calidad'). Los reactivos
--      actuales quedan como 'calidad' (checklist de inspección final).
--   2. Reemplaza las llaves únicas de clave y descripción para que incluyan el
--      checklist: una misma descripción puede estar en los dos checklists de un tipo.
--   3. No carga reactivos de inspección inicial. Ningún tipo queda disponible para
--      abrir OT hasta que se configure su inspección inicial en Catálogos.
--
-- Reglas que sigue:
--   * Idempotente: se puede correr varias veces.
--   * Sin DROP de tablas ni columnas. Solo reemplaza dos índices únicos, en un
--     único ALTER. Reversa en srv_007_rollback_local.sql (solo local).
--   * requiere_foto se queda en la tabla sin cambios; desde esta versión el código
--     ya no lo usa (la foto se exige en toda respuesta negativa).
--   * No toca srv_tra_ordenes: las OT existentes conservan su config_servicio y
--     su inspección inicial de 9 puntos.
--   * Se despliega junto con el código de esta versión.
-- =============================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_general_ci;
SET FOREIGN_KEY_CHECKS = 1;

-- -----------------------------------------------------------------------------
-- 1. Checklist al que pertenece cada reactivo
-- -----------------------------------------------------------------------------
SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_cat_checklist' AND COLUMN_NAME = 'checklist'),
  'DO 0',
  'ALTER TABLE srv_cat_checklist ADD COLUMN checklist VARCHAR(20) NOT NULL DEFAULT ''calidad'' COMMENT ''inicial (inspección inicial) | calidad (inspección final)'' AFTER idtipo_servicio'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

-- -----------------------------------------------------------------------------
-- 2. Llaves únicas por checklist. Las dos se reemplazan en el mismo ALTER, que es
--    atómico; el índice nuevo empieza por idtipo_servicio, así que la llave
--    foránea fk_srv_checklist_tipo sigue teniendo índice.
-- -----------------------------------------------------------------------------
SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.STATISTICS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_cat_checklist'
            AND INDEX_NAME = 'uk_srv_checklist_clave' AND COLUMN_NAME = 'checklist'),
  'DO 0',
  'ALTER TABLE srv_cat_checklist
     DROP INDEX uk_srv_checklist_clave,
     DROP INDEX uk_srv_checklist_descripcion,
     ADD UNIQUE KEY uk_srv_checklist_clave (idtipo_servicio, checklist, clave),
     ADD UNIQUE KEY uk_srv_checklist_descripcion (idtipo_servicio, checklist, descripcion)'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

-- -----------------------------------------------------------------------------
-- 3. Resultado. En la primera corrida: reactivos_inicial = 0 y disponible = 0
--    en todos los tipos; reactivos_final igual que antes. Las dos llaves deben
--    listar idtipo_servicio, checklist y clave o descripcion.
-- -----------------------------------------------------------------------------
SELECT t.clave, t.nombre, t.estado,
       SUM(c.checklist = 'inicial' AND c.estado = 2) AS reactivos_inicial,
       SUM(c.checklist = 'calidad' AND c.estado = 2) AS reactivos_final,
       (t.estado = 2
         AND COALESCE(SUM(c.checklist = 'inicial' AND c.estado = 2 AND c.obligatorio = 1), 0) > 0
         AND COALESCE(SUM(c.checklist = 'calidad' AND c.estado = 2 AND c.obligatorio = 1), 0) > 0) AS disponible
FROM srv_cat_tipos_servicio t
LEFT JOIN srv_cat_checklist c ON c.idtipo_servicio = t.idtipo_servicio
GROUP BY t.idtipo_servicio, t.clave, t.nombre, t.estado, t.orden
ORDER BY t.orden, t.idtipo_servicio;

SELECT INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS columnas
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_cat_checklist'
GROUP BY INDEX_NAME;
