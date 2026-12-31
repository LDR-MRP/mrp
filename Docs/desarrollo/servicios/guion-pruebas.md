# Guion de pruebas (MVP1, MVP2, MVP3, checklists configurables, MVP4 y MVP6)

Entorno: `http://localhost:8080/mrp`, usuario de prueba local, base `db_mrp` local. Cada caso se puede probar en pantalla o por API.

## Preparación por API (sin pantallas)
```bash
BASE=http://localhost:8080/mrp/api/v1
read -p "Correo: " U; read -s -p "Contraseña: " P; echo
TOKEN=$(curl -s -X POST $BASE/login -d "txtEmail=$U" --data-urlencode "txtPassword=$P" | php -r 'echo json_decode(stream_get_contents(STDIN))->data->access_token ?? "";')
unset P; H="Authorization: Bearer $TOKEN"
# VIN de prueba: uno que exista en el WMS local (no lo pegues en chats)
VIN=$(docker exec mrp-db sh -c 'mysql -N -u root -p"$MYSQL_ROOT_PASSWORD" db_mrp -e "SELECT numero_serie FROM wms_numeros_series WHERE CHAR_LENGTH(numero_serie)=17 LIMIT 1"' 2>/dev/null)
mkdir -p /tmp/srv-pruebas && cd /tmp/srv-pruebas
# Imágenes y PDF de prueba
printf '\xff\xd8\xff\xe0' > foto.jpg; head -c 2000 /dev/urandom >> foto.jpg
printf '%%PDF-1.4\n%%EOF\n' > pdi.pdf
```
Si el comando de `VIN` no funciona con tu configuración de MySQL, búscalo en phpMyAdmin y asígnalo a mano: `VIN=...`.

## Casos
| # | Caso | Pasos | Resultado esperado |
| --- | --- | --- | --- |
| 1 | Flujo completo de pintura | Abrir → inspección con foto → alcance (1 actividad, 1 material) → enviar → autorizar → iniciar actividad en Bandeja → registrar ejecución → enviar a calidad → dictamen aprobado con PDI → subir foto de cierre → cerrar | Estatus `finalizada`; `total_real` calculado; 9 o más filas en historial; `log_audit` con cada acción |
| 2 | Adicional autorizado (**no disponible en pantalla por D41**; solo por API, `POST /{id}/extras`) | En `en_proceso`: solicitar adicional → autorizar adicional | Regresa a `en_proceso`; `total_estimado` sube; la actividad adicional queda `autorizada` y debe ejecutarse antes de enviar a calidad |
| 3 | Adicional no autorizado (**no disponible en pantalla por D41**; solo por API, `POST /{id}/extras`) | Solicitar adicional → rechazar con comentario | Regresa a `en_proceso`; `total_estimado` no cambia; el adicional queda `no_autorizada` y no bloquea el envío a calidad |
| 4 | Rechazo de calidad con dos PDI | Dictamen con un reactivo Rechazado y su foto, sin observaciones → corregir → enviar a calidad → dictamen `aprobada` con PDI | Dos inspecciones de calidad (intento 1 y 2), cada una con su evidencia; termina en `liberada` |
| 5 | Cancelación | Desde `autorizada`: cancelar sin motivo, y luego con motivo | Primero 422; después `cancelada`, con el motivo en el historial; ninguna acción posterior es posible (409) |
| 6 | Validaciones y seguridad | a) Abrir con un VIN inexistente. b) Aprobar calidad sin PDI. c) `start` desde `registrada`. d) Consultar una OT de otra planta. e) Subir un `.php` renombrado a `.jpg` | a) 422 o 404. b) 422. c) 409. d) 404. e) 422 (rechazado por `finfo`) |

## Casos del MVP2 (catálogos)
Requieren permisos de `SRV_CATALOGOS` y `SRV_ORDENES`. Los escenarios CAT están en `contrato-catalogos.md`.

| # | Caso | Pasos | Resultado esperado |
| --- | --- | --- | --- |
| 7 | Tipo nuevo | En Catálogos, crear Herrería. Agregar "Tipo de soldadura" (lista MIG, TIG, Electrodo; obligatorio) y "Metros lineales" (número). Agregar los reactivos "Limpieza" (opcional), "Medidas correctas" (obligatorio) y "Soldadura uniforme" (obligatorio, con foto) | `Falta checklist` hasta el primer reactivo obligatorio; después `Disponible` y aparece en "Nueva OT" |
| 8 | Duplicados y último obligatorio | Crear "herreria"; repetir el nombre de un campo inactivo; inactivar los dos reactivos obligatorios | 409 en los tres; el segundo sugiere reactivar. Reactivar lo inactivado antes de seguir |
| 9 | Campos técnicos | Abrir una OT de Herrería, inspeccionarla y guardar el alcance sin "Tipo de soldadura"; completarlo y guardar dos veces con valores distintos | No deja guardar sin el obligatorio; después, cada campo aparece una vez con el último valor |
| 10 | Adicional con campos (**no disponible en pantalla por D41**; solo por API, `POST /{id}/extras`) | Solicitar un adicional en la OT de Herrería | Pide los mismos campos; quien autoriza los ve |
| 11 | Foto por reactivo | Rechazar calidad con "Soldadura uniforme" en `rechazado`, sin foto y con foto | Sin foto no se envía; con foto regresa a `en_proceso` y la evidencia indica el reactivo |
| 12 | Configuración congelada | Con la OT abierta, renombrar "Soldadura uniforme", inactivar "Metros lineales" y quitar TIG | La OT conserva todo; una OT nueva usa lo nuevo |
| 13 | Aprobación | Por API: `resultado=aprobada` con un reactivo en `rechazado` y `resultado=rechazada` sin ninguno. Después, en pantalla, todo en Aprobado, con PDI y sin fotos | 422 que indica el reactivo y 422 en `resultado` ("Para rechazar la calidad marca al menos un reactivo como rechazado."); después `liberada`. Cerrar la OT |
| 14 | Permisos y tipo inactivo | Con un rol de prueba: solo Ver, Ver + Crear, Ver + Actualizar, Ver + Eliminar y ninguno. Luego inactivar Herrería | Cada rol ve solo sus botones; sin Ver, "Acceso restringido". Herrería sale de "Nueva OT", sigue en el filtro y su OT se consulta |
| 15 | OT sin configuración (**pendiente, solo staging**) | Entre migrar y publicar el código, abrir una OT con el código anterior y dejarla `en_proceso`. Publicar, enviarla a calidad e intentar el dictamen. Correr `srv_003` otra vez y continuar | La pantalla avisa que falta el checklist y bloquea el envío; por API, 409. Después de `srv_003` llega hasta el cierre |

## Casos del MVP3 (taller)
Requieren dos técnicos en la misma planta (rol con Ver y Actualizar en la bandeja) y un coordinador con permisos de agenda y OT.

