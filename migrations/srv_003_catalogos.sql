-- =============================================================================
-- Módulo de Servicios (OT por VIN) - MRP LDR
-- Script: migrations/srv_003_catalogos.sql
-- Contenido: catálogos configurables de servicio (MVP2)
-- Autor: Cristian Leos            Fecha: 2026-12-16
-- Requiere: srv_001_ddl.sql
--
-- Qué hace:
--   1. Crea 4 catálogos (tipos, campos, opciones, checklist) y la tabla de
--      valores capturados por actividad.
--   2. Carga Pintura y Mecánica con los reactivos de calidad del MVP1 y sus
--      campos técnicos iniciales, todos opcionales.
--   3. Liga las OT existentes a su tipo y les congela el checklist del MVP1.
--
-- Reglas que sigue:
--   * Idempotente: se puede correr varias veces. Los datos iniciales solo se
--     insertan si su clave no existe; no pisa cambios hechos en pantalla.
--   * Sin DROP ni TRUNCATE. Reversa en srv_003_rollback_local.sql (solo local).
--   * FOREIGN_KEY_CHECKS se queda en 1 a propósito: si alguna OT tiene un tipo
--     que no está en el catálogo, el paso 4 falla en vez de ocultarlo.
--   * El DDL de MySQL no es transaccional. Si algo falla a medias, se corrige
--     la causa y se vuelve a correr completo.
--   * El código del MVP1 sigue funcionando con la base ya migrada.
-- =============================================================================

-- El cotejamiento explícito evita "Illegal mix of collations" al comparar
-- literales con las columnas srv_ (MySQL 8 usa utf8mb4_0900_ai_ci por omisión).
SET NAMES utf8mb4 COLLATE utf8mb4_general_ci;
SET FOREIGN_KEY_CHECKS = 1;

-- -----------------------------------------------------------------------------
-- 1. Tablas nuevas
-- -----------------------------------------------------------------------------

