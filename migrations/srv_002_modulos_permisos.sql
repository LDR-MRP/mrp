-- =============================================================================
-- Módulo de Servicios - Alta de módulos y permisos (MVP-02)
-- Script: migrations/srv_002_modulos_permisos.sql
-- Idempotente: se puede correr varias veces.
--
-- Crea 2 módulos (menú padre y bandeja de OT) y da permisos r/w/u/d al rol
-- indicado en @rol_nombre. En local: el rol "Desarrollador local".
-- Los permisos para roles reales se definen al resolver P-01.
--
-- Al final imprime los idmodulo: cópialos a las constantes de Config
--   SRV_SERVICIOS = <id del menú padre>
--   SRV_ORDENES   = <id de la bandeja de OT>
-- =============================================================================

SET NAMES utf8mb4;
SET @rol_nombre := 'Desarrollador local';

-- 1. Módulos (modulo.idmodulo es AUTO_INCREMENT; se identifican por título)
INSERT INTO modulo (titulo, descripcion, status)
SELECT '<strong>Servicios - </strong> Menú', 'Módulo de Servicios: OT de pintura y mecánica por VIN', 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM modulo WHERE titulo = '<strong>Servicios - </strong> Menú');

INSERT INTO modulo (titulo, descripcion, status)
SELECT '<strong>Servicios - </strong> Órdenes de servicio', 'Bandeja, apertura, seguimiento, calidad y cierre de OT', 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM modulo WHERE titulo = '<strong>Servicios - </strong> Órdenes de servicio');

SET @mod_menu   := (SELECT idmodulo FROM modulo WHERE titulo = '<strong>Servicios - </strong> Menú' LIMIT 1);
SET @mod_ordenes:= (SELECT idmodulo FROM modulo WHERE titulo = '<strong>Servicios - </strong> Órdenes de servicio' LIMIT 1);
SET @rolid      := (SELECT idrol FROM rol WHERE nombrerol = 'Desarrollador local' LIMIT 1);

-- 2. Permisos del rol (solo si el rol existe y aún no tiene el permiso)
INSERT INTO permisos (rolid, moduloid, r, w, u, d)
SELECT @rolid, m.idmodulo, 1, 1, 1, 1
FROM modulo m
WHERE m.idmodulo IN (@mod_menu, @mod_ordenes)
  AND @rolid IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM permisos p WHERE p.rolid = @rolid AND p.moduloid = m.idmodulo);

-- 3. Resultado: copia estos IDs a Config
SELECT @rol_nombre AS rol, @rolid AS rolid,
       @mod_menu AS SRV_SERVICIOS, @mod_ordenes AS SRV_ORDENES;
SELECT p.rolid, p.moduloid, p.r, p.w, p.u, p.d
FROM permisos p WHERE p.moduloid IN (@mod_menu, @mod_ordenes);