| # | Caso | Pasos | Resultado esperado |
| --- | --- | --- | --- |
| 16 | Lugares | Crear "Cabina 1", repetir "cabina 1", inactivarla y reactivarla | El repetido da 409. Inactiva, no se ofrece al programar |
| 17 | Programar e iniciar | Programar actividad de una OT `autorizada` con técnico A. Como técnico B intentar iniciar la actividad de A, luego hacerlo como A | B recibe 404. A inicia y cambia la OT a `en_proceso` |
| 18 | Empalme | Programar al técnico A en otra actividad a la misma hora. Guardar, y luego aceptar con motivo | Primero avisa y no guarda; después guarda y marca el empalme |
| 19 | Fecha compromiso | Programar con fin posterior a la fecha compromiso | Guarda y avisa |
| 20 | Reprogramar y quitar | Cambiar horario sin motivo y con motivo; quitar y ver el historial | Sin motivo, 422. El historial conserva lo anterior con autor y motivo |
| 21 | Bandeja completa | Como técnico A: iniciar, pausar, reanudar, poner en secado, reanudar y terminar | Las pausas y el secado cuentan en la actividad, no en horas hombre. `horas_reales` es la suma de los tramos de trabajo |
| 22 | Un trabajo a la vez | Con un trabajo abierto, iniciar otro. Poner el primero en curado e iniciar el segundo | Primero 409 con el folio abierto; después inicia |
| 23 | Solo lo propio | Como técnico B, abrir su bandeja y, por API, iniciar una actividad de A | No ve nada de A ni costos; por API, 404 |
| 24 | Ejecución con tramos | En la OT, cambiar a mano las horas de una actividad medida; después solo su costo | Las horas no se pueden cambiar (422 por API); el costo se guarda |
| 25 | Horas manuales | Capturar inicio en Ejecución y abrir la bandeja del técnico | Aparece sin el botón Iniciar; por API, 409 |
| 26 | Enviar a calidad | Enviar con una actividad en pausa; terminarla y enviar otra vez | Primero 409; después `en_calidad` |
| 27 | Tramo por revisar | Con `SRV_TRAMO_MAX_HORAS` en un valor bajo (por ejemplo, 0.01), dejar pasar el tiempo. Cerrar el tramo, corregirlo y, en otro, aprobarlo | Aparece en la pestaña "Tiempos por validar" de la agenda con el motivo; en el detalle, KPI "Tiempos por validar" con "Validar en la agenda" y Revisión "Por validar" (D44); cerrar exige motivo y deja la actividad en pausa; corregir recalcula `horas_reales` y conserva la marca original |
| 28 | Nadie revisa lo propio | Con un rol que tenga agenda y bandeja, revisar un tramo propio | 403 |
| 29 | Cancelar con trabajo abierto | Cancelar la OT mientras el técnico trabaja | El tramo se cierra con "OT cancelada" y el técnico puede iniciar otro trabajo |
| 30 | Adicional por autorizar (**no disponible en pantalla por D41**; solo por API, `POST /{id}/extras`) | Con un trabajo abierto, solicitar un adicional | El técnico puede pausar y terminar, no iniciar ni reanudar |
| 31 | Reproceso | Rechazar calidad. Programar otra vez, trabajar y terminar | Vuelve a la bandeja como reproceso; `horas_reales` suma ambos ciclos y el historial conserva el primero |
| 32 | Dos sesiones | Programar al mismo técnico y hora desde dos navegadores, a la vez. Presionar Iniciar en dos ventanas del mismo técnico | Una guarda y la otra recibe el aviso de empalme; solo queda un tramo abierto |
| 33 | Guardar ejecución parcial | En una OT `en_proceso` con una actividad medida, una sin iniciar y un material sin consumo, guardar solo el costo de la medida | Se guarda. La actividad sin iniciar sigue sin inicio y el técnico la puede iniciar en su bandeja |
| 34 | Captura manual | En una actividad sin programar, escribir solo el costo; después agregar el inicio | Sin inicio no deja guardar; con inicio, guarda |
| 35 | Detalle de la OT | Abrir Ejecución en una OT con programación y tramos | Muestra horario, técnico y lugar, los tramos por ciclo, horas hombre y tiempo de la actividad |
| 36 | Bandeja en celular | Abrir `/srv_bandeja` en un teléfono y registrar un avance; bloquear y volver | Botones cómodos, sin desplazamiento horizontal; al volver se actualiza |
| 37 | Permisos en pantalla | Rol con solo Ver en agenda; rol con solo Ver en bandeja; rol sin Catálogos | Sin botones de cambio; sin Ver en Catálogos no aparece la pestaña Lugares |

La falta de `srv_005` (503) se cubre en `test_bandeja.php`; no hace falta quitar tablas para probarla.

## Casos de checklists configurables (`srv_007`)
Requieren `srv_007` corrido, una OT de versión 1 abierta antes de correrlo (sin inspección y otra `en_calidad`) y permisos de `SRV_CATALOGOS` y `SRV_ORDENES`. Fotos de prueba: más de 20 imágenes pequeñas y una de más de 10 MB.

| # | Caso | Pasos | Resultado esperado |
| --- | --- | --- | --- |
| 38 | Tipos sin checklist inicial | Recién corrido `srv_007`, abrir Catálogos y Nueva OT | Cada tipo con el chip "Falta checklist de inspección inicial"; Nueva OT avisa que faltan los checklists y no deja guardar; por API, 422 con el nombre del checklist |
| 39 | Configurar el checklist inicial | En Pintura, pestaña "Checklist de inspección inicial": agregar 2 reactivos opcionales y al final uno obligatorio; intentar el 16 activo; inactivar el único obligatorio | Disponible al agregar el obligatorio; el 16 da 409; inactivar el último obligatorio da 409 con el nombre del checklist. Sin la casilla de foto |
| 40 | Inspección de versión 2 | Abrir una OT de Pintura. En Inspección: título "Checklist de inspección inicial", opciones OK y Con observación. Marcar Con observación sin foto, con 4 y con 2; enviar sin fotos generales | Sin foto o con 4, el navegador avisa y no envía; con 2 se guarda sin fotos generales. El detalle muestra la etiqueta, "Con observación" y las 2 fotos junto al reactivo |
| 41 | Límites del envío | En la inspección o en el dictamen, seleccionar 21 archivos entre fotos generales, por reactivo y PDI; después, archivos que sumen más de 100 MB | El navegador avisa con el conteo o el tamaño y no envía |
| 42 | Dictamen de calidad (D42) | En una OT de versión 2 `en_calidad`: un solo botón "Dictamen de calidad"; título "Checklist de inspección final", chip "Pendiente" y Guardar deshabilitado con "Completa el checklist". Marcar todo Aprobado; después un reactivo Rechazado sin foto y con 1 a 3, sin observaciones; repetir con solo un reactivo opcional en Rechazado | Todo Aprobado: chip "Aprobada", aparece el PDI y el botón dice "Aprobar calidad". Con un Rechazado, aunque sea opcional: chip "Rechazada", se oculta el PDI, pide sus fotos y el botón "Rechazar calidad" va en rojo; sin foto el navegador avisa; con fotos regresa a `en_proceso`, las fotos aparecen junto al reactivo y el historial muestra "—" como comentario. La etapa y la pestaña dicen "Calidad" |
| 43 | OT de versión 1 | Inspeccionar la OT anterior sin inspección; dictaminar la otra con un reactivo rechazado | La inspección pide los 9 puntos como antes, sin fotos por reactivo; el dictamen pide de 1 a 3 fotos del rechazado aunque no tuviera "pedir foto" |
| 44 | Configuración congelada | Con una OT de versión 2 abierta, renombrar e inactivar reactivos del checklist inicial | La OT conserva su checklist; una OT nueva usa el nuevo |

