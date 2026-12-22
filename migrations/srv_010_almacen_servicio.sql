-- MVP6: almacén de materiales de Servicios. Requiere srv_001 a srv_009.
-- Ejecutar en ventana de mantenimiento, antes de habilitar la operación del almacén.
-- El porcentaje general de variación se almacena en srv_cat_parametros (P-19).
-- El porcentaje particular del insumo prevalece.
-- Las referencias a usuarios y plantas son lógicas, como en las migraciones previas.
-- Las escrituras del almacén se auditan en log_audit dentro de la transacción.

SET NAMES utf8mb4 COLLATE utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS srv_cat_almacenes (
  idalmacen BIGINT NOT NULL AUTO_INCREMENT,
  plantaid BIGINT NOT NULL,
  clave VARCHAR(30) NOT NULL,
  nombre VARCHAR(120) NOT NULL,
  responsableid BIGINT NOT NULL,
  estado TINYINT(1) NOT NULL DEFAULT 2,
  created_by BIGINT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_by BIGINT NULL,
  updated_at DATETIME NULL,
  PRIMARY KEY (idalmacen),
  UNIQUE KEY uk_srv_almacenes_clave (plantaid, clave),
  KEY idx_srv_almacenes_estado (plantaid, estado),
  KEY idx_srv_almacenes_responsable (responsableid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS srv_cat_unidades (
  idunidad BIGINT NOT NULL AUTO_INCREMENT,
  clave VARCHAR(20) NOT NULL,
  nombre VARCHAR(80) NOT NULL,
  decimales TINYINT UNSIGNED NOT NULL DEFAULT 0,
  estado TINYINT(1) NOT NULL DEFAULT 2,
  created_by BIGINT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_by BIGINT NULL,
  updated_at DATETIME NULL,
  PRIMARY KEY (idunidad),
  UNIQUE KEY uk_srv_unidades_clave (clave),
  CONSTRAINT chk_srv_unidades_decimales CHECK (decimales <= 4)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS srv_cat_insumos (
  idinsumo BIGINT NOT NULL AUTO_INCREMENT,
  clave VARCHAR(40) NOT NULL,
  descripcion VARCHAR(255) NOT NULL,
  idunidad BIGINT NOT NULL COMMENT 'Unidad base',
  variacion_pct DECIMAL(7,2) NULL COMMENT 'NULL hereda el porcentaje general',
  estado TINYINT(1) NOT NULL DEFAULT 2,
  created_by BIGINT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_by BIGINT NULL,
  updated_at DATETIME NULL,
  PRIMARY KEY (idinsumo),
  UNIQUE KEY uk_srv_insumos_clave (clave),
  KEY idx_srv_insumos_estado (estado, descripcion),
  CONSTRAINT fk_srv_insumos_unidad FOREIGN KEY (idunidad) REFERENCES srv_cat_unidades (idunidad),
  CONSTRAINT chk_srv_insumos_variacion CHECK (variacion_pct IS NULL OR variacion_pct > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS srv_cat_insumo_conversiones (
  idinsumo BIGINT NOT NULL,
  idunidad BIGINT NOT NULL COMMENT 'Unidad alterna',
  factor DECIMAL(18,6) NOT NULL COMMENT 'Multiplicador hacia la unidad base',
  estado TINYINT(1) NOT NULL DEFAULT 2,
  created_by BIGINT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_by BIGINT NULL,
  updated_at DATETIME NULL,
  PRIMARY KEY (idinsumo, idunidad),
  CONSTRAINT fk_srv_conversiones_insumo FOREIGN KEY (idinsumo) REFERENCES srv_cat_insumos (idinsumo),
  CONSTRAINT fk_srv_conversiones_unidad FOREIGN KEY (idunidad) REFERENCES srv_cat_unidades (idunidad),
  CONSTRAINT chk_srv_conversiones_factor CHECK (factor > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS srv_cat_niveles_inventario (
  idalmacen BIGINT NOT NULL,
  idinsumo BIGINT NOT NULL,
  minimo DECIMAL(14,4) NOT NULL DEFAULT 0.0000,
  punto_reorden DECIMAL(14,4) NOT NULL DEFAULT 0.0000,
  maximo DECIMAL(14,4) NULL,
  estado TINYINT(1) NOT NULL DEFAULT 2,
  created_by BIGINT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_by BIGINT NULL,
  updated_at DATETIME NULL,
  PRIMARY KEY (idalmacen, idinsumo),
  CONSTRAINT fk_srv_niveles_almacen FOREIGN KEY (idalmacen) REFERENCES srv_cat_almacenes (idalmacen),
  CONSTRAINT fk_srv_niveles_insumo FOREIGN KEY (idinsumo) REFERENCES srv_cat_insumos (idinsumo),
  CONSTRAINT chk_srv_niveles_limites CHECK (
    minimo >= 0 AND punto_reorden >= minimo AND (maximo IS NULL OR maximo >= punto_reorden)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS srv_cat_centros_consumo (
  idcentro BIGINT NOT NULL AUTO_INCREMENT,
  plantaid BIGINT NOT NULL,
  clave VARCHAR(30) NOT NULL,
  nombre VARCHAR(120) NOT NULL,
  estado TINYINT(1) NOT NULL DEFAULT 2,
  created_by BIGINT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_by BIGINT NULL,
  updated_at DATETIME NULL,
  PRIMARY KEY (idcentro),
  UNIQUE KEY uk_srv_centros_clave (plantaid, clave),
  KEY idx_srv_centros_estado (plantaid, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS srv_cat_motivos_movimiento (
  idmotivo BIGINT NOT NULL AUTO_INCREMENT,
  clave VARCHAR(40) NOT NULL,
  nombre VARCHAR(120) NOT NULL,
  aplica_a ENUM('ajuste_positivo','ajuste_negativo','devolucion_proveedor') NOT NULL,
  requiere_texto TINYINT(1) NOT NULL DEFAULT 0,
  estado TINYINT(1) NOT NULL DEFAULT 2,
  created_by BIGINT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_by BIGINT NULL,
  updated_at DATETIME NULL,
  PRIMARY KEY (idmotivo),
  UNIQUE KEY uk_srv_motivos_clave (aplica_a, clave),
  KEY idx_srv_motivos_estado (aplica_a, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO srv_cat_motivos_movimiento (clave, nombre, aplica_a, requiere_texto)
SELECT semilla.clave, semilla.nombre, semilla.aplica_a, semilla.requiere_texto
FROM (
  SELECT 'sobrante_conteo' AS clave, 'Sobrante en conteo' AS nombre, 'ajuste_positivo' AS aplica_a, 0 AS requiere_texto
  UNION ALL SELECT 'correccion_captura', 'Corrección de captura', 'ajuste_positivo', 1
  UNION ALL SELECT 'otro', 'Otro', 'ajuste_positivo', 1
  UNION ALL SELECT 'merma', 'Merma', 'ajuste_negativo', 0
  UNION ALL SELECT 'dano', 'Daño', 'ajuste_negativo', 0
  UNION ALL SELECT 'faltante_conteo', 'Faltante en conteo', 'ajuste_negativo', 0
  UNION ALL SELECT 'correccion_captura', 'Corrección de captura', 'ajuste_negativo', 1
  UNION ALL SELECT 'otro', 'Otro', 'ajuste_negativo', 1
  UNION ALL SELECT 'defectuoso', 'Defectuoso', 'devolucion_proveedor', 0
  UNION ALL SELECT 'error_pedido', 'Error en pedido', 'devolucion_proveedor', 0
  UNION ALL SELECT 'caducado', 'Caducado', 'devolucion_proveedor', 0
  UNION ALL SELECT 'otro', 'Otro', 'devolucion_proveedor', 1
) AS semilla
WHERE NOT EXISTS (
  SELECT 1 FROM srv_cat_motivos_movimiento m
  WHERE m.aplica_a = semilla.aplica_a AND m.clave = semilla.clave
);

CREATE TABLE IF NOT EXISTS srv_cat_parametros (
  clave VARCHAR(80) NOT NULL,
  valor VARCHAR(255) NOT NULL,
  updated_by BIGINT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- El servicio valida el porcentaje como decimal positivo y audita sus cambios.
INSERT INTO srv_cat_parametros (clave, valor)
SELECT 'SRV_ALMACEN_VARIACION_PCT', '10.00'
WHERE NOT EXISTS (
  SELECT 1 FROM srv_cat_parametros WHERE clave = 'SRV_ALMACEN_VARIACION_PCT'
);

-- Los materiales anteriores conservan su captura manual. Los nuevos usan el catálogo.
SET @srv010_ddl := IF(
  EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'srv_tra_materiales' AND COLUMN_NAME = 'idinsumo'),
  'SELECT 1',
  'ALTER TABLE srv_tra_materiales ADD COLUMN idinsumo BIGINT NULL'
);
PREPARE srv010_stmt FROM @srv010_ddl;
EXECUTE srv010_stmt;
DEALLOCATE PREPARE srv010_stmt;

SET @srv010_ddl := IF(
  EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'srv_tra_materiales' AND INDEX_NAME = 'idx_srv_materiales_insumo'),
  'SELECT 1',
  'ALTER TABLE srv_tra_materiales ADD KEY idx_srv_materiales_insumo (idinsumo)'
);
PREPARE srv010_stmt FROM @srv010_ddl;
EXECUTE srv010_stmt;
DEALLOCATE PREPARE srv010_stmt;

SET @srv010_ddl := IF(
  EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'srv_tra_materiales' AND CONSTRAINT_NAME = 'fk_srv_materiales_insumo'),
  'SELECT 1',
  'ALTER TABLE srv_tra_materiales ADD CONSTRAINT fk_srv_materiales_insumo FOREIGN KEY (idinsumo) REFERENCES srv_cat_insumos (idinsumo)'
);
PREPARE srv010_stmt FROM @srv010_ddl;
EXECUTE srv010_stmt;
DEALLOCATE PREPARE srv010_stmt;

-- DEFAULT 1 identifica las OT existentes al agregar la columna. Después, las
-- nuevas OT nacen con 0. Reejecutar el script conserva ambas clasificaciones.
SET @srv010_ddl := IF(
  EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'srv_tra_ordenes' AND COLUMN_NAME = 'materiales_historicos'),
  'SELECT 1',
  'ALTER TABLE srv_tra_ordenes ADD COLUMN materiales_historicos TINYINT(1) NOT NULL DEFAULT 1'
);
PREPARE srv010_stmt FROM @srv010_ddl;
EXECUTE srv010_stmt;
DEALLOCATE PREPARE srv010_stmt;

SET @srv010_ddl := IF(
  EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'srv_tra_ordenes' AND COLUMN_NAME = 'materiales_historicos' AND COLUMN_DEFAULT = '1'),
  'ALTER TABLE srv_tra_ordenes ALTER COLUMN materiales_historicos SET DEFAULT 0',
  'SELECT 1'
);
PREPARE srv010_stmt FROM @srv010_ddl;
EXECUTE srv010_stmt;
DEALLOCATE PREPARE srv010_stmt;

SET @srv010_ddl := IF(
  EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'srv_tra_ordenes' AND COLUMN_NAME = 'consumo_cero_por'),
  'SELECT 1',
  'ALTER TABLE srv_tra_ordenes ADD COLUMN consumo_cero_por BIGINT NULL'
);
PREPARE srv010_stmt FROM @srv010_ddl;
EXECUTE srv010_stmt;
DEALLOCATE PREPARE srv010_stmt;

SET @srv010_ddl := IF(
  EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'srv_tra_ordenes' AND COLUMN_NAME = 'consumo_cero_fecha'),
  'SELECT 1',
  'ALTER TABLE srv_tra_ordenes ADD COLUMN consumo_cero_fecha DATETIME NULL'
);
PREPARE srv010_stmt FROM @srv010_ddl;
EXECUTE srv010_stmt;
DEALLOCATE PREPARE srv010_stmt;

CREATE TABLE IF NOT EXISTS srv_tra_existencias (
  idalmacen BIGINT NOT NULL,
  idinsumo BIGINT NOT NULL,
  cantidad DECIMAL(14,4) NOT NULL DEFAULT 0.0000,
  valor_total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  created_by BIGINT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_by BIGINT NULL,
  updated_at DATETIME NULL,
  PRIMARY KEY (idalmacen, idinsumo),
  KEY idx_srv_existencias_insumo (idinsumo, idalmacen),
  CONSTRAINT fk_srv_existencias_almacen FOREIGN KEY (idalmacen) REFERENCES srv_cat_almacenes (idalmacen),
  CONSTRAINT fk_srv_existencias_insumo FOREIGN KEY (idinsumo) REFERENCES srv_cat_insumos (idinsumo),
  CONSTRAINT chk_srv_existencias_saldo CHECK (
    cantidad >= 0 AND valor_total >= 0 AND (cantidad > 0 OR valor_total = 0)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Bloquear el contador con FOR UPDATE e incrementarlo en la transacción del vale.
CREATE TABLE IF NOT EXISTS srv_tra_alm_folios (
  plantaid BIGINT NOT NULL,
  serie VARCHAR(20) NOT NULL,
  consecutivo BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_by BIGINT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_by BIGINT NULL,
  updated_at DATETIME NULL,
  PRIMARY KEY (plantaid, serie)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- El vale de traspaso agrupa ambas direcciones. El tipo de cada línea
-- distingue traspaso_entrada de traspaso_salida.
CREATE TABLE IF NOT EXISTS srv_tra_alm_documentos (
  iddocumento BIGINT NOT NULL AUTO_INCREMENT,
  plantaid BIGINT NOT NULL,
  serie VARCHAR(20) NOT NULL,
  consecutivo BIGINT UNSIGNED NOT NULL,
  folio VARCHAR(60) NOT NULL,
  operacion_uuid CHAR(36) NOT NULL,
  tipo ENUM('inventario_inicial','compra','devolucion_ot','ajuste_positivo',
    'traspaso','salida_ot','salida_centro_consumo','devolucion_proveedor','ajuste_negativo') NOT NULL,
  idalmacen BIGINT NOT NULL,
  idalmacen_destino BIGINT NULL,
  idorden BIGINT NULL,
  idcentro BIGINT NULL,
  idtecnico BIGINT NULL COMMENT 'Usuario que recibe',
  idproveedor_mrp BIGINT UNSIGNED NULL COMMENT 'Proveedor del maestro MRP (FK lógica)',
  proveedor VARCHAR(255) NULL COMMENT 'Razón social congelada al emitir',
  referencia VARCHAR(255) NULL,
  idmotivo BIGINT NULL,
  motivo_texto VARCHAR(500) NULL,
  iddocumento_revertido BIGINT NULL,
  created_by BIGINT NOT NULL COMMENT 'Usuario que registra el vale',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Fecha del servidor',
  PRIMARY KEY (iddocumento),
  UNIQUE KEY uk_srv_alm_documentos_folio (plantaid, folio),
  UNIQUE KEY uk_srv_alm_documentos_serie (plantaid, serie, consecutivo),
  UNIQUE KEY uk_srv_alm_documentos_operacion (operacion_uuid),
  UNIQUE KEY uk_srv_alm_documentos_reverso (iddocumento_revertido),
  KEY idx_srv_alm_documentos_orden (idorden, tipo),
  KEY idx_srv_alm_documentos_almacen (idalmacen, created_at),
  KEY idx_srv_alm_documentos_destino (idalmacen_destino, created_at),
  KEY idx_srv_alm_documentos_centro (idcentro, created_at),
  KEY idx_srv_alm_documentos_proveedor_mrp (plantaid, idproveedor_mrp, created_at),
  CONSTRAINT fk_srv_alm_documentos_folio FOREIGN KEY (plantaid, serie) REFERENCES srv_tra_alm_folios (plantaid, serie),
  CONSTRAINT fk_srv_alm_documentos_almacen FOREIGN KEY (idalmacen) REFERENCES srv_cat_almacenes (idalmacen),
  CONSTRAINT fk_srv_alm_documentos_destino FOREIGN KEY (idalmacen_destino) REFERENCES srv_cat_almacenes (idalmacen),
  CONSTRAINT fk_srv_alm_documentos_orden FOREIGN KEY (idorden) REFERENCES srv_tra_ordenes (idorden),
  CONSTRAINT fk_srv_alm_documentos_centro FOREIGN KEY (idcentro) REFERENCES srv_cat_centros_consumo (idcentro),
  CONSTRAINT fk_srv_alm_documentos_motivo FOREIGN KEY (idmotivo) REFERENCES srv_cat_motivos_movimiento (idmotivo),
  CONSTRAINT fk_srv_alm_documentos_reverso FOREIGN KEY (iddocumento_revertido) REFERENCES srv_tra_alm_documentos (iddocumento),
  CONSTRAINT chk_srv_alm_documentos_orden CHECK (
    tipo NOT IN ('salida_ot', 'devolucion_ot') OR idorden IS NOT NULL
  ),
  CONSTRAINT chk_srv_alm_documentos_centro CHECK (
    tipo <> 'salida_centro_consumo' OR idcentro IS NOT NULL
  ),
  CONSTRAINT chk_srv_alm_documentos_destino CHECK (
    (tipo = 'traspaso' AND idalmacen_destino IS NOT NULL AND idalmacen_destino <> idalmacen)
    OR (tipo <> 'traspaso' AND idalmacen_destino IS NULL)
  ),
  CONSTRAINT chk_srv_alm_documentos_motivo CHECK (
    tipo NOT IN ('ajuste_positivo', 'ajuste_negativo', 'devolucion_proveedor') OR idmotivo IS NOT NULL
  ),
  CONSTRAINT chk_srv_alm_documentos_proveedor CHECK (
    (tipo IN ('compra', 'devolucion_proveedor') AND idproveedor_mrp IS NOT NULL AND proveedor IS NOT NULL)
    OR (tipo NOT IN ('compra', 'devolucion_proveedor') AND idproveedor_mrp IS NULL AND proveedor IS NULL)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Kárdex inmutable. El saldo se bloquea con FOR UPDATE antes de escribir.
-- El consumo real se calcula por documento.idorden + idinsumo contra el estimado vigente.
-- Importe firmado: la salida a saldo cero descarga el valor restante exacto.
-- Los reversos exactos se vinculan al vale original; el servicio valida que
-- no existan movimientos posteriores y conserva cantidades e importes originales invertidos.
CREATE TABLE IF NOT EXISTS srv_tra_alm_lineas (
  idlinea BIGINT NOT NULL AUTO_INCREMENT,
  iddocumento BIGINT NOT NULL,
  idalmacen BIGINT NOT NULL,
  idinsumo BIGINT NOT NULL,
  tipo ENUM('inventario_inicial','compra','devolucion_ot','ajuste_positivo',
    'traspaso_entrada','salida_ot','salida_centro_consumo','devolucion_proveedor',
    'ajuste_negativo','traspaso_salida') NOT NULL,
  cantidad_base DECIMAL(14,4) NOT NULL COMMENT 'Positiva entrada, negativa salida',
  costo_unitario_base DECIMAL(14,4) NOT NULL,
  importe DECIMAL(14,2) NOT NULL COMMENT 'Valor con signo de la afectación',
  cantidad_capturada DECIMAL(14,4) NOT NULL,
  idunidad_capturada BIGINT NOT NULL,
  factor_usado DECIMAL(18,6) NOT NULL,
  idlinea_origen BIGINT NULL COMMENT 'Salida original para devolución de OT o línea revertida',
  existencia_resultante DECIMAL(14,4) NOT NULL,
  valor_resultante DECIMAL(14,2) NOT NULL,
  promedio_resultante DECIMAL(14,4) NOT NULL COMMENT 'Promedio ponderado histórico',
  umbral_variacion_pct DECIMAL(7,2) NULL,
  alerta_variacion_confirmada TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (idlinea),
  KEY idx_srv_alm_lineas_documento (iddocumento, idlinea),
  KEY idx_srv_alm_lineas_kardex (idalmacen, idinsumo, idlinea),
  KEY idx_srv_alm_lineas_origen (idlinea_origen),
  CONSTRAINT fk_srv_alm_lineas_documento FOREIGN KEY (iddocumento) REFERENCES srv_tra_alm_documentos (iddocumento),
  CONSTRAINT fk_srv_alm_lineas_existencia FOREIGN KEY (idalmacen, idinsumo) REFERENCES srv_tra_existencias (idalmacen, idinsumo),
  CONSTRAINT fk_srv_alm_lineas_unidad FOREIGN KEY (idunidad_capturada) REFERENCES srv_cat_unidades (idunidad),
  CONSTRAINT fk_srv_alm_lineas_origen FOREIGN KEY (idlinea_origen) REFERENCES srv_tra_alm_lineas (idlinea),
  CONSTRAINT chk_srv_alm_lineas_cantidad CHECK (cantidad_base <> 0 AND cantidad_capturada > 0 AND factor_usado > 0),
  CONSTRAINT chk_srv_alm_lineas_costo CHECK (costo_unitario_base >= 0 AND promedio_resultante >= 0),
  CONSTRAINT chk_srv_alm_lineas_importe CHECK (
    (cantidad_base > 0 AND importe >= 0) OR (cantidad_base < 0 AND importe <= 0)
  ),
  CONSTRAINT chk_srv_alm_lineas_saldo CHECK (
    existencia_resultante >= 0 AND valor_resultante >= 0
    AND (existencia_resultante > 0 OR (valor_resultante = 0 AND promedio_resultante = 0))
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
