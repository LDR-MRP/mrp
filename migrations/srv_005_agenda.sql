-- =============================================================================
-- Módulo de Servicios (OT por VIN) - MRP LDR
-- Script: migrations/srv_005_agenda.sql
-- Contenido: lugares, programación y tramos de tiempo del taller (MVP3)
-- Autor: Cristian Leos            Fecha: 2026-12-17
-- Requiere: srv_001_ddl.sql
--
-- Reglas que sigue:
--   * Idempotente: CREATE TABLE IF NOT EXISTS; se puede correr varias veces.
--   * Sin DROP ni TRUNCATE. Reversa en srv_005_rollback_local.sql (solo local).
--   * No altera tablas existentes ni cambia datos de las OT.
--   * Fechas y horas: las escribe PHP en America/Mexico_City. Por eso created_at
--     no tiene valor por omisión y updated_at no se actualiza solo: el reloj de
--     MySQL puede estar en UTC.
--   * Las columnas generadas *_vigente y *_abierto valen NULL cuando la regla no
--     aplica, y un índice único admite varios NULL. Así la base impide
--     duplicados aunque lleguen dos peticiones al mismo tiempo.
-- =============================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_general_ci;
SET FOREIGN_KEY_CHECKS = 1;

-- -----------------------------------------------------------------------------
-- 1. srv_cat_lugares: taller, bahía o área por planta. Opcional al programar.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS srv_cat_lugares (
  idlugar     BIGINT        NOT NULL AUTO_INCREMENT,
  plantaid    BIGINT        NOT NULL,
  nombre      VARCHAR(100)  NOT NULL,
  estado      TINYINT(1)    NOT NULL DEFAULT 2 COMMENT '0=Eliminada 1=Inactiva 2=Activa',
  created_at  DATETIME      NOT NULL COMMENT 'Hora de México, la escribe PHP',
  created_by  BIGINT        NOT NULL,
  updated_at  DATETIME      NULL,
  updated_by  BIGINT        NULL,
  PRIMARY KEY (idlugar),
  UNIQUE KEY uk_srv_lugares_nombre (plantaid, nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Servicios: lugares de trabajo por planta';

-- -----------------------------------------------------------------------------
-- 2. srv_tra_programacion: bloque planeado por actividad.
--    Reprogramar deja la fila en estado 1 e inserta otra; quitar solo la deja
--    en estado 1. El historial son las filas en estado 1.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS srv_tra_programacion (
  idprogramacion     BIGINT        NOT NULL AUTO_INCREMENT,
  idorden            BIGINT        NOT NULL,
  idactividad        BIGINT        NOT NULL,
  ciclo              INT UNSIGNED  NOT NULL DEFAULT 1 COMMENT '1 = trabajo original; 2, 3... = reprocesos',
  tecnicoid          BIGINT        NOT NULL,
  idlugar            BIGINT        NULL,
  inicio             DATETIME      NOT NULL COMMENT 'Planeado, hora de México',
  fin                DATETIME      NOT NULL COMMENT 'Planeado, hora de México',
  motivo             VARCHAR(500)  NULL COMMENT 'Por qué se reprogramó; queda en la fila nueva',
  motivo_empalme     VARCHAR(500)  NULL COMMENT 'Por qué se aceptó el empalme del técnico',
  motivo_baja        VARCHAR(500)  NULL COMMENT 'Por qué se reemplazó o se quitó; queda en la fila histórica',
  estado             TINYINT(1)    NOT NULL DEFAULT 2 COMMENT '0=Eliminada 1=Histórica 2=Vigente',
  created_at         DATETIME      NOT NULL COMMENT 'Hora de México, la escribe PHP',
  created_by         BIGINT        NOT NULL,
  updated_at         DATETIME      NULL,
  updated_by         BIGINT        NULL,
  actividad_vigente  BIGINT        GENERATED ALWAYS AS (IF(estado = 2, idactividad, NULL)) VIRTUAL,
  PRIMARY KEY (idprogramacion),
  UNIQUE KEY uk_srv_programacion_vigente (actividad_vigente),
  KEY idx_srv_programacion_tecnico (tecnicoid, estado, inicio),
  KEY idx_srv_programacion_rango (estado, inicio),
  KEY idx_srv_programacion_orden (idorden),
  KEY idx_srv_programacion_actividad (idactividad),
  KEY idx_srv_programacion_lugar (idlugar),
  CONSTRAINT fk_srv_programacion_orden FOREIGN KEY (idorden) REFERENCES srv_tra_ordenes (idorden),
  CONSTRAINT fk_srv_programacion_actividad FOREIGN KEY (idactividad) REFERENCES srv_tra_actividades (idactividad),
  CONSTRAINT fk_srv_programacion_lugar FOREIGN KEY (idlugar) REFERENCES srv_cat_lugares (idlugar)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Servicios: programación de actividades del taller';

-- -----------------------------------------------------------------------------
-- 3. srv_tra_tramos: tiempo real por actividad.
--    trabajo    = horas hombre; ocupa al técnico.
--    en_proceso = secado, curado u otro; el técnico queda libre.
--    pausa      = trabajo detenido; el técnico queda libre.
--    Los tramos de un ciclo son continuos: cada botón cierra uno y abre otro, y
--    Terminar cierra el último. Tiempo de la actividad = del primer inicio al
--    último fin del ciclo.
--    inicio y fin son la marca original y no se corrigen aquí: ver la tabla 4.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS srv_tra_tramos (
  idtramo            BIGINT        NOT NULL AUTO_INCREMENT,
  idorden            BIGINT        NOT NULL,
  idactividad        BIGINT        NOT NULL,
  ciclo              INT UNSIGNED  NOT NULL DEFAULT 1 COMMENT '1 = trabajo original; 2, 3... = reprocesos',
  tecnicoid          BIGINT        NOT NULL,
  tipo               VARCHAR(20)   NOT NULL COMMENT 'trabajo | en_proceso | pausa',
  motivo             VARCHAR(20)   NULL COMMENT 'Solo en_proceso: secado | curado | otro',
  motivo_detalle     VARCHAR(255)  NULL COMMENT 'Texto cuando el motivo es otro',
  inicio             DATETIME      NOT NULL COMMENT 'Marca del servidor, hora de México',
  fin                DATETIME      NULL COMMENT 'NULL = tramo abierto',
  cerrado_por        BIGINT        NULL COMMENT 'El técnico, o quien corrigió un tramo olvidado',
  observaciones      VARCHAR(500)  NULL COMMENT 'Nota del técnico al cerrar el tramo',
  revision           VARCHAR(20)   NOT NULL DEFAULT 'no_requiere' COMMENT 'no_requiere | por_revisar | revisado | corregido',
  revisado_por       BIGINT        NULL,
  fecha_revision     DATETIME      NULL,
  estado             TINYINT(1)    NOT NULL DEFAULT 2 COMMENT '0=Eliminada 1=Inactiva 2=Activa',
  created_at         DATETIME      NOT NULL COMMENT 'Hora de México, la escribe PHP',
  created_by         BIGINT        NOT NULL,
  updated_at         DATETIME      NULL,
  updated_by         BIGINT        NULL,
  actividad_abierta  BIGINT        GENERATED ALWAYS AS (IF(estado = 2 AND fin IS NULL, idactividad, NULL)) VIRTUAL,
  tecnico_ocupado    BIGINT        GENERATED ALWAYS AS (IF(estado = 2 AND fin IS NULL AND tipo = 'trabajo', tecnicoid, NULL)) VIRTUAL,
  PRIMARY KEY (idtramo),
  UNIQUE KEY uk_srv_tramos_actividad_abierta (actividad_abierta),
  UNIQUE KEY uk_srv_tramos_tecnico_ocupado (tecnico_ocupado),
  KEY idx_srv_tramos_orden (idorden),
  KEY idx_srv_tramos_actividad (idactividad, ciclo, inicio),
  KEY idx_srv_tramos_tecnico (tecnicoid, inicio),
  KEY idx_srv_tramos_revision (revision, inicio),
  CONSTRAINT fk_srv_tramos_orden FOREIGN KEY (idorden) REFERENCES srv_tra_ordenes (idorden),
  CONSTRAINT fk_srv_tramos_actividad FOREIGN KEY (idactividad) REFERENCES srv_tra_actividades (idactividad)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Servicios: tramos de tiempo real por actividad';

-- -----------------------------------------------------------------------------
-- 4. srv_tra_tramo_correcciones: solo se agregan filas, nunca se actualizan.
--    Por eso no lleva estado, updated_at ni updated_by. Vale la más reciente
--    (mayor idcorreccion). Quién y cuándo = created_by y created_at.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS srv_tra_tramo_correcciones (
  idcorreccion     BIGINT        NOT NULL AUTO_INCREMENT,
  idtramo          BIGINT        NOT NULL,
  inicio_anterior  DATETIME      NOT NULL COMMENT 'Valor que se usaba antes de esta corrección',
  fin_anterior     DATETIME      NOT NULL,
  inicio_nuevo     DATETIME      NOT NULL,
  fin_nuevo        DATETIME      NOT NULL,
  motivo           VARCHAR(500)  NOT NULL,
  created_at       DATETIME      NOT NULL COMMENT 'Hora de México, la escribe PHP',
  created_by       BIGINT        NOT NULL,
  PRIMARY KEY (idcorreccion),
  KEY idx_srv_correcciones_tramo (idtramo, idcorreccion),
  CONSTRAINT fk_srv_correcciones_tramo FOREIGN KEY (idtramo) REFERENCES srv_tra_tramos (idtramo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Servicios: correcciones de tramos, con valor anterior y nuevo';

-- -----------------------------------------------------------------------------
-- 5. Resultado. Debe mostrar 4 tablas con utf8mb4_general_ci y 3 índices únicos
--    sobre columnas generadas.
-- -----------------------------------------------------------------------------
SELECT TABLE_NAME AS tabla, ENGINE AS motor, TABLE_COLLATION AS cotejamiento
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('srv_cat_lugares', 'srv_tra_programacion', 'srv_tra_tramos', 'srv_tra_tramo_correcciones')
ORDER BY TABLE_NAME;

SELECT TABLE_NAME AS tabla, INDEX_NAME AS indice, COLUMN_NAME AS columna
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE() AND NON_UNIQUE = 0
  AND COLUMN_NAME IN ('actividad_vigente', 'actividad_abierta', 'tecnico_ocupado')
ORDER BY TABLE_NAME, INDEX_NAME;