**Pruebas automáticas**, sin base de datos:
```bash
for t in enums costos catalogos evidencias integracion agenda bandeja; do docker exec mrp-app php tests/servicios/test_$t.php | tail -1; done
```

## Comandos de ejemplo
```bash
# 1. Abrir
curl -s -H "$H" -H 'Content-Type: application/json' -X POST $BASE/service-orders \
  -d "{\"vin\":\"$VIN\",\"tipo_servicio\":\"pintura\",\"descripcion_solicitud\":\"Prueba MVP\",\"fecha_compromiso\":\"2026-12-20\"}" | tee 01-abrir.json
ID=$(php -r 'echo json_decode(file_get_contents("01-abrir.json"))->data->idorden;')

# 2. Inspección inicial con foto
RESP='[{"clave":"carroceria","valor":"ok"},{"clave":"danos_visibles","valor":"ok"},{"clave":"pintura","valor":"con_observacion","comentario":"Rayón"},{"clave":"cristales_faros_espejos","valor":"ok"},{"clave":"accesorios","valor":"ok"},{"clave":"fluidos","valor":"ok"},{"clave":"llaves","valor":"ok"},{"clave":"interior","valor":"ok"},{"clave":"combustible","valor":"1/2"}]'
curl -s -H "$H" -X POST $BASE/service-orders/$ID/inspection -F "respuestas=$RESP" -F "observaciones=" -F "fotos[]=@foto.jpg" | tee 02-inspeccion.json

# Ver detalle y acciones permitidas
curl -s -H "$H" $BASE/service-orders/$ID | tee 03-detalle.json | head -c 600; echo
```
Los demás pasos siguen el mismo formato con los cuerpos de `contrato-api.md`. Guarda cada salida en `/tmp/srv-pruebas/` para revisarla.

## Verificación en base de datos
```bash
docker exec -it mrp-db mysql -u root -p db_mrp -e "SELECT accion, estatus_anterior, estatus_nuevo, created_at FROM srv_tra_historial WHERE idorden=$ID ORDER BY idhistorial; SELECT action, COUNT(*) FROM log_audit WHERE table_name='srv_tra_ordenes' AND resource_id=$ID GROUP BY action;" 2>&1 | tee /tmp/srv-pruebas/bd-$ID.txt
```


## MVP4 — pruebas 3a (tarifa y asignación)

**Regresión después de MVP6.** Los casos 3a, 3b, 4a y 4b de tarifas, asignación, agenda, proveedores, documentos, autorizaciones, visibilidad de costos y ejecución externa siguen vigentes. En OT abiertas antes de `srv_010` se conserva la captura manual (`materiales_historicos=1`); en las nuevas, los materiales estimados se seleccionan del catálogo y el consumo se registra por vales. En los casos previos que llegan al cierre de una OT nueva (incluido el flujo 1), registrar el consumo por almacén o confirmar consumo cero además de las condiciones de cierre originales. El caso 33 conserva la ejecución parcial de actividades; en OT nuevas el payload de ejecución lleva `materiales: []`.

| Caso | Acción | Resultado |
| --- | --- | --- |
| 3a-01 | Crear alcance, enviar a autorización y programar técnico con salario activo. | Estimado de actividad = horas estimadas × tarifa; total de OT actualizado. El horario genera empalme. |
| 3a-02 | Cambiar de técnico en por_autorizar; luego autorizar y volver a cambiar antes de trabajar. | Antes de autorizar cambia estimado y total; después se conserva el estimado aprobado. |
| 3a-03 | Cambiar salario del técnico asignado y mover horario con el mismo técnico. | Se conserva la tarifa e historial de la asignación. |
| 3a-04 | Programar una nueva asignación a técnico sin salario activo. Intentar primer inicio histórico con técnico asignado sin tarifa. | 422 al programar, 409 al iniciar, sin cambios. |
| 3a-05 | Iniciar, registrar y cerrar un tramo; intentar reasignar. | 409, incluso después de cerrar el tramo. |
| 3a-06 | Cancelar o rechazar autorización de OT programada. | Reserva histórica, horario disponible. |
| 3a-07 | Guardar otra versión de alcance con una reserva vigente previa. | Actividad anterior con estado 0 y reserva histórica; sin reserva vigente huérfana. |
| 3a-08 | Registrar horas reales con tarifa congelada y corregir un tramo. | Costo automático half-up; para tarifa 10.1250 y una hora, 10.13. Asignación anterior sin tarifa sigue manual. |


## MVP4 — pruebas 3b (ejecución externa)

| Caso | Acción | Resultado |
| --- | --- | --- |
| 3b-01 | Crear alcance mixto con proveedor elegible sin horas, adjuntar cotización y volver a guardar con idactividad vigente y el mismo ID MRP. | Versión nueva con documentos vigentes, versión anterior y archivo histórico conservados. Documento en actividad técnica o de otra OT da 422. |
| 3b-02 | Enviar una OT mixta sin cotización de una actividad externa; adjuntarla, enviar y autorizar. Consultar después de un cambio del maestro por su responsable. | 422 al enviar sin cotización. Después de autorizar, razón social y RFC congelados. El primer inicio efectivo exige asignaciones técnicas válidas. |
| 3b-03 | Intentar programar proveedor o registrar horas/tramo; ejecutar inicio y fin con w y enviar a Calidad sin factura. | Agenda y tramo 409, horas 422. Calidad acepta proveedores terminados sin factura. |
| 3b-04 | Rechazar Calidad, solicitar adicional de proveedor elegible por cobro de reproceso, cargar su cotización en adicional_por_autorizar y autorizar. | Revalida elegibilidad y cotización. El adicional congela su identidad propia y conserva la actividad original. |
| 3b-05 | Capturar factura en Calidad o Liberada e intentar editar fechas, horas, costos internos o materiales. | Solo importe real y evidencia de factura externa permitidos; exige w y no cambia estatus. |
| 3b-06 | Intentar cerrar OT con costo real externo pero sin factura; cargar factura y foto de cierre. En OT con almacén registrar consumo o confirmar consumo cero. | 422 antes de adjuntar; cierre después de cumplir condiciones. |

## MVP4 — pruebas 4a (proveedores y tarifas)

