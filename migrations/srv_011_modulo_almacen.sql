-- =============================================================================
-- Módulo de Servicios - Alta del módulo Almacén y sus permisos (MVP6)
-- Script: migrations/srv_011_modulo_almacen.sql
-- Autor: Cristian Leos            Fecha: 2026-12-20
-- Requiere: srv_009_modulo_tarifas.sql y srv_010_almacen_servicio.sql
-- Idempotente: conserva los permisos ya asignados. SRV_ALMACEN = 214.
-- Si el ID o el título están ocupados por otro módulo, el resultado será NULL
-- y no se otorgarán permisos; revisar la colisión antes de continuar.
-- =============================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_general_ci;

-- 1. Módulo con el ID reservado para SRV_ALMACEN.
INSERT INTO modulo (idmodulo, titulo, descripcion, status)
SELECT 214, '<strong>Servicios - </strong> Almacén', 'Inventario de insumos del servicio', 1
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM modulo
    WHERE idmodulo = 214 OR titulo = '<strong>Servicios - </strong> Almacén'
);

SET @mod_almacen := (SELECT idmodulo FROM modulo WHERE idmodulo = 214 AND titulo = '<strong>Servicios - </strong> Almacén' LIMIT 1);
SET @rolid       := (SELECT idrol FROM rol WHERE idrol = 81 LIMIT 1);

-- 2. Permisos del rol 81, si existe y aún no tiene el permiso.
INSERT INTO permisos (rolid, moduloid, r, w, u, d)
SELECT @rolid, m.idmodulo, 1, 1, 1, 1
FROM modulo m
WHERE m.idmodulo = @mod_almacen
  AND @rolid IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM permisos p WHERE p.rolid = @rolid AND p.moduloid = m.idmodulo);

-- 3. Resultado: ID reservado y permisos del rol 81.
SELECT @mod_almacen AS SRV_ALMACEN;
SELECT p.rolid, p.moduloid, p.r, p.w, p.u, p.d
FROM permisos p WHERE p.moduloid = @mod_almacen AND p.rolid = @rolid;
