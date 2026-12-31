# Procedimiento de habilitación por ambiente

Pasos para habilitar el módulo de Servicios en un ambiente. El procedimiento cubre MVP1 a MVP3, los checklists configurables (`srv_007`), tarifas y proveedores MRP de MVP4 (`srv_008` y `srv_009`), almacén de MVP6 (`srv_010` y `srv_011`) y costo real y horas extra de MVP8 (`srv_012`).

**Importa el orden:** la base y las constantes van **antes** de publicar el código. Por eso los pasos 1 a 3 se hacen antes de integrar el PR. D82 requiere publicar conjuntamente el código nuevo y el esquema final de Servicios. La variante A se aplica porque pruebasmrp carece de tablas srv_ y no existe otro ambiente con el esquema legado. En local se descartan los datos de prueba de Servicios y se reconstruye desde srv_001.

Para MVP6, coordina la ventana de publicación para que no se abran OT entre `srv_010` y la publicación del código. El script identifica las OT existentes como históricas y cambia el valor por omisión de las nuevas a 0. Las OT creadas desde ese punto deben operar sus materiales con el código de almacén.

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
| 2 | `srv_002_modulos_permisos.sql` | Módulos Menú y Órdenes de servicio | Revisa el ID y el resultado `OK` de cada módulo |
| 3 | `srv_003_catalogos.sql` | 5 tablas de catálogos, Pintura y Mecánica, y la configuración de las OT existentes | `ordenes_sin_config` = 0 |
| 4 | `srv_004_modulo_catalogos.sql` | Módulo Catálogos | Revisa el ID y el resultado `OK` de cada módulo |
| 5 | `srv_005_agenda.sql` | 4 tablas del taller: lugares, programación, tramos y correcciones | Sin errores |
| 6 | `srv_006_modulos_taller.sql` | Módulos Agenda del taller y Bandeja del técnico | Revisa el ID y el resultado `OK` de cada módulo |
| 7 | `srv_007_checklist_inicial.sql` | Columna `checklist` en `srv_cat_checklist` (`inicial` o `calidad`) y llaves únicas por checklist. No carga reactivos | Muestra la columna y las dos llaves con `checklist` |
| 8 | `srv_008_proveedores_tarifas.sql` | Tres tablas de periodos, tarifas e historial; actividades con ID lógico MRP, identidad fiscal congelada y columnas de evidencias | Sin errores, periodos iniciales 48/96/208 horas |
| 9 | `srv_009_modulo_tarifas.sql` | Módulo Tarifas | Revisa el ID y el resultado `OK` de cada módulo |
| 10 | `srv_010_almacen_servicio.sql` | 12 tablas de catálogos e inventario, motivos iniciales y parámetro de variación; amplía órdenes y materiales; vales con ID lógico MRP y razón social congelada | Sin errores, motivos y umbral inicial de 10 % disponibles; OT existentes marcadas históricas, valor por omisión 0 en nuevas |
| 11 | `srv_011_modulo_almacen.sql` | Módulo Almacén con ID reservado 214 | Revisa el ID y el resultado `OK` de cada módulo |
| 12 | `srv_012_horas_extra.sql` | Marca, estado, origen, factor y resolución en tramos. Marcas anterior y nueva en correcciones. Índice `ix_srv_tramos_pendientes` | `SRV_HE_FACTOR` inicial `2.00` si faltaba. Los tramos existentes conservan su costo |

- D82 reescribe `srv_008` y `srv_010` para instalación desde cero. En una instalación nueva se ejecuta la serie 001–012. En local legado se usa la reconstrucción descrita abajo. Si ya está instalada la serie 001–011, aplica solo `srv_012` antes de publicar MVP8-03.
- Antes de ejecutar `srv_012`, registra si `SRV_HE_FACTOR` ya existía. Verifica que se conserve su valor al repetir la migración. Comprueba que los índices únicos de `actividad_abierta` y `tecnico_ocupado` sigan activos y que el índice de pendientes use `idorden, estatus_extra, idactividad`.
- Los scripts 002, 004, 006, 009 y 011 revisan las siete reservas antes de cada migración. Si un ID tiene otro título o el título ocupa otro ID, las cinco bloquean todas las altas. Ejecuta la serie sin altas concurrentes.
- Cada script muestra sus módulos y las colisiones detectadas en las otras reservas. Si aparece `CONFLICTO` o el verificador marca `FALLA`, detén la habilitación, no asignes permisos y revisa el caso con Carlos.
- `srv_010` conserva la clasificación histórica al volver a ejecutarse. Los materiales anteriores quedan con `idinsumo` nullable y se conservan sus cantidades y costos manuales; las OT nuevas se crean con `materiales_historicos=0`. El script no convierte inventarios existentes en vales iniciales.
- Si un script falla, corrige la causa y vuelve a correrlo completo.
- Los archivos `*_rollback_local.sql` anteriores corresponden a sus esquemas de origen. Para la reconstrucción local D82 se usa el archivo indicado abajo.