| Caso | Acción | Resultado |
| --- | --- | --- |
| 4a-01 | Enfocar buscador vacío de OT y escribir uno y dos caracteres; consultar razón social, nombre comercial y RFC. | Frecuentes de la planta, consulta a partir de dos caracteres, resultados con ID textual. |
| 4a-02 | Consultar detalle de proveedor con varios contactos vigentes y domicilios principales vigentes. | Contacto vigente de menor id_contacto y domicilio principal vigente de menor id_direccion. Se muestra la identidad actual del maestro. |
| 4a-03 | Buscar proveedores con RFC genérico compartido, incluir inactivos, eliminados y de otra planta en los datos de prueba. | Se distingue por ID; solo se muestran aprobados, activos, vigentes y asignados a la planta. Sin resultados aparece “Solicita el alta en el módulo de Proveedores”. |
| 4a-04 | Consultar proveedores con permiso r de OT o de almacén, sin permisos de Compras; repetir sin r y con contexto fuera de alcance. | Consulta permitida en contexto propio; 403 sin permiso y 404 fuera de alcance. Catálogos de Servicios conserva tipos de servicio, campos y reactivos. |
| 4a-05 | Consultar Tarifas con r; configurar técnico sin salario con w, cambiar con u, inactivar y reactivar con d. | Salario, periodo, tarifa y chips actualizados; cada acción exige su permiso. |
| 4a-06 | Abrir historial de un técnico después de configurar y modificar su tarifa. | Versiones completas y ordenadas de más reciente a más antigua. |
| 4a-07 | Cambiar horas de un periodo, cancelar la vista previa y repetir confirmando. | Vista previa muestra técnicos afectados en todas las plantas; cancelar conserva horas y tarifas; confirmar recalcula y registra historial. |
| 4a-08 | Cambiar salario u horas después de asignar una actividad. | Aviso visible; la actividad conserva su tarifa congelada. |
| 4a-09 | Entrar con cuenta sin SRV_TARIFAS r por menú y URL directa /srv_tarifas. | Opción ausente y acceso directo bloqueado en el servidor; sin salarios ni pantalla. |
| 4a-10 | Entrar con SRV_TARIFAS r sin w/u/d y consultar otras pantallas de Servicios. | Tarifas e historial en lectura; sin botones de escritura ni salarios en otras pantallas. |

## MVP4 — pruebas manuales 4b (pantallas de OT)

| Caso | Acción | Resultado |
| --- | --- | --- |
| 4b-01 | En Alcance, crear actividad técnica y externa, guardar pendiente, seleccionar proveedor y guardar, adjuntar cotización. Editar y guardar conservando proveedor. | Payload conserva idactividad vigente, tipo_ejecutor e idproveedor_mrp textual. Cotización vinculada a nueva versión solo con el mismo ID; cambiar proveedor exige nueva cotización. |
| 4b-02 | Enviar a autorización sin cotización vigente, adjuntarla, enviar y autorizar. Repetir con proveedor que perdió elegibilidad antes de la autorización. | 422 por cotización faltante o proveedor inelegible. Al autorizar se congelan razón social y RFC. |
| 4b-03 | Registrar inicio, fin y observaciones del proveedor; iniciar actividad técnica por separado. | Solo se asignan técnicos a actividades internas; proveedor sin horas ni tramos; ejecución técnica conserva su flujo. |
| 4b-04 | Solicitar adicional externo sin proveedor y luego con proveedor elegible; cargar cotización en adicional_por_autorizar y autorizar; repetir con rechazo y comentario. | 422 sin selección; al autorizar se revalidan proveedor y cotización, y se congela identidad. Rechazado queda fuera de ejecución y presupuesto autorizado. |
| 4b-05 | Enviar a Calidad con proveedor terminado sin factura; adjuntar factura y guardar importe durante Calidad; repetir en Liberada. | Se conservan estatus y fechas; el payload solo envía idactividad y costo_real para externos, materiales vacío. |
| 4b-06 | En Liberada, intentar cerrar sin factura o importe de un proveedor, completar faltantes y foto de cierre, cerrar. En OT con almacén registrar consumo o confirmar consumo cero. | Aviso, lista de facturas e importes y rechazo 422 hasta completar requisitos. |
| 4b-07 | Consultar costos con y sin SRV_TARIFAS r y comparar una OT previa al MVP4 y una OT con almacén. | Mano de obra, servicios externos, materiales y total estimado/real; importes protegidos como raya con tooltip Restringido; tarifa solo cuando llega en respuesta. Importes manuales históricos visibles y costo real de materiales de OT nuevas por consumo neto de vales. |
| 4b-08 | Consultar evidencias y alcance histórico; comprobar permisos de solo lectura. | Documentos identificados por tipo y actividad; sin controles de escritura, campos de materiales generales de nueva captura ni salarios. |

## MVP6 — pruebas manuales de almacén y OT

### Preparación

- Ambiente local de pruebas con `srv_010` y `srv_011` habilitados según [habilitación](habilitacion.md). Usar datos exclusivos de prueba, conservar evidencia de folios, cantidades e importes y ejecutar los casos en orden o con saldos independientes explícitos.
- Crear dos almacenes activos A y B de una misma planta, otro C de una planta distinta y un centro de consumo activo en la planta de A. Para las búsquedas usar un responsable y un receptor activos. Crear unidad `PZA` (0 decimales), `CAJA` (0), `L` (3), y dos insumos activos de prueba con sus unidades base y conversiones. Configurar umbral general 10 % y dejar un insumo sin umbral particular.
- Disponer de una OT histórica (abierta antes de `srv_010`), OT nuevas independientes de la planta de A según cada caso y roles de prueba con permisos de lectura, operación y administración separados. Para los cierres, cumplir antes los requisitos de actividades, calidad, documentos y evidencias de MVP4.

### Catálogos y configuración

| Caso | Acción | Resultado esperado |
| --- | --- | --- |
| 6-CAT-01 | Crear, consultar y editar almacén con planta y responsable activo; buscar por nombre, intentar cambiar planta o elegir usuario inactivo. | Responsable aparece por nombre, búsqueda con 2 caracteres y hasta 20 resultados, planta inmutable; usuario inactivo rechazado con 422. |
| 6-CAT-02 | Crear unidades de 0 y 3 decimales, intentar clave duplicada o precisión fuera de 0–4; inactivar y reactivar una unidad sin referencias activas. | Claves únicas, precisión validada, chips y baja lógica según permiso d. |
| 6-CAT-03 | Crear insumo con unidad base activa y umbral propio; intentar base inactiva o clave duplicada. Cambiar de base antes y después de registrar una conversión, nivel o movimiento. | Se admite el cambio inicial; con referencias se bloquea (409). Umbral propio o general según configuración. |
| 6-CAT-04 | Crear y editar una conversión (CAJA = 12 PZA); intentar usar la base como alterna, factor cero o duplicar la unidad alterna. Inactivar y reactivar la conversión. | Solo conversiones válidas y activas disponibles; la edición no modifica factores de movimientos históricos. |
| 6-CAT-05 | Configurar mínimo 5, reorden 8 y máximo 20 por almacén e insumo; intentar reorden menor que mínimo o máximo menor que reorden. | Configuración válida visible; rangos incoherentes rechazados con 422. |
| 6-CAT-06 | Crear centro de consumo y editar nombre; intentar cambiar su planta. Crear motivo con aplicación y texto obligatorio, inactivar y reactivar. | Planta inmutable; motivos filtrados por tipo y edición de su contenido ausente. |
| 6-CAT-07 | Modificar porcentaje general y umbral particular, consultar de nuevo; probar valor inválido. | Persiste el umbral válido, rechazo de valor inválido; cambio auditado. Restablecer 10 % para los casos numéricos. |
| 6-CAT-08 | Intentar inactivar almacén o insumo con saldo positivo; repetir con saldo cero y referencias permitidas. | 409 con saldo; baja lógica permitida al cumplir condiciones. Las listas conservan históricos. |

