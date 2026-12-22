-- Módulo de Servicios - MVP4, bloque 1
-- srv_008_proveedores_tarifas.sql
-- Requiere srv_001 a srv_007. D45-D48 y D52-D64.
-- Idempotente. Las actividades existentes quedan como tecnico por defecto.
-- Conserva costos, tramos, materiales y config_servicio de las OT existentes.
-- Usuarios se referencian por idusuario (FK lógica, como srv_001).
-- RFC normalizado y unicidad salvo genéricos se validan en el Service.
-- La habilitación del permiso SRV_TARIFAS corresponde a srv_009.

SET NAMES utf8mb4 COLLATE utf8mb4_general_ci;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE IF NOT EXISTS srv_cat_tipos_proveedor (
  idtipo_proveedor BIGINT NOT NULL AUTO_INCREMENT,
  clave VARCHAR(20) NOT NULL,
  nombre VARCHAR(100) NOT NULL,
  descripcion VARCHAR(255) NULL DEFAULT NULL,
  orden INT NOT NULL DEFAULT 0,
  estado TINYINT(1) NOT NULL DEFAULT 2 COMMENT '0=Eliminada 1=Inactiva 2=Activa',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by BIGINT NULL DEFAULT NULL,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  updated_by BIGINT NULL DEFAULT NULL,
  PRIMARY KEY (idtipo_proveedor),
  UNIQUE KEY uk_srv_tipo_proveedor_clave (clave),
  UNIQUE KEY uk_srv_tipo_proveedor_nombre (nombre),
  KEY idx_srv_tipo_proveedor_estado (estado, orden)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS srv_cat_proveedores (
  idproveedor BIGINT NOT NULL AUTO_INCREMENT,
  idtipo_proveedor BIGINT NOT NULL,
  razon_social VARCHAR(200) NOT NULL,
  rfc VARCHAR(13) NOT NULL,
  contacto VARCHAR(150) NULL DEFAULT NULL,
  telefono VARCHAR(30) NULL DEFAULT NULL,
  correo VARCHAR(150) NULL DEFAULT NULL,
  estado TINYINT(1) NOT NULL DEFAULT 2 COMMENT '0=Eliminada 1=Inactiva 2=Activa',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by BIGINT NULL DEFAULT NULL,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  updated_by BIGINT NULL DEFAULT NULL,
  PRIMARY KEY (idproveedor),
  KEY idx_srv_proveedores_rfc (rfc),
  KEY idx_srv_proveedores_tipo (idtipo_proveedor, estado),
  KEY idx_srv_proveedores_nombre (estado, razon_social),
  CONSTRAINT fk_srv_proveedores_tipo FOREIGN KEY (idtipo_proveedor)
    REFERENCES srv_cat_tipos_proveedor (idtipo_proveedor)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS srv_cat_periodos_salario (
  idperiodo BIGINT NOT NULL AUTO_INCREMENT,
  clave VARCHAR(20) NOT NULL,
  nombre VARCHAR(50) NOT NULL,
  horas DECIMAL(8,2) NOT NULL,
  orden INT NOT NULL DEFAULT 0,
  estado TINYINT(1) NOT NULL DEFAULT 2 COMMENT '0=Eliminada 1=Inactiva 2=Activa',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by BIGINT NULL DEFAULT NULL,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  updated_by BIGINT NULL DEFAULT NULL,
  PRIMARY KEY (idperiodo),
  UNIQUE KEY uk_srv_periodos_clave (clave),
  CONSTRAINT chk_srv_periodos_horas CHECK (horas > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS srv_cat_tarifas_tecnico (
  idtarifa BIGINT NOT NULL AUTO_INCREMENT,
  tecnicoid BIGINT NOT NULL,
  idperiodo BIGINT NOT NULL,
  salario_neto DECIMAL(14,2) NOT NULL,
  horas_periodo DECIMAL(8,2) NOT NULL,
  tarifa_hora DECIMAL(14,4) NOT NULL,
  estado TINYINT(1) NOT NULL DEFAULT 2 COMMENT '0=Eliminada 1=Inactiva 2=Activa',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by BIGINT NULL DEFAULT NULL,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  updated_by BIGINT NULL DEFAULT NULL,
  PRIMARY KEY (idtarifa),
  UNIQUE KEY uk_srv_tarifas_tecnico (tecnicoid),
  KEY idx_srv_tarifas_periodo (idperiodo, estado),
  CONSTRAINT fk_srv_tarifas_periodo FOREIGN KEY (idperiodo)
    REFERENCES srv_cat_periodos_salario (idperiodo),
  CONSTRAINT chk_srv_tarifas_valores CHECK (salario_neto >= 0 AND horas_periodo > 0 AND tarifa_hora >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Versiones completas e inmutables de la tarifa, incluso recálculos y bajas.
CREATE TABLE IF NOT EXISTS srv_tra_tarifas_historial (
  idhistorial_tarifa BIGINT NOT NULL AUTO_INCREMENT,
  idtarifa BIGINT NOT NULL,
  tecnicoid BIGINT NOT NULL,
  idperiodo BIGINT NOT NULL,
  salario_neto DECIMAL(14,2) NOT NULL,
  horas_periodo DECIMAL(8,2) NOT NULL,
  tarifa_hora DECIMAL(14,4) NOT NULL,
  estado_tarifa TINYINT(1) NOT NULL,
  accion VARCHAR(30) NOT NULL,
  motivo VARCHAR(255) NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by BIGINT NOT NULL,
  PRIMARY KEY (idhistorial_tarifa),
  KEY idx_srv_hist_tarifa (idtarifa, idhistorial_tarifa),
  KEY idx_srv_hist_tarifa_tecnico (tecnicoid, created_at),
  KEY idx_srv_hist_tarifa_periodo (idperiodo),
  CONSTRAINT fk_srv_hist_tarifa FOREIGN KEY (idtarifa)
    REFERENCES srv_cat_tarifas_tecnico (idtarifa),
  CONSTRAINT fk_srv_hist_tarifa_periodo FOREIGN KEY (idperiodo)
    REFERENCES srv_cat_periodos_salario (idperiodo),
  CONSTRAINT chk_srv_hist_tarifa_valores CHECK (salario_neto >= 0 AND horas_periodo > 0 AND tarifa_hora >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- P-18. Insertar solo claves inexistentes; preservar las horas configuradas.
INSERT INTO srv_cat_periodos_salario (clave, nombre, horas, orden)
SELECT semilla.clave, semilla.nombre, semilla.horas, semilla.orden
FROM (
  SELECT 'semanal' AS clave, 'Semanal' AS nombre, 48.00 AS horas, 1 AS orden
  UNION ALL SELECT 'quincenal', 'Quincenal', 96.00, 2
  UNION ALL SELECT 'mensual', 'Mensual', 208.00, 3
) AS semilla
WHERE NOT EXISTS (
  SELECT 1 FROM srv_cat_periodos_salario p WHERE p.clave = semilla.clave
);

-- Columnas nuevas, índices y restricciones protegidos individualmente para
-- permitir reanudar el script después de una ejecución parcial.
SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_actividades' AND COLUMN_NAME = 'tipo_ejecutor'),
  'DO 0',
  'ALTER TABLE srv_tra_actividades ADD COLUMN tipo_ejecutor VARCHAR(20) NOT NULL DEFAULT ''tecnico'''
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_actividades' AND COLUMN_NAME = 'idproveedor'),
  'DO 0',
  'ALTER TABLE srv_tra_actividades ADD COLUMN idproveedor BIGINT NULL DEFAULT NULL'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_actividades' AND COLUMN_NAME = 'tarifa_hora'),
  'DO 0',
  'ALTER TABLE srv_tra_actividades ADD COLUMN tarifa_hora DECIMAL(14,4) NULL DEFAULT NULL'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_actividades' AND COLUMN_NAME = 'idhistorial_tarifa'),
  'DO 0',
  'ALTER TABLE srv_tra_actividades ADD COLUMN idhistorial_tarifa BIGINT NULL DEFAULT NULL'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_actividades' AND COLUMN_NAME = 'tarifa_asignada_at'),
  'DO 0',
  'ALTER TABLE srv_tra_actividades ADD COLUMN tarifa_asignada_at DATETIME NULL DEFAULT NULL'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_actividades' AND COLUMN_NAME = 'iniciado_por'),
  'DO 0',
  'ALTER TABLE srv_tra_actividades ADD COLUMN iniciado_por BIGINT NULL DEFAULT NULL'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_actividades' AND COLUMN_NAME = 'finalizado_por'),
  'DO 0',
  'ALTER TABLE srv_tra_actividades ADD COLUMN finalizado_por BIGINT NULL DEFAULT NULL'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_actividades' AND COLUMN_NAME = 'proveedor_razon_social'),
  'DO 0',
  'ALTER TABLE srv_tra_actividades ADD COLUMN proveedor_razon_social VARCHAR(200) NULL DEFAULT NULL'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_actividades' AND COLUMN_NAME = 'proveedor_rfc'),
  'DO 0',
  'ALTER TABLE srv_tra_actividades ADD COLUMN proveedor_rfc VARCHAR(13) NULL DEFAULT NULL'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_evidencias' AND COLUMN_NAME = 'idactividad'),
  'DO 0',
  'ALTER TABLE srv_tra_evidencias ADD COLUMN idactividad BIGINT NULL DEFAULT NULL'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_evidencias' AND COLUMN_NAME = 'tipo_documento'),
  'DO 0',
  'ALTER TABLE srv_tra_evidencias ADD COLUMN tipo_documento VARCHAR(20) NULL DEFAULT NULL'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.STATISTICS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_actividades' AND INDEX_NAME = 'idx_srv_actividades_proveedor'),
  'DO 0',
  'ALTER TABLE srv_tra_actividades ADD KEY idx_srv_actividades_proveedor (idproveedor, estado, idorden)'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.STATISTICS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_actividades' AND INDEX_NAME = 'idx_srv_actividades_ejecutor'),
  'DO 0',
  'ALTER TABLE srv_tra_actividades ADD KEY idx_srv_actividades_ejecutor (idorden, tipo_ejecutor, estado)'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.STATISTICS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_actividades' AND INDEX_NAME = 'idx_srv_actividades_hist_tarifa'),
  'DO 0',
  'ALTER TABLE srv_tra_actividades ADD KEY idx_srv_actividades_hist_tarifa (idhistorial_tarifa)'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.STATISTICS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_evidencias' AND INDEX_NAME = 'idx_srv_evidencias_actividad_doc'),
  'DO 0',
  'ALTER TABLE srv_tra_evidencias ADD KEY idx_srv_evidencias_actividad_doc (idactividad, tipo_documento, estado)'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_actividades' AND CONSTRAINT_NAME = 'fk_srv_actividades_proveedor'),
  'DO 0',
  'ALTER TABLE srv_tra_actividades ADD CONSTRAINT fk_srv_actividades_proveedor FOREIGN KEY (idproveedor) REFERENCES srv_cat_proveedores (idproveedor)'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_actividades' AND CONSTRAINT_NAME = 'fk_srv_actividades_hist_tarifa'),
  'DO 0',
  'ALTER TABLE srv_tra_actividades ADD CONSTRAINT fk_srv_actividades_hist_tarifa FOREIGN KEY (idhistorial_tarifa) REFERENCES srv_tra_tarifas_historial (idhistorial_tarifa)'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_evidencias' AND CONSTRAINT_NAME = 'fk_srv_evidencias_actividad'),
  'DO 0',
  'ALTER TABLE srv_tra_evidencias ADD CONSTRAINT fk_srv_evidencias_actividad FOREIGN KEY (idactividad) REFERENCES srv_tra_actividades (idactividad)'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_actividades' AND CONSTRAINT_NAME = 'chk_srv_actividades_ejecutor'),
  'DO 0',
  'ALTER TABLE srv_tra_actividades ADD CONSTRAINT chk_srv_actividades_ejecutor CHECK ((tipo_ejecutor = ''tecnico'' AND idproveedor IS NULL) OR (tipo_ejecutor = ''proveedor'' AND idproveedor IS NOT NULL AND tecnicoid IS NULL AND tarifa_hora IS NULL AND idhistorial_tarifa IS NULL AND tarifa_asignada_at IS NULL AND horas_reales IS NULL))'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_actividades' AND CONSTRAINT_NAME = 'chk_srv_actividades_tarifa'),
  'DO 0',
  'ALTER TABLE srv_tra_actividades ADD CONSTRAINT chk_srv_actividades_tarifa CHECK (tarifa_hora IS NULL OR tarifa_hora >= 0)'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

SET @srv_sql := IF(
  EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'srv_tra_evidencias' AND CONSTRAINT_NAME = 'chk_srv_evidencias_documento'),
  'DO 0',
  'ALTER TABLE srv_tra_evidencias ADD CONSTRAINT chk_srv_evidencias_documento CHECK (tipo_documento IS NULL OR (tipo_documento IN (''cotizacion'', ''factura'') AND idactividad IS NOT NULL AND tipo_archivo = ''documento''))'
);
PREPARE srv_stmt FROM @srv_sql;
EXECUTE srv_stmt;
DEALLOCATE PREPARE srv_stmt;

-- Resumen de estructura y clasificación, sin datos salariales ni personales.
SELECT tipo_ejecutor, COUNT(*) AS actividades
FROM srv_tra_actividades GROUP BY tipo_ejecutor LIMIT 2;
