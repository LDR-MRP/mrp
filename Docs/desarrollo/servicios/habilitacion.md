# Procedimiento de habilitación por ambiente

Pasos para habilitar el módulo de Servicios (OT y catálogos) en un ambiente. Es el único procedimiento vigente: cubre MVP1 y MVP2.

**Importa el orden:** la base y las constantes van **antes** de publicar el código. Por eso los pasos 1 a 3 se hacen antes de integrar el PR. El código del MVP1 sigue funcionando con la base ya migrada.

**Pendiente de confirmar con Carlos:**
- Si staging se despliega automáticamente al integrar el PR.
- Quién corre las migraciones en cada ambiente.

## 1. Respaldo
Respalda la base. El DDL de MySQL no se revierte con `ROLLBACK`.

## 2. Migraciones
Corre los scripts de `migrations/` en este orden. Todos se pueden repetir: no duplican datos ni pisan lo editado en pantalla.

| Orden | Script | Qué hace | Cómo saber que salió bien |
| --- | --- | --- | --- |
| 1 | `srv_001_ddl.sql` | 6 tablas de la OT | Sin errores |
| 2 | `srv_002_modulos_permisos.sql` | Módulos Menú y Órdenes de servicio | Imprime sus `idmodulo` |
| 3 | `srv_003_catalogos.sql` | 5 tablas de catálogos, Pintura y Mecánica, y la configuración de las OT existentes | `ordenes_sin_config` = 0 |
| 4 | `srv_004_modulo_catalogos.sql` | Módulo Catálogos | Imprime los tres `idmodulo`; ninguno sale `NULL` |

- Si `srv_001` y `srv_002` ya se corrieron en el ambiente, basta con `srv_003` y `srv_004`.
- Si un script falla, corrige la causa y vuelve a correrlo completo.
- Los archivos `*_rollback_local.sql` son solo para equipos locales. No se usan en staging ni en producción.

## 3. Constantes
Define en la configuración del ambiente los `idmodulo` que imprimió `srv_004`:

| Constante | Módulo |
| --- | --- |
| `SRV_SERVICIOS` | Servicios - Menú |
| `SRV_ORDENES` | Servicios - Órdenes de servicio |
| `SRV_CATALOGOS` | Servicios - Catálogos |

**Los IDs cambian en cada ambiente:** no copies los de otro. Sin `SRV_CATALOGOS`, la pantalla y la API de catálogos fallan.

## 4. Publicar el código
- Publica backend y frontend juntos.
- `composer dump-autoload` manual: **no aplica**. El autoload del proyecto localiza las clases `Srv_` por ruta.
- El usuario de PHP debe poder escribir en `storage/`: ahí se guardan las evidencias, en `storage/srv_evidencias/`. La carpeta no está en el repositorio y debe conservarse entre despliegues.

## 5. Volver a correr `srv_003`
Córrelo otra vez **después** de publicar el código. Una OT abierta con el código anterior entre los pasos 2 y 4 queda sin `config_servicio`, y su dictamen de calidad responde 409. Esta corrida la repara. Confirma que `ordenes_sin_config` sea 0.

## 6. Permisos
En la pantalla de **Roles**, con el icono de llave de cada rol:

| Para | Servicios - Menú | Órdenes de servicio | Catálogos |
| --- | --- | --- | --- |
| Consultar OT | Ver | Ver | — |
| Operar OT | Ver | Ver, Crear | — |
| Autorizar, dictaminar y cerrar | Ver | Ver, Actualizar | — |
| Cancelar OT | Ver | Ver, Eliminar | — |
| Administrar catálogos | Ver | — | Ver, Crear, Actualizar, Eliminar |

- Sin **Ver** en "Servicios - Menú", el rol no ve ninguna opción del módulo en el menú, aunque tenga las demás.
- `srv_002` y `srv_004` solo asignan permisos al rol "Desarrollador local". En los demás ambientes se asignan aquí. Los roles definitivos dependen de P-01.

## 7. Verificación
1. El menú Servicios muestra Órdenes de servicio y Catálogos.
2. Catálogos lista Pintura (5 reactivos, 3 campos) y Mecánica (4 reactivos, 2 campos), ambas `Disponible`. Los conteos aplican si nadie los ha editado.
3. "Nueva OT" ofrece los dos tipos.
4. Una OT anterior al cambio abre y muestra su checklist original.
5. Solo en staging, la prueba pendiente del 409: ver el caso 15 de `guion-pruebas.md`.

## Si hay que regresar el código
Regresa solo el código y deja la base como está. El código del MVP1 solo reconoce `pintura` y `mecanica`: no uses las OT de otros tipos hasta volver a publicar el MVP2. Al publicarlo, repite el paso 5.

## Zona horaria: pendiente de confirmar con Carlos
**Qué zona usan MySQL y PHP en staging y producción.** En local, MySQL guarda en UTC: `created_at` sale 6 horas adelantada y los filtros "Creada desde/hasta" ubican en el día siguiente las OT creadas después de las 18:00. Es de todo el MRP, no del módulo, y no se corrige en el MVP2.