### Reconstrucción local D82 (variante A)

Cristian ejecuta desde la raíz del repositorio con la aplicación sin operaciones de Servicios en curso. Se descartan las tablas de prueba de Servicios. El script ignorado `migrations/srv_reconstruir_servicios_local.sql` elimina exclusivamente tablas de Servicios en orden de dependencias. Los módulos, permisos y constantes existentes se conservan. Cada alta comprueba que el ID y el título estén libres. Los permisos se administran en Roles.

```bash
(
  set -e
  MYSQL_PWD="$(printenv DBPASS || true)"
  if [ -z "$MYSQL_PWD" ]; then
    read -r -s -p 'Contraseña MySQL local: ' MYSQL_PWD
    printf '\n'
  fi
  export MYSQL_PWD
  docker exec -i -e MYSQL_PWD mrp-db mysql -uroot --default-character-set=utf8mb4 db_mrp < migrations/srv_reconstruir_servicios_local.sql
  restantes="$(docker exec -i -e MYSQL_PWD mrp-db mysql -uroot --default-character-set=utf8mb4 --batch --skip-column-names db_mrp -e "SHOW TABLES LIKE 'srv\_%'")"
  if [ -n "$restantes" ]; then
    printf 'Todavía existen tablas srv_:\n%s\n' "$restantes"
    exit 1
  fi
  for script in srv_001_ddl.sql srv_002_modulos_permisos.sql srv_003_catalogos.sql srv_004_modulo_catalogos.sql srv_005_agenda.sql srv_006_modulos_taller.sql srv_007_checklist_inicial.sql srv_008_proveedores_tarifas.sql srv_009_modulo_tarifas.sql srv_010_almacen_servicio.sql srv_011_modulo_almacen.sql srv_012_horas_extra.sql; do
    docker exec -i -e MYSQL_PWD mrp-db mysql -uroot --default-character-set=utf8mb4 db_mrp < "migrations/$script"
  done
)
```

El bloque se detiene ante el primer error y exige que `SHOW TABLES LIKE 'srv\_%'` devuelva vacío después del script local, antes de recrear las tablas. La reconstrucción local conserva los IDs y las asignaciones existentes; los pasos de respaldo general y configuración de constantes corresponden a una habilitación nueva. Tras reconstruir, ejecutar la suite completa `docker exec mrp-app php tests/servicios/test_tarifas.php` y `docker exec -e SRV_E2E=1 mrp-app php tests/servicios/test_e2e_mvp4.php`. E2E selecciona únicamente el ID de un proveedor elegible existente para su planta; si no hay, omite el caso 3b.

## 3. Constantes
Define estos enteros en `Config/Config.php` después de las migraciones. Los IDs 208–214 están reservados en todos los ambientes. El título incluye un espacio después de `</strong>`.

| Constante | ID | Título exacto |
| --- | --- | --- |
| `SRV_SERVICIOS` | 208 | `<strong>Servicios - </strong> Menú` |
| `SRV_ORDENES` | 209 | `<strong>Servicios - </strong> Órdenes de servicio` |
| `SRV_CATALOGOS` | 210 | `<strong>Servicios - </strong> Catálogos` |
| `SRV_AGENDA` | 211 | `<strong>Servicios - </strong> Agenda del taller` |
| `SRV_BANDEJA` | 212 | `<strong>Servicios - </strong> Bandeja del técnico` |
| `SRV_TARIFAS` | 213 | `<strong>Servicios - </strong> Tarifas` |
| `SRV_ALMACEN` | 214 | `<strong>Servicios - </strong> Almacén` |

Opcional: `SRV_TRAMO_MAX_HORAS`, horas de un tramo de trabajo a partir de las cuales pide revisión. Si no se define, son 10.

### Verificación antes de otorgar permisos

Desde la raíz del MRP, con el usuario de PHP y la configuración del servidor, ejecuta:

```sh
php -d auto_prepend_file=Config/Config.php tests/servicios/verificar_habilitacion.php
```

El script consulta módulos y permisos en una transacción de solo lectura. Revisa cada `OK` y detente ante `FALLA` o un código de salida distinto de cero. El listado de roles es informativo y puede estar vacío antes del paso 7. Comprueba los límites y BCMath también en FPM si difieren de CLI. Crea `storage/srv_evidencias/` y `Logs/` con escritura para PHP antes de verificar.