-- 1.1 Tipos de servicio. La clave la genera el sistema y no cambia: es la que
--     guarda srv_tra_ordenes.tipo_servicio.
CREATE TABLE IF NOT EXISTS srv_cat_tipos_servicio (
  idtipo_servicio  BIGINT        NOT NULL AUTO_INCREMENT,
  clave            VARCHAR(20)   NOT NULL COMMENT 'Inmutable; la usa srv_tra_ordenes.tipo_servicio',
  nombre           VARCHAR(100)  NOT NULL,
  descripcion      VARCHAR(255)  NULL,
  orden            INT UNSIGNED  NOT NULL DEFAULT 0,
  estado           TINYINT(1)    NOT NULL DEFAULT 2 COMMENT '0=Eliminada 1=Inactiva 2=Activa',
  created_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by       BIGINT        NULL,
  updated_at       DATETIME      NULL ON UPDATE CURRENT_TIMESTAMP,
  updated_by       BIGINT        NULL,
  PRIMARY KEY (idtipo_servicio),
  UNIQUE KEY uk_srv_tipos_clave (clave),
  UNIQUE KEY uk_srv_tipos_nombre (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Servicios: catálogo de tipos de servicio';

-- 1.2 Campos técnicos por tipo (requerimiento 2.3)
CREATE TABLE IF NOT EXISTS srv_cat_campos (
  idcampo          BIGINT        NOT NULL AUTO_INCREMENT,
  idtipo_servicio  BIGINT        NOT NULL,
  clave            VARCHAR(60)   NOT NULL COMMENT 'Inmutable',
  etiqueta         VARCHAR(150)  NOT NULL,
  tipo_dato        VARCHAR(20)   NOT NULL COMMENT 'texto | numero | lista (inmutable)',
  obligatorio      TINYINT(1)    NOT NULL DEFAULT 0,
  orden            INT UNSIGNED  NOT NULL DEFAULT 0,
  estado           TINYINT(1)    NOT NULL DEFAULT 2 COMMENT '0=Eliminada 1=Inactiva 2=Activa',
  created_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by       BIGINT        NULL,
  updated_at       DATETIME      NULL ON UPDATE CURRENT_TIMESTAMP,
  updated_by       BIGINT        NULL,
  PRIMARY KEY (idcampo),
  UNIQUE KEY uk_srv_campos_clave (idtipo_servicio, clave),
  UNIQUE KEY uk_srv_campos_etiqueta (idtipo_servicio, etiqueta),
  CONSTRAINT fk_srv_campos_tipo FOREIGN KEY (idtipo_servicio) REFERENCES srv_cat_tipos_servicio (idtipo_servicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Servicios: campos técnicos por tipo de servicio';

-- 1.3 Opciones de los campos de tipo lista
CREATE TABLE IF NOT EXISTS srv_cat_campo_opciones (
  idopcion    BIGINT        NOT NULL AUTO_INCREMENT,
  idcampo     BIGINT        NOT NULL,
  etiqueta    VARCHAR(150)  NOT NULL,
  orden       INT UNSIGNED  NOT NULL DEFAULT 0,
  estado      TINYINT(1)    NOT NULL DEFAULT 2 COMMENT '0=Eliminada 1=Inactiva 2=Activa',
  created_at  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by  BIGINT        NULL,
  updated_at  DATETIME      NULL ON UPDATE CURRENT_TIMESTAMP,
  updated_by  BIGINT        NULL,
  PRIMARY KEY (idopcion),
  UNIQUE KEY uk_srv_opciones_etiqueta (idcampo, etiqueta),
  CONSTRAINT fk_srv_opciones_campo FOREIGN KEY (idcampo) REFERENCES srv_cat_campos (idcampo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Servicios: opciones de los campos técnicos de tipo lista';

-- 1.4 Reactivos del checklist de calidad por tipo (requerimiento 2.7)
CREATE TABLE IF NOT EXISTS srv_cat_checklist (
  idreactivo       BIGINT        NOT NULL AUTO_INCREMENT,
  idtipo_servicio  BIGINT        NOT NULL,
  clave            VARCHAR(60)   NOT NULL COMMENT 'Inmutable; es la clave que guarda srv_tra_inspecciones.respuestas',
  descripcion      VARCHAR(150)  NOT NULL,
  obligatorio      TINYINT(1)    NOT NULL DEFAULT 1,
  requiere_foto    TINYINT(1)    NOT NULL DEFAULT 0 COMMENT 'Exige foto cuando el reactivo sale rechazado',
  orden            INT UNSIGNED  NOT NULL DEFAULT 0,
  estado           TINYINT(1)    NOT NULL DEFAULT 2 COMMENT '0=Eliminada 1=Inactiva 2=Activa',
  created_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by       BIGINT        NULL,
  updated_at       DATETIME      NULL ON UPDATE CURRENT_TIMESTAMP,
  updated_by       BIGINT        NULL,
  PRIMARY KEY (idreactivo),
  UNIQUE KEY uk_srv_checklist_clave (idtipo_servicio, clave),
  UNIQUE KEY uk_srv_checklist_descripcion (idtipo_servicio, descripcion),
  CONSTRAINT fk_srv_checklist_tipo FOREIGN KEY (idtipo_servicio) REFERENCES srv_cat_tipos_servicio (idtipo_servicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Servicios: checklist de calidad por tipo de servicio';

-- 1.5 Valores capturados por actividad. etiqueta, tipo_dato y valor son copia de
--     lo que se respondió: no cambian aunque después cambie el catálogo.
--     Guardar el alcance crea actividades nuevas; los valores anteriores quedan
--     en la actividad dada de baja, como historial.
CREATE TABLE IF NOT EXISTS srv_tra_actividad_campos (
  idvalor      BIGINT        NOT NULL AUTO_INCREMENT,
  idactividad  BIGINT        NOT NULL,
  idcampo      BIGINT        NOT NULL,
  idopcion     BIGINT        NULL COMMENT 'Solo campos de tipo lista',
  clave        VARCHAR(60)   NOT NULL,
  etiqueta     VARCHAR(150)  NOT NULL COMMENT 'Copia al capturar',
  tipo_dato    VARCHAR(20)   NOT NULL COMMENT 'Copia al capturar: texto | numero | lista',
  valor        TEXT          NOT NULL COMMENT 'En listas, copia del texto de la opción',
  estado       TINYINT(1)    NOT NULL DEFAULT 2 COMMENT '0=Eliminada 1=Inactiva 2=Activa',
  created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by   BIGINT        NULL,
  updated_at   DATETIME      NULL ON UPDATE CURRENT_TIMESTAMP,
  updated_by   BIGINT        NULL,
  PRIMARY KEY (idvalor),
  UNIQUE KEY uk_srv_valores_actividad_campo (idactividad, idcampo),
  KEY idx_srv_valores_campo (idcampo),
  KEY idx_srv_valores_opcion (idopcion),
  CONSTRAINT fk_srv_valores_actividad FOREIGN KEY (idactividad) REFERENCES srv_tra_actividades (idactividad),
  CONSTRAINT fk_srv_valores_campo FOREIGN KEY (idcampo) REFERENCES srv_cat_campos (idcampo),
  CONSTRAINT fk_srv_valores_opcion FOREIGN KEY (idopcion) REFERENCES srv_cat_campo_opciones (idopcion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Servicios: campos técnicos capturados por actividad de la OT';

-- -----------------------------------------------------------------------------
-- 2. Datos iniciales: Pintura y Mecánica
-- -----------------------------------------------------------------------------

-- 2.1 Tipos (claves iguales a las del MVP1)
INSERT INTO srv_cat_tipos_servicio (clave, nombre, orden)
SELECT s.clave, s.nombre, s.orden
FROM (
  SELECT 'pintura' AS clave, 'Pintura' AS nombre, 1 AS orden
  UNION ALL SELECT 'mecanica', 'Mecánica', 2
) s
WHERE NOT EXISTS (SELECT 1 FROM srv_cat_tipos_servicio t WHERE t.clave = s.clave);

-- 2.2 Reactivos de calidad (los mismos del MVP1: obligatorios y sin foto)
INSERT INTO srv_cat_checklist (idtipo_servicio, clave, descripcion, obligatorio, requiere_foto, orden)
SELECT t.idtipo_servicio, s.clave, s.descripcion, 1, 0, s.orden
FROM (
  SELECT 'pintura' AS tipo, 'color' AS clave, 'Color' AS descripcion, 1 AS orden
  UNION ALL SELECT 'pintura',  'acabado',        'Acabado',        2
  UNION ALL SELECT 'pintura',  'uniformidad',    'Uniformidad',    3
  UNION ALL SELECT 'pintura',  'sin_defectos',   'Sin defectos',   4
  UNION ALL SELECT 'pintura',  'limpieza',       'Limpieza',       5
  UNION ALL SELECT 'mecanica', 'funcionamiento', 'Funcionamiento', 1
  UNION ALL SELECT 'mecanica', 'reparaciones',   'Reparaciones',   2
  UNION ALL SELECT 'mecanica', 'pruebas',        'Pruebas',        3
  UNION ALL SELECT 'mecanica', 'sin_fallas',     'Sin fallas',     4
) s
INNER JOIN srv_cat_tipos_servicio t ON t.clave = s.tipo
WHERE NOT EXISTS (
  SELECT 1 FROM srv_cat_checklist c WHERE c.idtipo_servicio = t.idtipo_servicio AND c.clave = s.clave
);

-- 2.3 Campos técnicos iniciales, todos opcionales
INSERT INTO srv_cat_campos (idtipo_servicio, clave, etiqueta, tipo_dato, obligatorio, orden)
SELECT t.idtipo_servicio, s.clave, s.etiqueta, s.tipo_dato, 0, s.orden
FROM (
  SELECT 'pintura' AS tipo, 'piezas_a_intervenir' AS clave, 'Piezas a intervenir' AS etiqueta, 'texto' AS tipo_dato, 1 AS orden
  UNION ALL SELECT 'pintura',  'codigo_de_color', 'Código de color', 'texto', 2
  UNION ALL SELECT 'pintura',  'tipo_de_pintura', 'Tipo de pintura', 'lista', 3
  UNION ALL SELECT 'mecanica', 'sistema',         'Sistema',         'lista', 1
  UNION ALL SELECT 'mecanica', 'diagnostico',     'Diagnóstico',     'texto', 2
) s
INNER JOIN srv_cat_tipos_servicio t ON t.clave = s.tipo
WHERE NOT EXISTS (
  SELECT 1 FROM srv_cat_campos c WHERE c.idtipo_servicio = t.idtipo_servicio AND c.clave = s.clave
);

-- 2.4 Opciones de lista (requerimiento 2.3). Solo si el campo no tiene ninguna:
--     así una segunda corrida no revive opciones renombradas en pantalla.
INSERT INTO srv_cat_campo_opciones (idcampo, etiqueta, orden)
SELECT c.idcampo, s.etiqueta, s.orden
FROM (
  SELECT 'pintura' AS tipo, 'tipo_de_pintura' AS campo, 'Bicapa' AS etiqueta, 1 AS orden
  UNION ALL SELECT 'pintura',  'tipo_de_pintura', 'Tricapa',     2
  UNION ALL SELECT 'pintura',  'tipo_de_pintura', 'Mate',        3
  UNION ALL SELECT 'pintura',  'tipo_de_pintura', 'Otra',        4
  UNION ALL SELECT 'mecanica', 'sistema',         'Motor',       1
  UNION ALL SELECT 'mecanica', 'sistema',         'Transmisión', 2
  UNION ALL SELECT 'mecanica', 'sistema',         'Frenos',      3
  UNION ALL SELECT 'mecanica', 'sistema',         'Suspensión',  4
  UNION ALL SELECT 'mecanica', 'sistema',         'Eléctrico',   5
  UNION ALL SELECT 'mecanica', 'sistema',         'Otro',        6
) s
INNER JOIN srv_cat_tipos_servicio t ON t.clave = s.tipo
INNER JOIN srv_cat_campos c ON c.idtipo_servicio = t.idtipo_servicio AND c.clave = s.campo
WHERE NOT EXISTS (SELECT 1 FROM srv_cat_campo_opciones o WHERE o.idcampo = c.idcampo);

-- -----------------------------------------------------------------------------
-- 3. Columnas nuevas en tablas existentes (solo si faltan)
-- -----------------------------------------------------------------------------

-- 3.1 Configuración congelada al abrir la OT
SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_ordenes' AND COLUMN_NAME = 'config_servicio'),
  'DO 0',
  'ALTER TABLE srv_tra_ordenes ADD COLUMN config_servicio JSON NULL COMMENT ''Campos y checklist vigentes al abrir la OT'' AFTER tipo_servicio'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

-- 3.2 Reactivo al que pertenece la foto de calidad
SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_evidencias' AND COLUMN_NAME = 'reactivo_clave'),
  'DO 0',
  'ALTER TABLE srv_tra_evidencias ADD COLUMN reactivo_clave VARCHAR(60) NULL COMMENT ''Reactivo de calidad que respalda la foto'' AFTER idinspeccion'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

-- -----------------------------------------------------------------------------
-- 4. Liga de las OT con el catálogo
-- -----------------------------------------------------------------------------

-- 4.1 Diagnóstico: en_catalogo debe ser 1 en todas las filas. Si alguna sale en
--     0, el paso 4.2 falla con error 1452 y hay que corregir esas OT primero.
SELECT o.tipo_servicio, COUNT(*) AS ordenes, MAX(t.idtipo_servicio IS NOT NULL) AS en_catalogo
FROM srv_tra_ordenes o
LEFT JOIN srv_cat_tipos_servicio t ON t.clave = o.tipo_servicio
GROUP BY o.tipo_servicio;

-- 4.2 Llave foránea por clave
SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
          WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_ordenes'
            AND CONSTRAINT_NAME = 'fk_srv_ordenes_tipo' AND CONSTRAINT_TYPE = 'FOREIGN KEY'),
  'DO 0',
  'ALTER TABLE srv_tra_ordenes ADD KEY idx_srv_ordenes_tipo (tipo_servicio), ADD CONSTRAINT fk_srv_ordenes_tipo FOREIGN KEY (tipo_servicio) REFERENCES srv_cat_tipos_servicio (clave)'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

-- -----------------------------------------------------------------------------
-- 5. Configuración congelada de las OT existentes
--    Son los reactivos del MVP1 escritos tal cual, no los del catálogo: así el
--    resultado no depende de cambios posteriores. campos va vacío para no pedir
--    datos nuevos a OT ya abiertas. updated_at se conserva.
-- -----------------------------------------------------------------------------
UPDATE srv_tra_ordenes
SET config_servicio = '{"version":1,"clave":"pintura","nombre":"Pintura","campos":[],"checklist":[{"clave":"color","descripcion":"Color","obligatorio":true,"requiere_foto":false},{"clave":"acabado","descripcion":"Acabado","obligatorio":true,"requiere_foto":false},{"clave":"uniformidad","descripcion":"Uniformidad","obligatorio":true,"requiere_foto":false},{"clave":"sin_defectos","descripcion":"Sin defectos","obligatorio":true,"requiere_foto":false},{"clave":"limpieza","descripcion":"Limpieza","obligatorio":true,"requiere_foto":false}]}',
    updated_at = updated_at
WHERE tipo_servicio = 'pintura' AND config_servicio IS NULL;

UPDATE srv_tra_ordenes
SET config_servicio = '{"version":1,"clave":"mecanica","nombre":"Mecánica","campos":[],"checklist":[{"clave":"funcionamiento","descripcion":"Funcionamiento","obligatorio":true,"requiere_foto":false},{"clave":"reparaciones","descripcion":"Reparaciones","obligatorio":true,"requiere_foto":false},{"clave":"pruebas","descripcion":"Pruebas","obligatorio":true,"requiere_foto":false},{"clave":"sin_fallas","descripcion":"Sin fallas","obligatorio":true,"requiere_foto":false}]}',
    updated_at = updated_at
WHERE tipo_servicio = 'mecanica' AND config_servicio IS NULL;

-- -----------------------------------------------------------------------------
-- 6. Resultado. En la primera corrida: pintura 5 reactivos, 3 campos, 4 opciones;
--    mecanica 4 reactivos, 2 campos, 6 opciones. ordenes_sin_config debe ser 0.
-- -----------------------------------------------------------------------------
SELECT t.clave, t.nombre, t.estado,
       (SELECT COUNT(*) FROM srv_cat_checklist c WHERE c.idtipo_servicio = t.idtipo_servicio) AS reactivos,
       (SELECT COUNT(*) FROM srv_cat_campos f WHERE f.idtipo_servicio = t.idtipo_servicio) AS campos,
       (SELECT COUNT(*) FROM srv_cat_campo_opciones o
         INNER JOIN srv_cat_campos f ON f.idcampo = o.idcampo
         WHERE f.idtipo_servicio = t.idtipo_servicio) AS opciones
FROM srv_cat_tipos_servicio t
ORDER BY t.orden, t.idtipo_servicio;

SELECT COUNT(*) AS ordenes_total, COALESCE(SUM(config_servicio IS NULL), 0) AS ordenes_sin_config
FROM srv_tra_ordenes;