### Siete vales desde Almacén

Usar un insumo PZA sin movimientos en A y B, sin umbral particular. Para 6-VAL-02 confirmar el aviso del caso 6-VAL-08. Verificar el detalle del vale, serie, líneas, kárdex y saldo tras cada registro. Los saldos de ejemplo se expresan como cantidad / valor total.

| Caso | Acción | Resultado esperado |
| --- | --- | --- |
| 6-VAL-01 | Inventario inicial en A de 10 PZA a $10.0000. Repetir inventario inicial de ese insumo con UUID nuevo. | Vale E, A = 10 / $100.00, promedio $10.0000. Segundo intento rechazado con 422 por historial previo. |
| 6-VAL-02 | Compra de 10 PZA a $14.0000, seleccionar proveedor elegible y referencia. | Vale E, A = 20 / $240.00, promedio $12.0000. Aviso de variación del 20 % y confirmación registrada. Rechaza compra sin ID elegible o costo. Guarda identidad congelada. |
| 6-VAL-03 | Ajuste positivo de 2 PZA con motivo válido. En otro insumo con saldo cero, realizar ajuste positivo con costo explícito. | Vale A; A = 22 / $264.00, ajustado al promedio. En saldo cero pide costo de entrada. |
| 6-VAL-04 | Ajuste negativo de 1 PZA con motivo válido; intentar ajuste mayor que saldo y otro con motivo de entrada. | Vale A; A = 21 / $252.00. Los intentos inválidos no modifican existencia ni folio. |
| 6-VAL-05 | Traspasar 3 PZA de A a B. Intentar traspaso a C y al mismo A. | Vale T único con dos afectaciones; A = 18 / $216.00, B = 3 / $36.00; valor total entre ambos conservado. Destinos inválidos rechazados. |
| 6-VAL-06 | Salida a centro de consumo de 2 PZA desde A, centro de la planta y receptor activo. Repetir sin receptor o con centro de otra planta. | Vale S, A = 16 / $192.00, sin `idorden`; inválidos rechazados con 422. |
| 6-VAL-07 | Devolución a proveedor de 1 PZA desde A, seleccionar proveedor elegible y motivo aplicable. Omitir proveedor o texto de motivo obligatorio. | Vale S valorado al promedio actual; A = 15 / $180.00. 422 en intentos sin datos obligatorios. |
| 6-VAL-08 | En la compra 6-VAL-02, cancelar el aviso de variación y comprobar saldos. Repetir confirmando. | Conserva A = 10 / $100.00 y el siguiente folio al cancelar. Al confirmar, persiste `umbral_variacion_pct=10.00` y `alerta_variacion_confirmada=1`; saldo del caso 6-VAL-02. |
| 6-VAL-09 | Reenviar por API el mismo UUID de un vale registrado; repetir con un usuario sin w. | 200 y mismo vale al reintentar con permiso; 403 sin w. No se duplican líneas, existencias ni folio. |
| 6-VAL-10 | Con otro insumo y unidad base PZA, comprar 2 CAJA de factor 12 a $120.0000 por caja; editar factor a 10 y consultar vale anterior. | Cantidad base 24, costo base $10.0000, importe $240.00 y factor de la línea 12 congelado. Nuevos movimientos usan factor vigente. |
| 6-VAL-11 | Crear conversión hacia PZA con factor 1.5; capturar 1 unidad alterna. Probar cantidad con más decimales que los de la unidad capturada. | 422 por cantidad base no entera o precisión de captura; no se guarda un vale parcial. |
| 6-VAL-12 | Con saldo de 3 PZA y valor $1.00 en un insumo independiente, retirar las tres piezas mediante ajuste negativo con su motivo. | Saldo y valor final cero; importe de salida exacto $1.00. |

### Reversos, existencias y kárdex

| Caso | Acción | Resultado esperado |
| --- | --- | --- |
| 6-INV-01 | Revertir devolución a proveedor de 6-VAL-07 con motivo. Repetir con proveedor que perdió elegibilidad por cambios del maestro. | Vale R con vínculo al original, mismo ID y razón social congelada y afectación inversa exacta; A vuelve a 16 / $192.00. Repetir reverso con UUID nuevo da 409. |
| 6-INV-02 | Intentar revertir el traspaso de 6-VAL-05 después de los movimientos posteriores de A. En un par independiente hacer un traspaso y revertirlo de inmediato. | 409 si hay movimientos posteriores en uno de los pares afectados; traspaso independiente revierte ambas líneas y restaura cantidades y valores de ambos almacenes. Motivo obligatorio. |
| 6-INV-03 | Consultar Existencias, buscar insumo y filtrar indicadores; usar niveles activos 5/8/20 y cantidades 0, 4, 5, 8, 9 y 21 en insumos de prueba. Consultar sin niveles. | Sin existencia, Bajo mínimo, Reorden, Reorden, Normal y Sobre máximo, respectivamente. Con existencia y sin nivel, Sin nivel. La tabla muestra cantidad, valor, promedio y niveles con el formato de la unidad. |
| 6-INV-04 | Abrir Kárdex desde Existencias y desde su pestaña, seleccionar A y el insumo. Filtrar Vales por almacén, insumo, tipo y fechas; cargar página siguiente. | Kárdex ordenado de reciente a anterior, folios y saldos históricos correctos; traspaso visible en A y B. Cursor sin saltos ni duplicados en los resultados filtrados; filtros y conteo opcional coherentes. |

### OT con almacén, OT histórica y cierre

