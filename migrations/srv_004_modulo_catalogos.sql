-- =============================================================================
-- Módulo de Servicios - Alta del módulo Catálogos y sus permisos (MVP2)
-- Script: migrations/srv_004_modulo_catalogos.sql
-- Autor: Cristian Leos            Fecha: 2026-12-16
-- Requiere: srv_002_modulos_permisos.sql
-- Idempotente: se puede correr varias veces.
--
-- Crea el módulo de administración de catálogos, separado de operar OT, y da
-- permisos r/w/u/d al rol "Desarrollador local". En ambientes donde ese rol no
-- existe solo crea el módulo: los permisos se asignan en la pantalla de Roles.
--
-- Al final imprime los idmodulo para las constantes de Config. Los IDs pueden
-- ser distintos en cada ambiente; no copies los de otro.
-- =============================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_general_ci;

-- 1. Módulo (modulo.idmodulo es AUTO_INCREMENT; se identifica por título)
INSERT INTO modulo (titulo, descripcion, status)
SELECT '<strong>Servicios - </strong> Catálogos', 'Tipos de servicio, campos técnicos y checklist de calidad', 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM modulo WHERE titulo = '<strong>Servicios - </strong> Catálogos');

SET @mod_menu      := (SELECT idmodulo FROM modulo WHERE titulo = '<strong>Servicios - </strong> Menú' LIMIT 1);
SET @mod_ordenes   := (SELECT idmodulo FROM modulo WHERE titulo = '<strong>Servicios - </strong> Órdenes de servicio' LIMIT 1);
SET @mod_catalogos := (SELECT idmodulo FROM modulo WHERE titulo = '<strong>Servicios - </strong> Catálogos' LIMIT 1);
SET @rolid         := (SELECT idrol FROM rol WHERE nombrerol = 'Desarrollador local' LIMIT 1);

-- 2. Permisos del rol local (solo si el rol existe y aún no tiene el permiso)
INSERT INTO permisos (rolid, moduloid, r, w, u, d)
SELECT @rolid, m.idmodulo, 1, 1, 1, 1
FROM modulo m
WHERE m.idmodulo = @mod_catalogos
  AND @rolid IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM permisos p WHERE p.rolid = @rolid AND p.moduloid = m.idmodulo);

-- 3. Resultado: IDs para Config. Ninguno debe salir NULL; si SRV_SERVICIOS o
--    SRV_ORDENES salen NULL, falta correr srv_002.
SELECT @mod_menu AS SRV_SERVICIOS, @mod_ordenes AS SRV_ORDENES, @mod_catalogos AS SRV_CATALOGOS;
SELECT p.rolid, p.moduloid, p.r, p.w, p.u, p.d
FROM permisos p WHERE p.moduloid = @mod_catalogos;
