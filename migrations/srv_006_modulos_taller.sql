-- =============================================================================
-- Módulo de Servicios - Alta de los módulos Agenda y Bandeja del técnico (MVP3)
-- Script: migrations/srv_006_modulos_taller.sql
-- Autor: Cristian Leos            Fecha: 2026-12-17
-- Requiere: srv_002_modulos_permisos.sql y srv_004_modulo_catalogos.sql
-- Idempotente: se puede correr varias veces. No cambia permisos ya asignados.
--
-- Uso de los permisos:
--   SRV_AGENDA   r ver · w programar · u reprogramar y revisar tramos · d quitar
--   SRV_BANDEJA  r ver sus actividades · u registrar avance (w y d no se usan)
--
-- SRV_BANDEJA r también define quién es técnico: los usuarios activos de la
-- planta con ese permiso aparecen para asignarles trabajo. Para ver el menú, el
-- rol necesita además SRV_SERVICIOS r.
--
-- Da permisos al rol "Desarrollador local". Donde ese rol no existe solo crea
-- los módulos: los permisos se asignan en la pantalla de Roles.
--
-- Al final imprime los idmodulo para las constantes de Config. Los IDs pueden
-- ser distintos en cada ambiente; no copies los de otro.
-- =============================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_general_ci;

-- 1. Módulos (modulo.idmodulo es AUTO_INCREMENT; se identifican por título)
INSERT INTO modulo (titulo, descripcion, status)
SELECT '<strong>Servicios - </strong> Agenda del taller', 'Programación de actividades, técnicos, lugares y revisión de tiempos', 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM modulo WHERE titulo = '<strong>Servicios - </strong> Agenda del taller');

INSERT INTO modulo (titulo, descripcion, status)
SELECT '<strong>Servicios - </strong> Bandeja del técnico', 'Actividades asignadas al técnico y registro de avance', 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM modulo WHERE titulo = '<strong>Servicios - </strong> Bandeja del técnico');

SET @mod_menu      := (SELECT idmodulo FROM modulo WHERE titulo = '<strong>Servicios - </strong> Menú' LIMIT 1);
SET @mod_ordenes   := (SELECT idmodulo FROM modulo WHERE titulo = '<strong>Servicios - </strong> Órdenes de servicio' LIMIT 1);
SET @mod_catalogos := (SELECT idmodulo FROM modulo WHERE titulo = '<strong>Servicios - </strong> Catálogos' LIMIT 1);
SET @mod_agenda    := (SELECT idmodulo FROM modulo WHERE titulo = '<strong>Servicios - </strong> Agenda del taller' LIMIT 1);
SET @mod_bandeja   := (SELECT idmodulo FROM modulo WHERE titulo = '<strong>Servicios - </strong> Bandeja del técnico' LIMIT 1);
SET @rolid         := (SELECT idrol FROM rol WHERE nombrerol = 'Desarrollador local' LIMIT 1);

-- 2. Permisos del rol local (solo si el rol existe y aún no tiene el permiso)
INSERT INTO permisos (rolid, moduloid, r, w, u, d)
SELECT @rolid, m.idmodulo, 1, IF(m.idmodulo = @mod_agenda, 1, 0), 1, IF(m.idmodulo = @mod_agenda, 1, 0)
FROM modulo m
WHERE m.idmodulo IN (@mod_agenda, @mod_bandeja)
  AND @rolid IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM permisos p WHERE p.rolid = @rolid AND p.moduloid = m.idmodulo);

-- 3. Resultado: IDs para Config. Ninguno debe salir NULL; si falta alguno de los
--    tres primeros, falta correr srv_002 o srv_004.
SELECT @mod_menu AS SRV_SERVICIOS, @mod_ordenes AS SRV_ORDENES, @mod_catalogos AS SRV_CATALOGOS,
       @mod_agenda AS SRV_AGENDA, @mod_bandeja AS SRV_BANDEJA;
SELECT p.rolid, p.moduloid, p.r, p.w, p.u, p.d
FROM permisos p WHERE p.moduloid IN (@mod_agenda, @mod_bandeja);