| Caso | Acción | Resultado esperado |
| --- | --- | --- |
| 6-OT-01 | Abrir OT nueva, inspeccionar, editar alcance y adicional. Con SRV_ORDENES r/w sin SRV_ALMACEN consultar insumos por clave o descripción, elegir activo y guardar el costo calculado. Usar insumo independiente con A = 10 / $100.00 y B = 20 / $260.00. | Selector devuelve hasta 20 resultados desde 2 caracteres, busca comodines literalmente, unidad base de lectura. ID, clave, descripción, unidad y promedio de la planta; costo calculado $12.0000 (360 / 30), sin existencias de otras plantas en el promedio. Sin existencias en la planta, costo cero. Enviar costo manual devuelve 422 (D83). |
| 6-OT-02 | Autorizar e iniciar una OT nueva; abrir Ejecución. Abrir Almacén → Por surtir y comprobar acciones en `autorizada`, `en_proceso`, `adicional_por_autorizar`, `en_calidad`, `liberada`, `cancelada` y `finalizada`. | Sección Materiales de almacén con SRV_ORDENES r; captura manual oculta y ejecución manda `materiales: []`. Salida solo en los tres primeros estatus; devolución también en los tres siguientes; ninguna en finalizada. Ambos botones están solo en Almacén y requieren SRV_ALMACEN w; en OT solo tabla y nota. |
| 6-OT-03 | Con A a promedio $12.0000 y existencia suficiente, estimar 5 PZA a $12.0000; registrar salida de 4 PZA desde Por surtir con receptor y almacén A. Intentar almacén C, receptor inactivo o exceso de stock por API. | Vale S vinculado a OT, importe real $48.00, cantidad real 4, desviación −1 y −$12.00. Almacenes de la planta en selector; inválidos rechazados. Reintento del UUID sin duplicar. |
| 6-OT-04 | Después de una compra que cambie promedio de A, abrir Por devolver en Almacén para la salida de 6-OT-03. Devolver 1 PZA y luego intentar devolver 4 PZA o usar línea de otra OT, almacén o insumo. | Pendiente original 4, devuelta 1 y pendiente 3. Devolución al costo de salida $12.0000, importe $12.00; real neto 3 / $36.00. Excesos y orígenes ajenos rechazados. |
| 6-OT-05 | Devolver las 3 PZA restantes y volver a consultar `GET service-inventory/orders/{id}/outputs`. Intentar mediante API devolver otra pieza y revertir tanto la salida como la devolución. | Pendiente cero, consumo real cero; línea permanece consultable y deja de ofrecerse en el formulario. Exceso 422 y reverso de vales OT 409 (D78). |
| 6-OT-06 | Con insumo independiente y salida de 3 PZA por $1.00, devolver de una en una. | Tres importes de $0.33, $0.33 y $0.34; cantidad y valor original recuperados exactamente. |
| 6-OT-07 | Intentar salida de insumo no estimado, solicitar un adicional con materiales y luego autorizarlo. | Salida no autorizada 422; mientras el adicional espera se puede surtir el alcance original, el material adicional queda fuera hasta aprobarlo. Consumo anterior fuera de estimado conserva visibilidad. |
| 6-OT-08 | Cancelar una OT con salida pendiente y registrar una devolución desde cancelada. | Cancelación conserva saldo, vale e historial. Se admite devolución con pendiente; salida nueva rechazada. |
| 6-OT-09 | Abrir OT histórica (`materiales_historicos=1`) y comparar alcance, ejecución y cierre con versión previa. Intentar registrar salida/devolución por API. | UI y captura manual originales, sin sección de almacén ni confirmación nueva. Consumo API histórico con items vacío, vales rechazados. |
| 6-OT-10 | En OT nueva con cantidad neta real mayor a cero, completar actividades, calidad y evidencias y cerrar. | Casilla de consumo cero ausente, cierre permitido, costo real de materiales igual a importe neto de vales. Marca y fecha de consumo cero nulas. |
| 6-OT-11 | En OT nueva sin salidas y en otra con todas sus salidas devueltas, completar requisitos de cierre. Intentar cerrar sin confirmar y repetir con la casilla. | Casilla «Confirmo que esta OT no consumió materiales» visible; API 422 sin confirmación. Cierre con `confirmar_consumo_cero=true`, usuario y fecha registrados. |

### Permisos y regresión

| Caso | Acción | Resultado esperado |
| --- | --- | --- |
| 6-PER-01 | Entrar sin SRV_ALMACEN r y luego con r por menú y URL directa; probar API de almacén. | Opción y acceso bloqueados sin r (403 por API); lectura de catálogos, existencias, vales, kárdex y salidas con r. |
| 6-PER-02 | Con r sin w/u/d, abrir Almacén y una OT nueva; invocar alta, edición, estado, vale y reverso por API. Añadir permisos individualmente y repetir. | Controles correspondientes ausentes y operaciones rechazadas con 403 hasta tener w para alta/vale, u para edición/reverso/niveles/parámetros, d para estado. |
| 6-PER-03 | Con SRV_ORDENES r sin SRV_ALMACEN, consultar catálogo de insumos y consumo de una OT visible; luego intentar consultar/editar otra OT fuera de alcance y registrar salida. | Selector y consumo permitidos sin almacén; alcance de OT respetado, edición requiere w de OT y vale requiere w de almacén. |
| 6-PER-04 | Repetir MVP4 3a, 3b, 4a y 4b con el criterio de regresión indicado arriba. | Tarifa congelada, horas, proveedor, evidencia, calidad, acciones y permisos conservan sus resultados. Cierre de OT nuevas cumple también 6-OT-10 o 6-OT-11. |
| 6-PER-05 | Con los permisos de almacén y un usuario de planta X, consultar y operar almacén, centro, vale, stock, kárdex y OT de planta Y por API y pantalla. Probar altas y estados, traspaso a Y, salida y devolución de OT Y, reverso, UUID de Y y reintento concurrente. Repetir con alcance propio sobre OT de otro usuario de X y con alcance total. | Selectores limitados a X; detalle, stock y kárdex de Y devuelven 404; vales y salidas de OT se filtran incluidos totales y cursores. Escrituras y UUID ajenos devuelven 403 sin datos, sin consumir folio ni alterar existencias o auditoría. Alcance de OT ajena rechazado tras su bloqueo y con rollback. Alcance propio exige `canView` de OT y alcance total opera ambas plantas bajo las reglas de negocio vigentes. Catálogos globales accesibles según permisos. |

**Evidencia de desarrollo.** Al cierre de 6b pasaron 12 suites PHP autónomas (2460 comprobaciones/casos) y 45 comprobaciones JS con dobles, sin fallos. Los casos de esta sección son el guion de aceptación manual; su ejecución autenticada con MySQL real queda pendiente.

## D82 — integración con proveedores MRP

Usar proveedores existentes elegibles en la planta de prueba. Cuando un caso requiera cambios de elegibilidad o identidad, coordinar los datos con el dueño del maestro; las pruebas de Servicios usan el maestro en lectura.

