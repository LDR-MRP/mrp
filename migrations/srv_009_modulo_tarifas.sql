-- =============================================================================
-- Módulo de Servicios - Alta del módulo Tarifas y sus permisos (MVP4)
-- Script: migrations/srv_009_modulo_tarifas.sql
-- Autor: Cristian Leos            Fecha: 2026-12-19
-- Requiere: srv_006_modulos_taller.sql y srv_008_proveedores_tarifas.sql
-- Idempotente: se puede correr varias veces. No cambia permisos ya asignados.
--
-- Da permisos r/w/u/d al rol "Desarrollador local". En ambientes donde ese rol
-- no existe solo crea el módulo: los permisos se asignan en la pantalla de Roles.
--
-- Al final imprime el idmodulo para la constante SRV_TARIFAS de Config. El ID
-- puede ser distinto en cada ambiente; no copies el de otro.
-- =============================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_general_ci;

-- 1. Módulo (modulo.idmodulo es AUTO_INCREMENT; se identifica por título)
INSERT INTO modulo (titulo, descripcion, status)
SELECT '<strong>Servicios - </strong> Tarifas', 'Salarios, periodos y tarifas de técnicos', 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM modulo WHERE titulo = '<strong>Servicios - </strong> Tarifas');

SET @mod_tarifas := (SELECT idmodulo FROM modulo WHERE titulo = '<strong>Servicios - </strong> Tarifas' LIMIT 1);
SET @rolid       := (SELECT idrol FROM rol WHERE nombrerol = 'Desarrollador local' LIMIT 1);

-- 2. Permisos del rol local (solo si el rol existe y aún no tiene el permiso)
INSERT INTO permisos (rolid, moduloid, r, w, u, d)
SELECT @rolid, m.idmodulo, 1, 1, 1, 1
FROM modulo m
WHERE m.idmodulo = @mod_tarifas
  AND @rolid IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM permisos p WHERE p.rolid = @rolid AND p.moduloid = m.idmodulo);

-- 3. Resultado: ID para Config.
SELECT @mod_tarifas AS SRV_TARIFAS;
SELECT p.rolid, p.moduloid, p.r, p.w, p.u, p.d
FROM permisos p WHERE p.moduloid = @mod_tarifas;
