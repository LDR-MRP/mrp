-- =============================================================================
-- Módulo de Servicios - Alta de módulos (MVP-02)
-- Script: migrations/srv_002_modulos_permisos.sql
-- Los permisos se asignan desde Roles en todos los ambientes.
-- =============================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_general_ci;

-- Una colisión en cualquiera de las siete reservas bloquea todas las altas.
SET @srv_reservas_ok := NOT EXISTS (
    SELECT 1
    FROM modulo m
    JOIN (
        SELECT 208 AS idmodulo, '<strong>Servicios - </strong> Menú' AS titulo
        UNION ALL SELECT 209 AS idmodulo, '<strong>Servicios - </strong> Órdenes de servicio' AS titulo
        UNION ALL SELECT 210 AS idmodulo, '<strong>Servicios - </strong> Catálogos' AS titulo
        UNION ALL SELECT 211 AS idmodulo, '<strong>Servicios - </strong> Agenda del taller' AS titulo
        UNION ALL SELECT 212 AS idmodulo, '<strong>Servicios - </strong> Bandeja del técnico' AS titulo
        UNION ALL SELECT 213 AS idmodulo, '<strong>Servicios - </strong> Tarifas' AS titulo
        UNION ALL SELECT 214 AS idmodulo, '<strong>Servicios - </strong> Almacén' AS titulo
    ) esperado ON m.idmodulo = esperado.idmodulo OR m.titulo = esperado.titulo
    WHERE m.idmodulo <> esperado.idmodulo
       OR NOT (BINARY m.titulo <=> BINARY esperado.titulo)
);

INSERT INTO modulo (idmodulo, titulo, descripcion, status)
SELECT 208, '<strong>Servicios - </strong> Menú', 'Módulo de Servicios: OT de pintura y mecánica por VIN', 1
FROM DUAL
WHERE @srv_reservas_ok
  AND NOT EXISTS (
      SELECT 1 FROM modulo
      WHERE idmodulo = 208 OR titulo = '<strong>Servicios - </strong> Menú'
  );

INSERT INTO modulo (idmodulo, titulo, descripcion, status)
SELECT 209, '<strong>Servicios - </strong> Órdenes de servicio', 'Bandeja, apertura, seguimiento, calidad y cierre de OT', 1
FROM DUAL
WHERE @srv_reservas_ok
  AND NOT EXISTS (
      SELECT 1 FROM modulo
      WHERE idmodulo = 209 OR titulo = '<strong>Servicios - </strong> Órdenes de servicio'
  );

-- Mostrar las altas de este script y cualquier colisión en las demás reservas.
SELECT esperado.idmodulo, esperado.titulo,
       IF(MIN(m.idmodulo = esperado.idmodulo AND (BINARY m.titulo <=> BINARY esperado.titulo)),
          'OK', 'CONFLICTO') AS resultado
FROM (
        SELECT 208 AS idmodulo, '<strong>Servicios - </strong> Menú' AS titulo
        UNION ALL SELECT 209 AS idmodulo, '<strong>Servicios - </strong> Órdenes de servicio' AS titulo
        UNION ALL SELECT 210 AS idmodulo, '<strong>Servicios - </strong> Catálogos' AS titulo
        UNION ALL SELECT 211 AS idmodulo, '<strong>Servicios - </strong> Agenda del taller' AS titulo
        UNION ALL SELECT 212 AS idmodulo, '<strong>Servicios - </strong> Bandeja del técnico' AS titulo
        UNION ALL SELECT 213 AS idmodulo, '<strong>Servicios - </strong> Tarifas' AS titulo
        UNION ALL SELECT 214 AS idmodulo, '<strong>Servicios - </strong> Almacén' AS titulo
) esperado
LEFT JOIN modulo m ON m.idmodulo = esperado.idmodulo OR m.titulo = esperado.titulo
GROUP BY esperado.idmodulo, esperado.titulo
HAVING esperado.idmodulo IN (208, 209) OR (COUNT(m.idmodulo) > 0 AND resultado = 'CONFLICTO')
ORDER BY esperado.idmodulo;