| Caso | Acción | Resultado esperado |
| --- | --- | --- |
| D82-01 | Guardar actividad externa pendiente en inspeccionada; intentar cargar cotización o factura por API y enviar a autorización. | UI deshabilita cotización con “Elige el proveedor primero”; API 422 “Selecciona el proveedor antes de cargar la cotización”, sin archivo ni registro. Envío 422. |
| D82-02 | Elegir proveedor elegible, cargar cotización, enviar y autorizar. | Identidad actual antes de autorizar y congelada después. Alcance solo editable en inspeccionada. |
| D82-03 | Seleccionar proveedor que pierde elegibilidad antes del envío o autorización; repetir en adicional pendiente. | Aviso “El proveedor ya no es elegible; elige otro” antes de autorizar; 422 en las transiciones. El adicional exige selección elegible desde la solicitud. |
| D82-04 | Tras autorizar, consultar y ejecutar con proveedor que pierde elegibilidad o cambia razón social. | Conserva identidad congelada y permite ejecución, documentos y cierre según las reglas de la OT. Cambios de proveedor mediante adicional o reproceso existente. |
| D82-05 | Escribir rápidamente búsquedas de dos o más caracteres, devolver respuestas en orden inverso; buscar sin coincidencias. | Solo resultados de la búsqueda vigente; aviso de alta en módulo de Proveedores; IDs grandes mantienen sus dígitos. |
| D82-06 | Consultar frecuentes y búsqueda desde almacenes de distintas plantas; cambiar almacén seleccionado. | Frecuentes y resultados limitados a la planta, selección anterior limpia. |
| D82-07 | Enviar compra y devolución con ID no elegible, y otro tipo de vale con ID MRP; repetir correctamente. | 422 y sin cambios de folio ni existencias en intentos inválidos. Vale válido conserva ID y razón social congelada. |
| D82-08 | Reintentar el UUID de compra o devolución tras pérdida de elegibilidad y revertir según permisos. | Devuelve vale original y permite reverso con identidad congelada según D81; sin duplicar movimientos. |
| D82-09 | Consultar la pantalla de Catálogos y las antiguas rutas CRUD de proveedores. | Permanecen las pestañas de catálogos de servicio; las rutas retiradas no se registran. |

### D84 — Inicio efectivo de la OT

| Caso | Acción | Resultado esperado |
|---|---|---|
| D84-01 | Autorizar OT con dos técnicos asignados; cada técnico inicia su actividad | Primer inicio cambia a `en_proceso`, segundo conserva estado; una fila `iniciar` en historial y una auditoría de transición |
| D84-02 | Intentar iniciar actividad propia antes de autorizar; intentar actividad de otro técnico y repetir un inicio | 409 con mensaje de OT aún no autorizada, 404 actividad ajena, 409 duplicado |
| D84-03 | OT únicamente externa: registrar primer inicio desde Ejecución | Cambia a `en_proceso` junto con la captura externa, sin tramo |
| D84-04 | OT mixta: iniciar proveedor y luego técnico; repetir con orden inverso | Una única transición en cada OT |
| D84-05 | OT autorizada histórica con técnico asignado sin tarifa congelada, con y sin tarifa vigente | Congela la vigente sin alterar estimado; sin tarifa devuelve 409 con mensaje y sin cambios |
| D84-06 | Dos técnicos distintos inician simultáneamente en una OT autorizada; repetir con técnico y coordinador iniciando proveedor | Una transición e historial únicos; ambos inicios válidos persisten tras serializar por OT |
| D84-07 | Falla la apertura del tramo después de la transición | Se revierten estado, historial, auditoría y congelamiento |

### D85 — Bandeja de surtido

| Caso | Acción | Resultado esperado |
| --- | --- | --- |
| D85-01 | Abrir Por surtir con alcance planta; filtrar folio, planta y paginar. Consultar otra planta por idorden. | Solo OT visibles autorizadas/en_proceso con pendiente; detalle ajeno 404; histórico excluido. |
| D85-02 | Estimar 10 L, adicional autorizado 2 L y pendiente de autorización 18 L. Entregar 4 L y devolver 1 L; abrir filtro Adicional por autorizar. | Estimado 12, neto 3, pendiente 9; se surte alcance previamente autorizado. |
| D85-03 | Con tolerancia 10 %, surtir 10 L estimados, intentar 0.5 L extra sin comentario, repetir comentado, intentar otro 0.5001 L. Probar insumo con porcentaje propio y parámetro global ausente en fixture. | OK, 422, OK, 422 «Excede lo autorizado; solicita un adicional». Tope acumulado, porcentaje de insumo sobre global; sin ambos, tolerancia 0. |
| D85-04 | Abrir filtro Por devolver para OT completamente surtida o cancelada; devolver parcial, intentar saldo + 0.0001 y almacén distinto al origen. | Devolución permitida al almacén y línea originales, excedente/origen ajeno 422; finalizada sin acciones. |
| D85-05 | Desde dos sesiones, capturar el mismo pendiente antes de registrar. Confirmar ambos vales casi simultáneamente con UUID distintos. | Solo uno supera validación, el otro 422/409; no hay stock negativo ni doble registro. |
| D85-06 | Reintentar UUID del vale de salida y devolución tras cambiar saldo o estatus. | 200 con vale original, sin nueva partida, folio ni auditoría. |
| D85-07 | Usuario sin Almacén r abre URL/API; usuario con r sin w ve lista y detalle, intenta ambos movimientos por API. | Sin r 403 y sin bandeja; con r lectura, sin acciones, w ausente 403 sin movimiento. |
| D85-08 | Consultar OT con SRV_ORDENES r sin Almacén y luego con Almacén r. | Estimado/Real/Desviación de lectura, sin botones; nota fija y enlace a Por surtir con folio si tiene Almacén r; desviación positiva con signo +. |
| D85-09 | Comparar estimados, consumo, cierre, agenda, proveedor y D84 con regresión. | Sin cambios de cálculo ni transiciones por vales; regresión completa y E2E con rollback. |


### D87 — Capturar tiempos desde Ejecución

| Caso | Acción | Resultado |
|---|---|---|
| D87-01 | OT autorizada, técnico asignado, capturar intervalo válido y motivo | 200, tramo cerrado, costo con tarifa congelada, estimado intacto, OT en proceso con una transición, actividad ausente de Bandeja. |
| D87-02 | Actividad terminada o con tramo abierto, intervalo traslapado con otra OT | 409, sin cambios. |
| D87-03 | Fin futuro, inicio antes de autorización, motivo vacío de técnico, motivo mayor a 400 caracteres o fechas invertidas | 422, sin cambios. |
| D87-04 | Usuario sin w, o de otra planta | 403 / 404 respectivamente. |
| D87-05 | Proveedor, captura válida con y sin motivo | 200 en ambos casos, fechas guardadas, sin tramo, transición D84 cuando corresponda. El motivo informado se registra en observaciones y auditoría. |
| D87-06 | Reproceso vigente, capturar intervalo posterior al rechazo | Tramo cerrado del ciclo actual, actividad retirada de Bandeja y rechazo D86 ya no visible para ella. |
| D87-07 | Abrir modal desde Ejecución, guardar y refrescar | Hora de México, autor y motivo visibles; factura conserva su flujo. |
| D87-08 | Técnico con tarifa congelada pero sin tarifa vigente | 409, sin movimientos. El SQL bloquea OT, tarifa y tramos en ese orden. |