## 4. Publicar el código
- Publica backend y frontend juntos.
- `composer dump-autoload` manual: **no aplica**. El autoload del proyecto localiza las clases `Srv_` por ruta.
- Tarifas y almacén requieren la extensión BCMath (disponible en mrp-app).
- Límites de PHP: el módulo depende de `max_file_uploads = 20` y `post_max_size = 100M` (y `upload_max_filesize` de al menos 10M). Con valores menores, PHP descarta sin avisar los archivos que sobran o el envío completo; la pantalla avisa antes de enviar con esos mismos límites. Subirlos sería un cambio de infraestructura aparte.
- El usuario de PHP debe poder escribir en `storage/`: ahí se guardan las evidencias, en `storage/srv_evidencias/`. La carpeta no está en el repositorio y debe conservarse entre despliegues.

## 5. Volver a correr `srv_003`
Solo si el ambiente viene del MVP1; con el MVP2 ya habilitado no hace falta. Córrelo otra vez **después** de publicar el código. Una OT abierta con el código anterior entre los pasos 2 y 4 queda sin `config_servicio`, y su dictamen de calidad responde 409. Esta corrida la repara. Confirma que `ordenes_sin_config` sea 0.

## 6. Configurar los checklists de cada tipo
**Antes de usar el módulo.** `srv_007` no carga reactivos de inspección inicial: al publicar, ningún tipo está disponible y "Nueva OT" avisa que faltan los checklists. En Catálogos, cada tipo necesita al menos un reactivo obligatorio activo en el "Checklist de inspección inicial" y en el "Checklist de inspección final".

Captura al final el reactivo obligatorio: con él, el tipo queda disponible y una OT abierta en ese momento congela los checklists como estén. Las OT abiertas antes siguen con los 9 puntos fijos.

### 6.1 Carga inicial de almacén (MVP6)

Antes de registrar materiales en OT nuevas, un administrador con permisos de almacén prepara los siguientes datos desde Almacén → Configuración, después de asignarle los permisos del paso 7.

1. **Unidades:** crear claves, nombres y decimales de las unidades de trabajo aprobadas (0–4). Por ejemplo, PZA con 0 decimales y L con 3, según la precisión de captura requerida.
2. **Almacenes:** crear una clave y nombre por almacén de servicio, seleccionar la planta existente del MRP y asignar un responsable activo. Confirmar la planta antes de guardar, porque es inmutable.
3. **Centros de consumo:** crear las claves y nombres correspondientes a cada planta para las salidas de uso general sin OT. La planta debe coincidir con la del almacén que surte.
4. **Insumos:** registrar clave, descripción y unidad base activa. Agregar conversiones alternas con su factor de conversión a base y niveles de mínimo, reorden y máximo por almacén cuando correspondan. La base queda protegida cuando haya conversiones, niveles o movimientos.
5. **Motivos y variación:** `srv_010` carga 12 motivos para ajustes y devolución a proveedor y `SRV_ALMACEN_VARIACION_PCT=10.00` si no existían. Revisar los motivos y el parámetro con el responsable de almacén, y configurar un umbral particular por insumo si procede.
6. **Existencias de arranque:** registrar el conteo inicial aprobado con vale de Inventario inicial por almacén e insumo, indicando unidad, cantidad y costo de entrada. Verificar cantidad, valor, promedio y folio contra el conteo. El inventario inicial se admite antes del primer movimiento de ese par almacén/insumo.

Los almacenes, unidades, insumos y centros se crean en pantalla conforme al catálogo real de cada planta. Los folios y existencias se generan al registrar los vales, con el historial y auditoría del módulo.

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
- Asigna todos los permisos desde Roles, también en local. Las migraciones no modifican permisos. Los roles definitivos dependen de P-01.

| Para (MVP6) | Servicios - Menú | Órdenes de servicio | Almacén |
| --- | --- | --- | --- |
| Consultar OT y consumo | Ver | Ver | — |
| Editar el estimado de OT y adicionales | Ver | Ver, Crear | — |
| Consultar existencias, vales, kárdex y configuración de almacén | Ver | — | Ver |
| Registrar vales sin OT | Ver | — | Ver, Crear |
| Registrar salida o devolución desde OT | Ver | Ver | Ver, Crear |
| Editar catálogos admitidos, niveles, conversiones, % de variación o revertir un vale permitido | Ver | — | Ver, Actualizar |
| Dar de alta catálogos y conversiones | Ver | — | Ver, Crear |
| Inactivar/reactivar catálogos y conversiones | Ver | — | Ver, Eliminar |

- Asigna los permisos de Almacén a los roles de operación desde Roles. El estimado de OT y la consulta de consumo usan permisos de Órdenes de servicio (D80).

### MVP8-01/02 — Indicadores de costo real

