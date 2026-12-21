# Procedimiento de habilitación por ambiente

Pasos para habilitar el módulo de Servicios (OT, catálogos, agenda del taller y bandeja del técnico) en un ambiente. Es el único procedimiento vigente: cubre MVP1, MVP2, MVP3 y los checklists configurables (`srv_007`), más proveedores y tarifas de MVP4 (`srv_008` y `srv_009`).

**Importa el orden:** la base y las constantes van **antes** de publicar el código. Por eso los pasos 1 a 3 se hacen antes de integrar el PR. El código anterior sigue funcionando con la base ya migrada.

**Al revés no funciona.** Con el código del MVP3 y sin `srv_005`, no se puede iniciar, enviar a calidad, cancelar ni guardar la ejecución de ninguna OT. Responden 503 "Falta habilitar la agenda del taller: srv_005" y lo registran en el log. No se guarda nada a medias; al correr `srv_005` vuelven a funcionar.

**Pendiente de confirmar con Carlos:**
- Si staging se despliega automáticamente al integrar el PR.
- Quién corre las migraciones en cada ambiente.

## 1. Respaldo
Respalda la base. El DDL de MySQL no se revierte con `ROLLBACK`.

## 2. Migraciones
Corre los scripts de `migrations/` en este orden usando `mysql --default-character-set=utf8mb4` para preservar los acentos de los datos iniciales. Todos se pueden repetir: no duplican datos ni pisan lo editado en pantalla.

| Orden | Script | Qué hace | Cómo saber que salió bien |
| --- | --- | --- | --- |
| 1 | `srv_001_ddl.sql` | 6 tablas de la OT | Sin errores |
| 2 | `srv_002_modulos_permisos.sql` | Módulos Menú y Órdenes de servicio | Imprime sus `idmodulo` |
| 3 | `srv_003_catalogos.sql` | 5 tablas de catálogos, Pintura y Mecánica, y la configuración de las OT existentes | `ordenes_sin_config` = 0 |
| 4 | `srv_004_modulo_catalogos.sql` | Módulo Catálogos | Imprime los tres `idmodulo`; ninguno sale `NULL` |
| 5 | `srv_005_agenda.sql` | 4 tablas del taller: lugares, programación, tramos y correcciones | Sin errores |
| 6 | `srv_006_modulos_taller.sql` | Módulos Agenda del taller y Bandeja del técnico | Imprime los cinco `idmodulo`; ninguno sale `NULL` |
| 7 | `srv_007_checklist_inicial.sql` | Columna `checklist` en `srv_cat_checklist` (`inicial` o `calidad`) y llaves únicas por checklist. No carga reactivos | Muestra la columna y las dos llaves con `checklist` |
| 8 | `srv_008_proveedores_tarifas.sql` | Cinco tablas de proveedores, periodos, tarifas e historial; columnas de actividades y evidencias | Sin errores, periodos iniciales 48/96/208 horas |
| 9 | `srv_009_modulo_tarifas.sql` | Módulo Tarifas y permisos del rol local | Imprime SRV_TARIFAS y sus permisos |

- Si el ambiente ya tiene los primeros, basta con los que falten, en orden. Con el MVP2 ya habilitado: `srv_005` a `srv_007`. Con el MVP3 ya habilitado: `srv_007` a `srv_009`. Con checklists configurados: `srv_008` y `srv_009`.
- Si un script falla, corrige la causa y vuelve a correrlo completo.
- Los archivos `*_rollback_local.sql` son solo para equipos locales. No se usan en staging ni en producción.

## 3. Constantes
Define en la configuración del ambiente los `idmodulo` que imprimieron `srv_006` y `srv_009`:

| Constante | Módulo |
| --- | --- |
| `SRV_SERVICIOS` | Servicios - Menú |
| `SRV_ORDENES` | Servicios - Órdenes de servicio |
| `SRV_CATALOGOS` | Servicios - Catálogos |
| `SRV_AGENDA` | Servicios - Agenda del taller |
| `SRV_BANDEJA` | Servicios - Bandeja del técnico |
| `SRV_TARIFAS` | Servicios - Tarifas |

Consulta para obtener Tarifas: `SELECT idmodulo AS SRV_TARIFAS FROM modulo WHERE titulo = '<strong>Servicios - </strong> Tarifas' LIMIT 1;`. Asignar SRV_TARIFAS exclusivamente a los roles autorizados a consultar y administrar salarios.

Opcional: `SRV_TRAMO_MAX_HORAS`, horas de un tramo de trabajo a partir de las cuales pide revisión. Si no se define, son 10.

**Los IDs cambian en cada ambiente:** no copies los de otro. Si falta una, fallan las pantallas y la API de su módulo.