### MVP8-01/02 — Indicadores de costo real

Usar datos de prueba y ambos permisos de gerencia salvo en las pruebas de acceso. Comparar los resultados con la pestaña Costos.

| Caso | Acción | Resultado |
|---|---|---|
| CR-01 | Consultar un mes con los tres rubros y contrastar con Costos de cada OT | Una fila por OT y total igual a la suma de materiales, mano de obra y servicios externos. |
| CR-02 | Elegir materiales y servicios externos | Tarjetas, tabla y ambas hojas suman solo esos rubros. |
| CR-03 | Probar pantalla, filtros, consulta y Excel con solo Órdenes, solo Tarifas y ambos permisos | 403 con un solo permiso incluso para materiales. Con ambos se ofrecen los tres rubros. |
| CR-04 | Consultar una OT abierta con consumos | Queda fuera de filas, totales y Excel. |
| CR-05 | Abrir en diciembre y cerrar el 31 de enero a las 20:00 de México. Consultar diciembre, enero y febrero | Costo completo solo en enero, fecha 31 de enero incluso con BD en UTC. |
| CR-06 | Consultar una cancelada con consumos y desmarcar Incluir canceladas | Primero aparece marcada con sus costos. Al excluirla desaparece también del total. |
| CR-07 | Consultar OT histórica con cantidad consumida y costo unitario real | Producto de ambos valores y marca Materiales de captura manual. |
| CR-08 | Agrupar por modelo y filtrar Sin modelo con una OT de modelo nulo | La OT aparece en Sin modelo en pantalla y resumen. |
| CR-09 | Cambiar la tarifa vigente después del trabajo y repetir consulta | El costo conserva la tarifa congelada. |
| CR-10 | Consultar con alcance de planta y solicitar otra planta por API | Selector fijo, solo OT autorizadas en totales y Excel. Petición ajena 403. |
| CR-11 | Probar año natural, un día adicional y selección sin rubros | Año válido. Los dos casos inválidos se bloquean en pantalla y devuelven 422 por API. |
| CR-12 | Comparar los mismos casos y filtros en MariaDB 12.3 y MySQL 8 | Coinciden filas, fechas, importes, marcas y contenido de Excel. |
| CR-13 | Consultar OT con horas manuales sin tramos y comparar con su pestaña Costos | Mismo importe y marca Mano de obra manual. |
| CR-14 | Consultar como propietario con OT propias en dos plantas y ajenas en la misma planta | Selector opcional solo con plantas propias. Filas, agrupaciones, totales y Excel excluyen OT ajenas. |

### MVP8-03 — Horas extra

Usar OT de prueba con tarifa congelada de $100.00 por hora y factor inicial `2.00`. Preparar un técnico, un coordinador de su planta, otro de distinta planta y gerencia. Emplear actividades independientes para evitar traslapes. Las horas se registran en hora de México.

| Caso | Acción | Resultado esperado |
|---|---|---|
| HE-01 | Trabajar de 08:00 a 16:00, tocar «Pasar a hora extra», terminar a las 18:00 y aprobar en Costos | El cambio deja un solo tramo abierto. El dictamen aprueba 2 h con factor 2.00. Mano de obra $1,200.00, de los cuales $400.00 corresponden a extras |
| HE-02 | Consultar la misma jornada antes de aprobar | 10 h a tarifa normal, $1,000.00. La actividad figura en pendientes de Costos y el tramo aparece en Agenda aunque no requiera revisión ordinaria |
| HE-03 | Iniciar y reanudar con «Hora extra». Terminar y rechazar por actividad con comentario | Todos los pendientes quedan rechazados, a tarifa normal y con auditoría por tramo |
| HE-04 | Desmarcar una hora extra por error en el resumen de Terminar | La marca vigente queda normal, sin pendiente. La marca original se conserva |
| HE-05 | Trabajar de 08:00 a 16:30 y cambiar a extra hasta las 18:00. Mover el corte a 16:00 al terminar | 8 h normales y 2 h extra pendientes. Conserva 10 h. Un corte fuera del intervalo devuelve 422 y revierte el cierre |
| HE-06 | Intentar aprobar desde otra planta | 403 sin cambios |
| HE-07 | Intentar cerrar una OT liberada con extras pendientes | 409 y aviso en Costos. Tras resolverlas, repetir el cierre |
| HE-08 | En Ejecución de la OT, pulsar Corregir en un tramo ajeno de 08:00–17:30, cambiar el fin a 18:00 e indicar extra desde 16:00. Repetir en Agenda con otro tramo por revisar | Ambas pantallas usan el mismo formulario. Al guardar desde Ejecución se recarga la OT. Quedan 8 h normales y 2 h extra aprobadas con origen coordinador y factor 2.00. El técnico ve el tramo bloqueado y un intento de modificarlo devuelve 422 |
| HE-09 | Cambiar el factor a `3.00` y corregir solo el fin del tramo aprobado de HE-08 a 17:30 | Conserva factor 2.00 y recalcula 1.5 h extra por $300.00. Una nueva aprobación usa 3.00 |
| HE-10 | Consultar `GET /service-orders/{id}` y Costos con un coordinador sin `SRV_TARIFAS r` | Ve horas y estados. El JSON omite `importe_horas_extra` y la pantalla muestra «incluye 2 h extra» sin importe. El agregado de mano de obra sigue D62 |
| HE-11 | Cerrar la OT de HE-01 y consultar el indicador y su Excel con mano de obra | Costos, indicador y Detalle muestran $1,200.00. Detalle incluye 2 h y $400.00 como desglose. Resumen conserva los rubros |
| HE-12 | Agregar en Ejecución un tramo extra de 16:00 a 18:00 a una actividad terminada a las 16:00. Repetir la captura | Se agrega una sola extra aprobada de 2 h. El traslape devuelve 422. Probar también la división de una captura con «Extra desde» |
| HE-13 | Como coordinador, consultar una actividad propia e intentar aprobar, corregir o agregar sus horas extra por API | Ejecución oculta Corregir en tramos propios y Agregar tramo en actividades propias. La API devuelve 403 sin cambios |

En HE-08 comprobar que Corregir solo aparece con `SRV_AGENDA u` en tramos de trabajo cerrados y ajenos. Probar también una pausa, una espera, un tramo abierto y una OT finalizada o cancelada. Si ningún tramo admite corrección, se conserva la nota de Agenda.

En dos sesiones, intentar resolver simultáneamente los mismos pendientes y luego repetir con un cierre concurrente. Comprobar una sola resolución por tramo y que ninguna OT quede cerrada con extras pendientes. Repetir la prueba de índices y bloqueos en MySQL 8 y MariaDB 12.

Pruebas autónomas desde la raíz del repositorio.

```sh
docker exec mrp-app php tests/servicios/test_bandeja.php
docker exec mrp-app php tests/servicios/test_tarifas.php --solo-dobles
docker exec mrp-app php tests/servicios/test_costo_real.php
node tests/servicios/test_horas_extra.js
```
