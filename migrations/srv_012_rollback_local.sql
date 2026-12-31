-- Módulo de Servicios - REVERSA de srv_012_horas_extra.sql.
-- SOLO PARA LA BASE LOCAL (Docker). Nunca en staging ni producción.
-- Usar únicamente en la prueba de instalación, con respaldo previo.
-- Si el parámetro ya existía antes de srv_012, establecer @srv_012_conservar_factor = 1.
SET NAMES utf8mb4 COLLATE utf8mb4_general_ci;

-- Bloquea la reversa si ya se registraron horas extra, ajustes o cambios de factor.
SET @srv_revertir := COALESCE(@srv_012_conservar_factor, 0) = 1 OR NOT EXISTS (
    SELECT 1 FROM srv_cat_parametros
    WHERE clave = 'SRV_HE_FACTOR' AND (valor <> '2.00' OR updated_by IS NOT NULL)
);
SET @srv_sql := IF(EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_tramos' AND COLUMN_NAME = 'es_extra'
), 'SET @srv_revertir := @srv_revertir AND NOT EXISTS (
    SELECT 1 FROM srv_tra_tramos
    WHERE es_extra <> 0 OR estatus_extra IS NOT NULL OR origen_extra IS NOT NULL
       OR factor_extra IS NOT NULL OR extra_resuelto_por IS NOT NULL OR extra_resuelto_at IS NOT NULL
    LIMIT 1
)', 'DO 0');
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_tramo_correcciones' AND COLUMN_NAME = 'es_extra_nuevo'
), 'SET @srv_revertir := @srv_revertir AND NOT EXISTS (
    SELECT 1 FROM srv_tra_tramo_correcciones
    WHERE es_extra_anterior IS NOT NULL OR es_extra_nuevo IS NOT NULL
    LIMIT 1
)', 'DO 0');
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(@srv_revertir AND EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_tramos' AND INDEX_NAME = 'ix_srv_tramos_pendientes'
),
    'ALTER TABLE srv_tra_tramos DROP INDEX ix_srv_tramos_pendientes', 'DO 0');
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(@srv_revertir AND EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_tramo_correcciones' AND COLUMN_NAME = 'es_extra_nuevo'
),
    'ALTER TABLE srv_tra_tramo_correcciones DROP COLUMN es_extra_nuevo', 'DO 0');
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(@srv_revertir AND EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_tramo_correcciones' AND COLUMN_NAME = 'es_extra_anterior'
),
    'ALTER TABLE srv_tra_tramo_correcciones DROP COLUMN es_extra_anterior', 'DO 0');
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(@srv_revertir AND EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_tramos' AND COLUMN_NAME = 'extra_resuelto_at'
),
    'ALTER TABLE srv_tra_tramos DROP COLUMN extra_resuelto_at', 'DO 0');
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(@srv_revertir AND EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_tramos' AND COLUMN_NAME = 'extra_resuelto_por'
),
    'ALTER TABLE srv_tra_tramos DROP COLUMN extra_resuelto_por', 'DO 0');
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(@srv_revertir AND EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_tramos' AND COLUMN_NAME = 'factor_extra'
),
    'ALTER TABLE srv_tra_tramos DROP COLUMN factor_extra', 'DO 0');
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(@srv_revertir AND EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_tramos' AND COLUMN_NAME = 'origen_extra'
),
    'ALTER TABLE srv_tra_tramos DROP COLUMN origen_extra', 'DO 0');
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(@srv_revertir AND EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_tramos' AND COLUMN_NAME = 'estatus_extra'
),
    'ALTER TABLE srv_tra_tramos DROP COLUMN estatus_extra', 'DO 0');
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(@srv_revertir AND EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_tramos' AND COLUMN_NAME = 'es_extra'
),
    'ALTER TABLE srv_tra_tramos DROP COLUMN es_extra', 'DO 0');
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

DELETE FROM srv_cat_parametros
WHERE @srv_revertir AND COALESCE(@srv_012_conservar_factor, 0) = 0
  AND clave = 'SRV_HE_FACTOR' AND valor = '2.00' AND updated_by IS NULL;

SELECT IF(@srv_revertir, 'OK', 'REVERSA BLOQUEADA: hay datos de horas extra') AS resultado;
