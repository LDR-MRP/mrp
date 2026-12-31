-- Módulo de Servicios - MVP8-03, horas extra (D89).
-- Requiere srv_005 (tramos y correcciones) y srv_010 (parámetros).
SET NAMES utf8mb4 COLLATE utf8mb4_general_ci;

-- Los tramos previos conservan su costo y las correcciones previas su marca.
SET @srv_sql := IF(NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_tramos' AND COLUMN_NAME = 'es_extra'
),
    'ALTER TABLE srv_tra_tramos ADD COLUMN es_extra TINYINT(1) NOT NULL DEFAULT 0', 'DO 0');
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_tramos' AND COLUMN_NAME = 'estatus_extra'
),
    'ALTER TABLE srv_tra_tramos ADD COLUMN estatus_extra VARCHAR(10) NULL', 'DO 0');
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_tramos' AND COLUMN_NAME = 'origen_extra'
),
    'ALTER TABLE srv_tra_tramos ADD COLUMN origen_extra VARCHAR(12) NULL', 'DO 0');
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_tramos' AND COLUMN_NAME = 'factor_extra'
),
    'ALTER TABLE srv_tra_tramos ADD COLUMN factor_extra DECIMAL(6,2) NULL', 'DO 0');
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_tramos' AND COLUMN_NAME = 'extra_resuelto_por'
),
    'ALTER TABLE srv_tra_tramos ADD COLUMN extra_resuelto_por BIGINT NULL', 'DO 0');
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_tramos' AND COLUMN_NAME = 'extra_resuelto_at'
),
    'ALTER TABLE srv_tra_tramos ADD COLUMN extra_resuelto_at DATETIME NULL', 'DO 0');
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_tramo_correcciones' AND COLUMN_NAME = 'es_extra_anterior'
),
    'ALTER TABLE srv_tra_tramo_correcciones ADD COLUMN es_extra_anterior TINYINT(1) NULL', 'DO 0');
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_tramo_correcciones' AND COLUMN_NAME = 'es_extra_nuevo'
),
    'ALTER TABLE srv_tra_tramo_correcciones ADD COLUMN es_extra_nuevo TINYINT(1) NULL', 'DO 0');
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_tramos' AND INDEX_NAME = 'ix_srv_tramos_pendientes'
),
    'ALTER TABLE srv_tra_tramos ADD INDEX ix_srv_tramos_pendientes (idorden, estatus_extra, idactividad)', 'DO 0');
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

INSERT INTO srv_cat_parametros (clave, valor)
SELECT 'SRV_HE_FACTOR', '2.00'
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM srv_cat_parametros WHERE clave = 'SRV_HE_FACTOR'
);