Verificado en la demo el 30 de diciembre de 2026: `Srv_ordenesController` funciona aunque no figura en el classmap. El autoload del proyecto resuelve los controladores de Servicios por ruta.

1. Conceder la combinación `SRV_ORDENES r` y `SRV_TARIFAS r` solo a roles de gerencia (D92). Revisar los permisos efectivos de cada rol.
2. Comprobar la pantalla, las tres rutas y la descarga XLSX con gerencia. Verificar el 403 con un solo permiso.

### MVP8-03 — Horas extra

1. Técnico con `SRV_BANDEJA r` y `u` para consultar, marcar y revisar sus propios tramos.
2. Coordinador con `SRV_ORDENES r` para abrir la OT, `SRV_AGENDA r` para ver Agenda y `SRV_AGENDA u` para dictaminar, corregir y agregar tramos ajenos de su planta. La edición ordinaria de Ejecución requiere `SRV_ORDENES w` y el cierre requiere `SRV_ORDENES u`.
3. Gerencia con `SRV_TARIFAS r` para consultar el factor y ver el importe de horas extra. Concede también `SRV_TARIFAS u` para modificar el factor. Indicador y Excel conservan los dos permisos de lectura de D92.

## 8. Verificación
1. El menú Servicios muestra Órdenes de servicio, Catálogos, Agenda del taller, Bandeja del técnico, Tarifas y Almacén, según los permisos.
2. Catálogos lista Pintura (5 reactivos finales, 3 campos) y Mecánica (4 reactivos finales, 2 campos). Antes del paso 6 muestran "Falta checklist de inspección inicial"; después, `Disponible`. Los conteos aplican si nadie los ha editado.
3. "Nueva OT" ofrece los tipos configurados en el paso 6.
4. Una OT anterior al cambio abre y muestra su checklist original; su inspección inicial pide los 9 puntos.
5. La agenda abre, y al programar aparecen los técnicos de la planta.
6. Solo en staging, la prueba pendiente del 409: ver el caso 15 de `guion-pruebas.md`.
7. Almacén abre con sus cuatro pestañas. Configuración permite consultar unidades, almacenes, centros, insumos, motivos y variación; el valor de SRV_ALMACEN es 214 y los permisos de escritura corresponden a las acciones del paso 7.
8. Verificar, con los casos MVP6 del `guion-pruebas.md`, los datos iniciales, un vale de entrada y su saldo/kárdex, el selector de insumos de una OT nueva, la salida y devolución permitidas y los cierres con y sin consumo. Comparar una OT histórica con la captura manual previa al cambio.

9. Ejecutar HE-01 a HE-13 del guion. Confirmar que el cambio a extra deja un único tramo abierto y que el cierre concurrente con un dictamen respeta el bloqueo de la OT.

## Si hay que regresar el código
D82 requiere su esquema final y su código conjuntamente. El código anterior a D82 es incompatible con las columnas reescritas; para regresiones de versiones anteriores aplica el procedimiento de su versión. El código del MVP1 solo reconoce `pintura` y `mecanica`: no uses las OT de otros tipos hasta volver a publicar el MVP2. Al publicarlo, repite el paso 5.

Si regresas del MVP3 al MVP2, los tiempos medidos se conservan en la base, pero el código anterior permite cambiar a mano las horas y no cierra los tramos. Antes de regresar, pide a los técnicos terminar o pausar lo que tengan abierto.

Si regresas de MVP6, conserva `srv_010`, `srv_011` y sus datos. Coordina una pausa de los registros de almacén y de la captura de materiales de OT nuevas hasta volver a publicar MVP6, para conservar la correspondencia entre el costo real y los vales. Las OT históricas mantienen su captura manual. El regreso de código no revierte movimientos de almacén.

Para MVP8-03 conserva `srv_012` cuando haya horas extra registradas. La reversa `srv_012_rollback_local.sql` se reserva para una prueba local de instalación con respaldo. Si el factor ya existía, establece `@srv_012_conservar_factor = 1` en la misma sesión antes de la reversa. El script bloquea la operación si encuentra marcas, correcciones de marca o cambios del factor inicial.

## Zona horaria: pendiente de confirmar con Carlos
**Qué zona usan MySQL y PHP en staging y producción.** En local, MySQL guarda en UTC: `created_at` sale 6 horas adelantada y los filtros "Creada desde/hasta" ubican en el día siguiente las OT creadas después de las 18:00. Es de todo el MRP, no del módulo, y no se corrige aquí.

Las tablas de `srv_005` guardan hora de México, escrita por PHP, sin depender de la zona de MySQL. Los reportes que las crucen con `created_at` de las demás tablas deben considerarlo (P-13).
