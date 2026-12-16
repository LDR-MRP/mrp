-- =============================================================================
-- Módulo de Servicios (OT de pintura y mecánica por VIN) - MRP LDR
-- Script: migrations/srv_001_ddl.sql
-- Contenido: 6 tablas del MVP operable
-- Autor: Cristian Leos            Fecha: 2026-12-14
--
-- Reglas que sigue (inducción 11-dic-2026 y GUIA_MIGRACIONES_BD):
--   * Idempotente: CREATE TABLE IF NOT EXISTS; se puede correr varias veces.
--   * Sin DROP ni TRUNCATE. La reversa está en srv_001_rollback_local.sql (solo local).
--   * PK id<entidad> BIGINT; estado 0/1/2 sin borrado físico; utf8mb4_general_ci.
--   * created_by / created_at son también "quién" y "cuándo" de cada registro
--     (quien inspecciona, quien sube una evidencia, quien pide un adicional).
--   * Llaves foráneas solo entre tablas srv_. Las de usuarios van al final, opcionales.
--   * estatus = valores de ServiceOrderStatusEnum (nombres provisionales, P-07).
--
-- Decisiones del MVP reducido (14-dic-2026):
--   * Folio: se arma con el ID al guardar la OT, en la misma transacción
--     (INSERT con folio NULL y luego UPDATE). Sin tabla de consecutivos.
--   * Checklist: los reactivos viven en un enum de PHP; las respuestas van en
--     JSON dentro de srv_tra_inspecciones.
--   * Trabajo adicional: es una actividad con origen = 'adicional' y su propio
--     estatus de autorización. Sus materiales cuelgan de esa actividad.
--
-- Orden de creación: srv_tra_ordenes, srv_tra_actividades, srv_tra_materiales,
--   srv_tra_inspecciones, srv_tra_evidencias, srv_tra_historial
-- =============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- -----------------------------------------------------------------------------
-- 1. srv_tra_ordenes: cabecera de la OT (2.1, D2, D7, D8)
--    usuarioid y plantaid llevan esos nombres porque RoleEnum::canView y
--    getSQLFilters filtran el alcance propio/planta por esas columnas.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS srv_tra_ordenes (
  idorden               BIGINT         NOT NULL AUTO_INCREMENT,
  folio                 VARCHAR(30)    NULL COMMENT 'Se asigna con el ID al guardar (P-04 define el formato final)',
  vin                   VARCHAR(17)    NOT NULL,
  vin_modelo            VARCHAR(100)   NULL COMMENT 'Copia del WMS al abrir la OT',
  tipo_servicio         VARCHAR(20)    NOT NULL COMMENT 'pintura | mecanica (ServiceTypeEnum, D7)',
  estatus               VARCHAR(30)    NOT NULL DEFAULT 'registrada' COMMENT 'ServiceOrderStatusEnum',
  plantaid              BIGINT         NOT NULL,
  usuarioid             BIGINT         NOT NULL COMMENT 'Solicitante',
  responsableid         BIGINT         NULL COMMENT 'Responsable de la OT',
  ubicacion             VARCHAR(150)   NULL,
  kilometraje           INT UNSIGNED   NULL,
  descripcion_solicitud TEXT           NULL,
  fecha_compromiso      DATE           NULL,
  total_estimado        DECIMAL(14,2)  NOT NULL DEFAULT 0.00 COMMENT 'Presupuesto autorizado',
  total_real            DECIMAL(14,2)  NULL COMMENT 'Se fija al cerrar la OT',
  estado                TINYINT(1)     NOT NULL DEFAULT 2 COMMENT '0=Eliminada 1=Inactiva 2=Activa',
  created_at            DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by            BIGINT         NULL,
  updated_at            DATETIME       NULL ON UPDATE CURRENT_TIMESTAMP,
  updated_by            BIGINT         NULL,
  PRIMARY KEY (idorden),
  UNIQUE KEY uk_srv_ordenes_folio (folio),
  KEY idx_srv_ordenes_vin (vin),
  KEY idx_srv_ordenes_bandeja (estatus, plantaid),
  KEY idx_srv_ordenes_usuario (usuarioid),
  KEY idx_srv_ordenes_responsable (responsableid),
  KEY idx_srv_ordenes_creada (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Servicios: cabecera de la orden de servicio (OT)';

-- -----------------------------------------------------------------------------
-- 2. srv_tra_actividades: alcance, ejecución y trabajo adicional
--    (2.3, 2.4, 2.5, 2.6, RN-03, RN-06, D9)
--    origen = 'original': estatus_autorizacion queda NULL (la autoriza la OT).
--    origen = 'adicional': pendiente -> autorizada | no_autorizada.
--    Quien solicita el adicional = created_by.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS srv_tra_actividades (
  idactividad           BIGINT         NOT NULL AUTO_INCREMENT,
  idorden               BIGINT         NOT NULL,
  origen                VARCHAR(20)    NOT NULL DEFAULT 'original' COMMENT 'original | adicional',
  descripcion           VARCHAR(500)   NOT NULL,
  horas_estimadas       DECIMAL(8,2)   NOT NULL DEFAULT 0.00,
  costo_estimado        DECIMAL(14,2)  NOT NULL DEFAULT 0.00 COMMENT 'Mano de obra estimada',
  tecnicoid             BIGINT         NULL,
  fecha_inicio          DATETIME       NULL,
  fecha_fin             DATETIME       NULL,
  horas_reales          DECIMAL(8,2)   NULL,
  costo_real            DECIMAL(14,2)  NULL COMMENT 'Mano de obra real',
  observaciones         TEXT           NULL COMMENT 'Incidencias de ejecución',
  estatus_autorizacion  VARCHAR(20)    NULL COMMENT 'Solo adicionales: pendiente | autorizada | no_autorizada',
  resuelto_por          BIGINT         NULL COMMENT 'Solo adicionales: quién autorizó o no',
  fecha_resolucion      DATETIME       NULL COMMENT 'Solo adicionales',
  estado                TINYINT(1)     NOT NULL DEFAULT 2 COMMENT '0=Eliminada 1=Inactiva 2=Activa',
  created_at            DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by            BIGINT         NULL,
  updated_at            DATETIME       NULL ON UPDATE CURRENT_TIMESTAMP,
  updated_by            BIGINT         NULL,
  PRIMARY KEY (idactividad),
  KEY idx_srv_actividades_orden (idorden, origen),
  KEY idx_srv_actividades_tecnico (tecnicoid),
  CONSTRAINT fk_srv_actividades_orden FOREIGN KEY (idorden) REFERENCES srv_tra_ordenes (idorden)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Servicios: actividades de la OT, incluidos los trabajos adicionales';

-- -----------------------------------------------------------------------------
-- 3. srv_tra_materiales: materiales estimados y consumidos (2.3, 2.6, RN-05, RN-06)
--    Estimado = presupuesto que se autoriza. Consumido = lo que usó el taller.
--    Cantidad entregada e inventario se agregan en I2 (almacén de insumos).
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS srv_tra_materiales (
  idmaterial               BIGINT         NOT NULL AUTO_INCREMENT,
  idorden                  BIGINT         NOT NULL,
  idactividad              BIGINT         NULL COMMENT 'Si es de un adicional, apunta a esa actividad',
  descripcion              VARCHAR(255)   NOT NULL COMMENT 'Texto libre en el MVP',
  unidad                   VARCHAR(20)    NULL,
  cantidad_estimada        DECIMAL(12,3)  NOT NULL DEFAULT 0.000,
  cantidad_consumida       DECIMAL(12,3)  NULL,
  costo_unitario_estimado  DECIMAL(14,4)  NOT NULL DEFAULT 0.0000,
  costo_unitario_real      DECIMAL(14,4)  NULL,
  estado                   TINYINT(1)     NOT NULL DEFAULT 2 COMMENT '0=Eliminada 1=Inactiva 2=Activa',
  created_at               DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by               BIGINT         NULL,
  updated_at               DATETIME       NULL ON UPDATE CURRENT_TIMESTAMP,
  updated_by               BIGINT         NULL,
  PRIMARY KEY (idmaterial),
  KEY idx_srv_materiales_orden (idorden),
  KEY idx_srv_materiales_actividad (idactividad),
  CONSTRAINT fk_srv_materiales_orden FOREIGN KEY (idorden) REFERENCES srv_tra_ordenes (idorden),
  CONSTRAINT fk_srv_materiales_actividad FOREIGN KEY (idactividad) REFERENCES srv_tra_actividades (idactividad)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Servicios: materiales de la OT';

-- -----------------------------------------------------------------------------
-- 4. srv_tra_inspecciones: inspección inicial y dictámenes de calidad (D5, D6)
--    respuestas = JSON con la clave del reactivo (enum de PHP) y su valor, p. ej.
--    [{"clave":"carroceria","valor":"ok","comentario":""}, ...]
--    El número de intentos de calidad se obtiene contando tipo = 'calidad'.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS srv_tra_inspecciones (
  idinspeccion   BIGINT        NOT NULL AUTO_INCREMENT,
  idorden        BIGINT        NOT NULL,
  tipo           VARCHAR(30)   NOT NULL COMMENT 'inicial | calidad',
  intento        INT UNSIGNED  NOT NULL DEFAULT 0 COMMENT '0 en la inicial; 1, 2, ... en calidad',
  resultado      VARCHAR(20)   NULL COMMENT 'aprobada | rechazada; vacío en la inicial',
  respuestas     JSON          NOT NULL COMMENT 'Respuestas del checklist',
  observaciones  TEXT          NULL,
  estado         TINYINT(1)    NOT NULL DEFAULT 2 COMMENT '0=Eliminada 1=Inactiva 2=Activa',
  created_at     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by     BIGINT        NULL COMMENT 'Quién inspecciona',
  updated_at     DATETIME      NULL ON UPDATE CURRENT_TIMESTAMP,
  updated_by     BIGINT        NULL,
  PRIMARY KEY (idinspeccion),
  KEY idx_srv_inspecciones_orden (idorden, tipo, intento),
  CONSTRAINT fk_srv_inspecciones_orden FOREIGN KEY (idorden) REFERENCES srv_tra_ordenes (idorden)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Servicios: inspecciones de la OT';

-- -----------------------------------------------------------------------------
-- 5. srv_tra_evidencias: fotos y archivos por etapa (RN-07, RN-16, AD-11)
--    ruta apunta fuera de la carpeta pública; se descarga solo por la API.
--    El formato PDI de calidad se carga aquí con tipo_archivo = 'pdi' y queda
--    ligado al dictamen (idinspeccion), así cada intento de calidad tiene el suyo.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS srv_tra_evidencias (
  idevidencia      BIGINT        NOT NULL AUTO_INCREMENT,
  idorden          BIGINT        NOT NULL,
  etapa            VARCHAR(20)   NOT NULL COMMENT 'inspeccion | avance | calidad | cierre',
  tipo_archivo     VARCHAR(20)   NOT NULL DEFAULT 'foto' COMMENT 'foto | pdi | documento',
  idinspeccion     BIGINT        NULL COMMENT 'Inspección o dictamen al que pertenece (obligatorio para el PDI)',
  ruta             VARCHAR(500)  NOT NULL,
  nombre_original  VARCHAR(255)  NOT NULL,
  mime             VARCHAR(100)  NOT NULL,
  tamano           INT UNSIGNED  NOT NULL COMMENT 'Bytes',
  estado           TINYINT(1)    NOT NULL DEFAULT 2 COMMENT '0=Eliminada 1=Inactiva 2=Activa',
  created_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by       BIGINT        NULL COMMENT 'Quién sube el archivo',
  updated_at       DATETIME      NULL ON UPDATE CURRENT_TIMESTAMP,
  updated_by       BIGINT        NULL,
  PRIMARY KEY (idevidencia),
  KEY idx_srv_evidencias_orden (idorden, etapa, tipo_archivo),
  KEY idx_srv_evidencias_inspeccion (idinspeccion),
  CONSTRAINT fk_srv_evidencias_orden FOREIGN KEY (idorden) REFERENCES srv_tra_ordenes (idorden),
  CONSTRAINT fk_srv_evidencias_inspeccion FOREIGN KEY (idinspeccion) REFERENCES srv_tra_inspecciones (idinspeccion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Servicios: evidencias (fotos y archivos) de la OT';

-- -----------------------------------------------------------------------------
-- 6. srv_tra_historial: línea de tiempo de la OT (RN-10, RN-25)
--    Una fila por acción. El motivo de cancelación y la fecha de cierre
--    quedan aquí (comentario y created_at de la acción correspondiente).
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS srv_tra_historial (
  idhistorial       BIGINT       NOT NULL AUTO_INCREMENT,
  idorden           BIGINT       NOT NULL,
  accion            VARCHAR(40)  NOT NULL COMMENT 'ServiceOrderActionEnum',
  estatus_anterior  VARCHAR(30)  NULL,
  estatus_nuevo     VARCHAR(30)  NULL,
  comentario        TEXT         NULL,
  estado            TINYINT(1)   NOT NULL DEFAULT 2 COMMENT '0=Eliminada 1=Inactiva 2=Activa',
  created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by        BIGINT       NULL COMMENT 'Quién hizo la acción',
  updated_at        DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  updated_by        BIGINT       NULL,
  PRIMARY KEY (idhistorial),
  KEY idx_srv_historial_orden (idorden, created_at),
  CONSTRAINT fk_srv_historial_orden FOREIGN KEY (idorden) REFERENCES srv_tra_ordenes (idorden)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Servicios: historial de acciones y estatus de la OT';

SET FOREIGN_KEY_CHECKS = 1;

-- =============================================================================
-- OPCIONAL (aplicar solo después de verificar el tipo de usuarios.idusuario):
--   SELECT COLUMN_TYPE FROM information_schema.COLUMNS
--   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'idusuario';
-- Si es bigint:
-- -----------------------------------------------------------------------------
-- ALTER TABLE srv_tra_ordenes
--   ADD CONSTRAINT fk_srv_ordenes_usuario FOREIGN KEY (usuarioid) REFERENCES usuarios (idusuario),
--   ADD CONSTRAINT fk_srv_ordenes_responsable FOREIGN KEY (responsableid) REFERENCES usuarios (idusuario);
-- ALTER TABLE srv_tra_actividades
--   ADD CONSTRAINT fk_srv_actividades_tecnico FOREIGN KEY (tecnicoid) REFERENCES usuarios (idusuario);
-- =============================================================================