## 4. Publicar el código
- Publica backend y frontend juntos.
- `composer dump-autoload` manual: **no aplica**. El autoload del proyecto localiza las clases `Srv_` por ruta.
- Tarifas requiere la extensión BCMath (disponible en mrp-app).
- Límites de PHP: el módulo depende de `max_file_uploads = 20` y `post_max_size = 100M` (y `upload_max_filesize` de al menos 10M). Con valores menores, PHP descarta sin avisar los archivos que sobran o el envío completo; la pantalla avisa antes de enviar con esos mismos límites. Subirlos sería un cambio de infraestructura aparte.
- El usuario de PHP debe poder escribir en `storage/`: ahí se guardan las evidencias, en `storage/srv_evidencias/`. La carpeta no está en el repositorio y debe conservarse entre despliegues.

## 5. Volver a correr `srv_003`
Solo si el ambiente viene del MVP1; con el MVP2 ya habilitado no hace falta. Córrelo otra vez **después** de publicar el código. Una OT abierta con el código anterior entre los pasos 2 y 4 queda sin `config_servicio`, y su dictamen de calidad responde 409. Esta corrida la repara. Confirma que `ordenes_sin_config` sea 0.

## 6. Configurar los checklists de cada tipo
**Antes de usar el módulo.** `srv_007` no carga reactivos de inspección inicial: al publicar, ningún tipo está disponible y "Nueva OT" avisa que faltan los checklists. En Catálogos, cada tipo necesita al menos un reactivo obligatorio activo en el "Checklist de inspección inicial" y en el "Checklist de inspección final".

Captura al final el reactivo obligatorio: con él, el tipo queda disponible y una OT abierta en ese momento congela los checklists como estén. Las OT abiertas antes siguen con los 9 puntos fijos.

## 7. Permisos
En la pantalla de **Roles**, con el icono de llave de cada rol:

| Para | Servicios - Menú | Órdenes de servicio | Catálogos |
| --- | --- | --- | --- |
| Consultar OT | Ver | Ver | — |
| Operar OT | Ver | Ver, Crear | — |
| Autorizar, dictaminar y cerrar | Ver | Ver, Actualizar | — |
| Cancelar OT | Ver | Ver, Eliminar | — |
| Administrar catálogos y lugares | Ver | — | Ver, Crear, Actualizar, Eliminar |

| Para | Servicios - Menú | Agenda del taller | Bandeja del técnico |
| --- | --- | --- | --- |
| Consultar la agenda | Ver | Ver | — |
| Programar | Ver | Ver, Crear | — |
| Reprogramar y revisar tiempos | Ver | Ver, Actualizar | — |
| Quitar de la agenda | Ver | Ver, Eliminar | — |
| Técnico | Ver | — | Ver, Actualizar |

- **Ver** en la bandeja define quién es técnico: solo los usuarios activos de la planta con ese permiso se pueden programar. No lo asignes a otros roles.

- Sin **Ver** en "Servicios - Menú", el rol no ve ninguna opción del módulo en el menú, aunque tenga las demás.
- `srv_002`, `srv_004` y `srv_006` solo asignan permisos al rol "Desarrollador local". En los demás ambientes se asignan aquí. Los roles definitivos dependen de P-01.

## 8. Verificación
1. El menú Servicios muestra Órdenes de servicio, Catálogos, Agenda del taller y Bandeja del técnico, según los permisos.
2. Catálogos lista Pintura (5 reactivos finales, 3 campos) y Mecánica (4 reactivos finales, 2 campos). Antes del paso 6 muestran "Falta checklist de inspección inicial"; después, `Disponible`. Los conteos aplican si nadie los ha editado.
3. "Nueva OT" ofrece los tipos configurados en el paso 6.
4. Una OT anterior al cambio abre y muestra su checklist original; su inspección inicial pide los 9 puntos.
5. La agenda abre, y al programar aparecen los técnicos de la planta.
6. Solo en staging, la prueba pendiente del 409: ver el caso 15 de `guion-pruebas.md`.

## Si hay que regresar el código
Regresa solo el código y deja la base como está. El código del MVP1 solo reconoce `pintura` y `mecanica`: no uses las OT de otros tipos hasta volver a publicar el MVP2. Al publicarlo, repite el paso 5.

Si regresas del MVP3 al MVP2, los tiempos medidos se conservan en la base, pero el código anterior permite cambiar a mano las horas y no cierra los tramos. Antes de regresar, pide a los técnicos terminar o pausar lo que tengan abierto.

## Zona horaria: pendiente de confirmar con Carlos
**Qué zona usan MySQL y PHP en staging y producción.** En local, MySQL guarda en UTC: `created_at` sale 6 horas adelantada y los filtros "Creada desde/hasta" ubican en el día siguiente las OT creadas después de las 18:00. Es de todo el MRP, no del módulo, y no se corrige aquí.

Las tablas de `srv_005` guardan hora de México, escrita por PHP, sin depender de la zona de MySQL. Los reportes que las crucen con `created_at` de las demás tablas deben considerarlo (P-13).
