# Contrato de API — Módulo de Servicios (v1)

Fuente de verdad entre backend y frontend. Si algo cambia, se actualiza aquí primero.

- Base: `{base_url}/api/v1/service-orders`. Todas las rutas con `AuthMiddleware` (token en cookie `mrp_token` o `Authorization: Bearer`).
- JSON en `application/json`, salvo las marcadas como **multipart**.
- Fechas `YYYY-MM-DD`, fecha-hora `YYYY-MM-DD HH:MM:SS`, montos numéricos con 2 decimales.
- Respuesta de éxito (`ApiResponser`): `{"status":"success","code":200,"message":"...","data":{...}}`
- Respuesta de error: `{"status":"error","code":422,"message":"Errores de validación","errors":{"campo":"mensaje"}}`
- Códigos: 200, 201, 403 (sin permiso), 404 (no existe o fuera de alcance), 409 (transición no permitida), 422 (validación), 500, 503 (falta `srv_005`; ver `contrato-taller.md`).

**Orden de rutas en `Routes/api.php`:** primero las fijas (`kpis`, `catalogs`, `vin-lookup/{vin}`, `by-vin/{vin}`, `checklists/{tipo}`, `evidences/{evId}/file`) y después las que llevan `{id}`.

## Objetos

**Resumen de OT** (listas)
```json
{"idorden":1,"folio":"OT-2026-000001","vin":"LVBV1PBB0RE000001","vin_modelo":"Tunland G7","tipo_servicio":"pintura","tipo_servicio_label":"Pintura",
 "estatus":"en_proceso","estatus_label":"En proceso","responsable":"Juan Pérez","fecha_compromiso":"2026-12-20",
 "total_estimado":4500.00,"total_real":null,"created_at":"2026-12-14 15:02:10"}
```

`tipo_servicio` es la clave del catálogo y no cambia; `tipo_servicio_label` es su nombre actual.

**Detalle de OT** (`GET /{id}`): Resumen +
```json
{"plantaid":1,"usuarioid":7,"solicitante":"Ana López","responsableid":9,"ubicacion":"Patio 2","kilometraje":120,
 "descripcion_solicitud":"Retoque de pintura en fascia","vehiculo":{"marca":"FOTON","modelo":"Tunland G7","anio":2026,"color":"Blanco"},
 "acciones_permitidas":["solicitar_adicional","enviar_calidad","cancelar"],
 "config_servicio":{"version":2,"clave":"pintura","nombre":"Pintura",
   "campos":[{"idcampo":3,"clave":"tipo_de_pintura","etiqueta":"Tipo de pintura","tipo_dato":"lista","obligatorio":false,
     "opciones":[{"idopcion":1,"etiqueta":"Bicapa"}]}],
   "checklist":[{"clave":"color","descripcion":"Color","obligatorio":true}],
   "checklist_inicial":[{"clave":"golpes","descripcion":"Golpes y abolladuras","obligatorio":true}]},
 "actividades":[{"idactividad":3,"origen":"original","descripcion":"Pintar fascia","horas_estimadas":2.0,"costo_estimado":800.00,
   "tecnicoid":12,"tecnico":"Luis Mora","fecha_inicio":"2026-12-15 09:00:00","fecha_fin":null,"horas_reales":null,"costo_real":null,
   "observaciones":null,"estatus_autorizacion":null,
   "campos":[{"clave":"tipo_de_pintura","etiqueta":"Tipo de pintura","tipo_dato":"lista","valor":"Bicapa","idopcion":1}],
   "materiales":[{"idmaterial":5,"descripcion":"Pintura base","unidad":"L","cantidad_estimada":2.0,"cantidad_consumida":null,
     "costo_unitario_estimado":450.00,"costo_unitario_real":null}]}],
 "materiales_generales":[],
 "inspecciones":[{"idinspeccion":2,"tipo":"inicial","intento":0,"resultado":null,
   "respuestas":[{"clave":"golpes","etiqueta":"Golpes y abolladuras","valor":"con_observacion","comentario":"Rayón en puerta"}],
   "observaciones":"","usuario":"Ana López","created_at":"2026-12-14 15:10:00"}],
 "evidencias":[{"idevidencia":4,"etapa":"inspeccion","tipo_archivo":"foto","idinspeccion":2,"reactivo_clave":null,"nombre_original":"frente.jpg",
   "mime":"image/jpeg","tamano":204800,"created_at":"2026-12-14 15:10:00","url":"api/v1/service-orders/evidences/4/file"},
  {"idevidencia":5,"etapa":"inspeccion","tipo_archivo":"foto","idinspeccion":2,"reactivo_clave":"golpes","nombre_original":"puerta.jpg",
   "mime":"image/jpeg","tamano":180224,"created_at":"2026-12-14 15:10:00","url":"api/v1/service-orders/evidences/5/file"}],
 "historial":[{"accion":"abrir","estatus_anterior":null,"estatus_nuevo":"registrada","comentario":null,"usuario":"Ana López","created_at":"2026-12-14 15:02:10"}],
 "costos":{"estimado":{"mano_obra":800.00,"servicios_externos":0.00,"materiales":900.00,"total":1700.00},"real":{"mano_obra":0,"servicios_externos":0,"materiales":0,"total":0}}}
```
`vehiculo` se consulta en vivo al WMS (solo lectura); si no responde, `null`. `acciones_permitidas` la calcula el backend (ver `estados.md`): el frontend solo muestra los botones que vienen ahí.

`config_servicio` es la copia congelada al abrir la OT (ver `contrato-catalogos.md`); el frontend dibuja con ella los campos, el checklist de inspección final (`checklist`, de calidad) y, en la versión 2, el de inspección inicial (`checklist_inicial`). Es `null` solo en OT abiertas con el código del MVP1 y sin migrar: se consultan, pero su dictamen responde 409. `campos` trae lo capturado en cada actividad, con la etiqueta y el valor de ese momento. `reactivo_clave` indica qué reactivo respalda la foto.

Cada actividad trae además, del MVP3:
- `programacion`: la vigente, o `null`. `{"idprogramacion","ciclo","tecnicoid","tecnico","idlugar","lugar","inicio","fin","terminada"}`.
- `tramos`: `[{"idtramo","ciclo","tipo","motivo","motivo_detalle","tecnicoid","tecnico","revision","observaciones","inicio","fin","inicio_original","fin_original","horas","es_extra","estatus_extra","origen_extra"}]`; vacío si no hay tramos.

En la pantalla de Ejecución, una actividad o un material sin capturar no se envía en #16. Con tramos, la edición ordinaria conserva los tiempos medidos y el costo calculado con tarifa. La captura de un tramo nuevo sigue O6.

Si alguna de las dos no se puede leer, la OT se devuelve sin esa clave y la falla queda en el log.

VIN válido para apertura: existe en WMS con estado 2 (tatuado) o 3 (facturado), supuesto P-02. Marca, modelo, año y color pueden ser `null` tanto en la consulta VIN como en `vehiculo`; no bloquean la apertura. `vin_modelo` guarda el modelo consultado al abrir la OT y puede ser `null`.

## Endpoints (26)

| # | Método | Ruta | Entrada | Salida (`data`) | Estatus resultante |
| --- | --- | --- | --- | --- | --- |
| 1 | GET | `/` | Query: `estatus`, `tipo_servicio`, `vin`, `folio`, `fecha_desde`, `fecha_hasta` (fecha de creación) | `[Resumen]` respetando el alcance | — |
| 2 | GET | `/kpis` | — | `{"por_estatus":{"registrada":3,...},"abiertas":12,"finalizadas_mes":4}` | — |
| 3 | GET | `/catalogs` | — | `{"tipos_servicio":[{"valor":"pintura","etiqueta":"Pintura","disponible":true}],"estatus":[{"valor":"...","etiqueta":"..."}],"usuarios":[{"idusuario":9,"nombre":"Juan Pérez"}]}` (usuarios activos de la planta). Incluye tipos no disponibles, que sirven como filtro; el alta ofrece solo los disponibles | — |
| 4 | GET | `/vin-lookup/{vin}` | — | `{"vin":"...","marca":"...","modelo":"...","anio":2026,"color":"...","ot_abiertas":[Resumen]}`; 404 si no existe en el WMS | — |
| 5 | GET | `/by-vin/{vin}` | — | `{"vin":"...","vehiculo":{...},"ordenes":[Resumen]}` | — |
| 6 | GET | `/checklists/{tipo}` | `tipo`: solo `inspeccion_inicial`; devuelve los 9 puntos de las OT de versión 1. Los de la versión 2 y el de calidad vienen en `config_servicio` | `[{"clave":"carroceria","descripcion":"...","obligatorio":true,"opciones":["ok","con_observacion","no_aplica"]}]` | — |
| 7 | POST | `/` | `{"vin","tipo_servicio","responsableid"?,"ubicacion"?,"kilometraje"?,"descripcion_solicitud","fecha_compromiso"?}` | 201 `{"idorden","folio","estatus"}` | `registrada` |
| 8 | GET | `/{id}` | — | Detalle | — |
| 9 | PUT | `/{id}` | Mismos campos editables de #7 excepto `vin` y `tipo_servicio` | Detalle | sin cambio |
| 10 | POST | `/{id}/inspection` | **multipart**: `respuestas` (JSON en texto), `observaciones`, `fotos[]`, `foto_reactivo[clave][]` (de 1 a 3 por reactivo `con_observacion`; solo versión 2). Al menos 1 foto en total | `{"idinspeccion","estatus"}` | `inspeccionada` |
| 11 | PUT | `/{id}/scope` | `{"fecha_compromiso","actividades":[{"idactividad"?,"descripcion","tipo_ejecutor"?,"idproveedor_mrp"?,"horas_estimadas"?,"tecnicoid"?,"campos"?:[{"clave","valor"}],"materiales":[{"idmaterial"?,"idinsumo","cantidad_estimada"}]}],"materiales_generales":[...]}` (reemplaza el alcance original; materiales históricos según D77) | `{"total_estimado"}` | sin cambio |
| 12 | POST | `/{id}/submit` | `{"comentario"?}` | `{"estatus"}` | `por_autorizar` |
| 13 | POST | `/{id}/approve` | `{"comentario"?}` | `{"estatus"}` | `autorizada` |
| 14 | POST | `/{id}/reject` | `{"comentario"}` (mín. 10) | `{"estatus"}` | `cancelada` |
| 15 | POST | `/{id}/start` | Retirado del flujo por D84; responde 409 para una solicitud válida. | Error 409 | sin cambio |
| 16 | PUT | `/{id}/execution` | `{"actividades":[{"idactividad","fecha_inicio"?,"fecha_fin"?,"horas_reales"?,"costo_real"?,"observaciones"?}],"materiales":[{"idmaterial","cantidad_consumida","costo_unitario_real"}]}`. Con tramos, cambiar inicio, fin u horas da 422. Los costos internos con tarifa se calculan automáticamente; proveedor no registra horas. En autorizada acepta inicio efectivo externo o captura manual D87 y activa D84; en Calidad y Liberada solo importe de factura externa | `{"costos":{...}}` | `en_proceso` al primer inicio efectivo; demás sin cambio |
| 17 | POST | `/{id}/extras` | `{"descripcion","tipo_ejecutor"?,"idproveedor_mrp"?,"horas_estimadas"?,"tecnicoid"?,"campos"?:[{"clave","valor"}],"materiales":[...],"comentario"?}` | `{"idactividad","estatus"}` | `adicional_por_autorizar` |
| 18 | POST | `/{id}/extras/{extraId}/approve` | `{"comentario"?}` (`extraId` = `idactividad` del adicional) | `{"estatus","total_estimado"}` | `en_proceso` |
| 19 | POST | `/{id}/extras/{extraId}/reject` | `{"comentario"}` (mín. 10) | `{"estatus"}` | `en_proceso` |
| 20 | POST | `/{id}/send-to-quality` | `{"comentario"?}`. Con un tramo abierto da 409 | `{"estatus"}` | `en_calidad` |
| 21 | POST | `/{id}/quality` | **multipart**: `resultado` (`aprobada` o `rechazada`; debe coincidir con `respuestas`: `aprobada` con un reactivo `rechazado` da 422 en ese reactivo y `rechazada` sin ninguno da 422 en `resultado`, D42), `respuestas` (JSON), `observaciones`? (opcionales en ambos resultados, sin mínimo), `pdi` (archivo; **obligatorio si aprueba**), `fotos[]`?, `foto_reactivo[clave][]` (de 1 a 3 por reactivo `rechazado`, en cualquier versión; solo en esos reactivos) | `{"idinspeccion","intento","estatus"}` | `liberada` o `en_proceso` |
| 22 | POST | `/{id}/close` | `{"comentario"?,"confirmar_consumo_cero"?}`. Con horas extra pendientes devuelve 409 | `{"estatus","total_real"}` | `finalizada` |
| 23 | POST | `/{id}/cancel` | `{"comentario"}` (motivo, mín. 10) | `{"estatus"}` | `cancelada` |
| 24 | POST | `/{id}/evidences` | **multipart**: `etapa` (`inspeccion`, `avance`, `calidad`, `cierre`), `archivos[]`; para proveedor `idactividad`, `tipo_documento` (`cotizacion`, `factura`) | `[{"idevidencia","nombre_original"}]` | sin cambio |
| 25 | GET | `/{id}/evidences` | — | `[Evidencia]` | — |
| 26 | GET | `/evidences/{evId}/file` | — | Archivo binario con `Content-Type` y `Content-Disposition`; valida alcance de su OT (404 si no) | — |

## Campos técnicos (alcance y adicional)
- El cliente manda solo `clave` y `valor`; lo demás sale de `config_servicio`. En listas, `valor` es el `idopcion`.
- Texto: máximo 500 caracteres. Número: finito, admite decimales y negativos. Un opcional vacío no se guarda.
- Obligatorio vacío, valor inválido, campo ajeno o repetido: 422 con la ruta del campo, por ejemplo `actividades.0.campos.sistema`. No se guarda nada.

## Archivos
- Cargas HTTP con `UPLOAD_ERR_OK` e `is_uploaded_file`. MIME real con `finfo`: fotos solo `image/jpeg`, `image/png`, `image/webp`; `pdi` y `documento` admiten además `application/pdf`. Máximo 10 MB por archivo. En inspección y dictamen, máximo 20 archivos y 100 MB por envío (fotos generales, fotos por reactivo y PDI cuentan juntos); en #24, 10 archivos. Error 422 con el índice del archivo (`foto_reactivo.<clave>.<i>`) o en `archivos` si se pasa del envío. Si el cuerpo pasa de `post_max_size`, PHP lo descarta y la respuesta lo explica (ver `habilitacion.md`).
- Se guardan en `storage/srv_evidencias/{idorden}/` (carpeta 0750, archivos 0640) con nombre aleatorio de 32 caracteres hexadecimales y extensión derivada del MIME (`jpg`, `png`, `webp`, `pdf`). El nombre original solo se conserva saneado en BD, máximo 255 caracteres. `ruta` es relativa a la raíz del proyecto.
- Nunca se sirven por URL directa; solo por el endpoint 26, con alcance de OT, ruta canónica dentro de `storage/srv_evidencias`, MIME de BD, `nosniff` y disposición `inline` con `filename` saneado y `filename*` UTF-8. (Ubicación definitiva: P-05.) `storage/` ya está en `.git/info/exclude`.
- Integración backend: `Srv_evidenciasService::inspect($id, $user, $payload, $files)` y `qualityVerdict(...)` reciben respuestas ya decodificadas/validadas y `$files` con la estructura de `$_FILES` (`fotos`, `pdi`, `foto_reactivo`). Construyen `workflowFiles(...)`, un Closure `(int $idinspeccion, array &$rutas): array` para el Workflow actual, sin abrir una segunda transacción. Devuelve `ids_evidencia` y `rutas`; anexa cada ruta al argumento por referencia apenas se escribe.
- Para #24, `store($id, $etapa, $files, $user, $idinspeccion = null, $tipoArchivo = 'foto', $idactividad = null, $tipoDocumento = null)` acepta un bloque de `$_FILES` o una lista de archivos; devuelve `evidencias` (la salida pública de #24), `ids_evidencia` y `rutas` (solo uso interno). Para PDF se debe invocar con tipo `documento`; `pdi` requiere dictamen de calidad. `list($id, $user)` entrega #25 sin rutas internas. Validaciones del servicio de archivos lanzan `InvalidArgumentException` con errores JSON (422).

## Checklists
- Inspección inicial, versión 2: el `checklist_inicial` de `config_servicio`, con opciones `ok` y `con_observacion` ("Checklist de inspección inicial").
- Inspección inicial, versión 1: fijo en `Srv_checklistEnum` (opciones `ok`, `con_observacion`, `no_aplica`, más comentario), sin fotos por reactivo: `carroceria`, `danos_visibles`, `pintura`, `cristales_faros_espejos`, `accesorios`, `fluidos`, `llaves`, `interior`. Además `combustible` con opciones `vacio`, `1/4`, `1/2`, `3/4`, `lleno`. Todos obligatorios.
- Calidad ("Checklist de inspección final"): el `checklist` de `config_servicio`, con opciones `aprobado` y `rechazado`. Ambos se configuran por tipo en `contrato-catalogos.md`.
- **Fotos por reactivo:** cada respuesta negativa (`con_observacion` o `rechazado`) exige de 1 a 3 en `foto_reactivo[clave][]`. Más de 3, foto en otra respuesta, clave ajena al checklist o fotos por reactivo en una inspección de versión 1: 422 en `foto_reactivo.<clave>`. `requiere_foto` se ignora.
- **Aprobar con cualquier reactivo en `rechazado` es 422**, sea obligatorio u opcional. Un opcional sin contestar no se envía.
- `respuestas` se guarda como `[{"clave","valor","comentario"}]`; en calidad y en la inicial de versión 2 agrega `etiqueta`, tomada de la configuración y no del cliente. En los dictámenes anteriores se resuelve al leer. Una clave que no pertenece al checklist es 422.

## Tarifas de técnicos (MVP4, bloque 2)

Base `/api/v1/service-rates`. Todas las rutas usan AuthMiddleware y permiso independiente SRV_TARIFAS. En `/technicians/{id}`, el ID es siempre **tecnicoid** (usuarios.idusuario); en `/periods/{id}` es idperiodo.

| Método | Ruta | Permiso | Entrada |
| --- | --- | --- | --- |
| GET | `/technicians` | r | — |
| GET | `/technicians/{id}/history` | r | — |
| POST | `/technicians` | w | tecnicoid, idperiodo, salario_neto |
| PUT | `/technicians/{id}` | u | idperiodo, salario_neto |
| POST | `/technicians/{id}/status` | d | activo (booleano) |
| GET | `/periods` | r | — |
| POST | `/periods/{id}/preview` | r | horas |
| PUT | `/periods/{id}` | u | horas |

- Técnicos elegibles según D23: usuarios activos de la planta con SRV_BANDEJA r. El listado incluye los técnicos elegibles sin salario configurado (campos de tarifa nulos). Devuelve tecnicoid, nombre, idtarifa, idperiodo, salario_neto, horas_periodo, tarifa_hora y estado.
- Periodos: idperiodo, clave, nombre, horas, estado. Semanal 48, quincenal 96 y mensual 208 son valores iniciales configurables globalmente.
- Enviar salario_neto y horas como cadenas decimales con hasta dos decimales. Salario no negativo (hasta 12 dígitos enteros), horas positivas (hasta 6 dígitos enteros). Los importes salariales salen como cadenas decimales. El servicio calcula tarifa = salario / horas mediante BCMath con una cifra adicional y redondeo half-up a 4 decimales. El costo de actividad se calcula mediante multiplicación exacta y redondeo half-up a 2 decimales al final.
- Alta 201; cambios 200. Devuelven idtarifa, tecnicoid e idhistorial_tarifa de la versión creada. Un cambio de estado sin cambio efectivo devuelve los IDs de tarifa y técnico. Alta duplicada 409; técnico no elegible, periodo no activo o valor fuera de rango 422.
- Historial: versiones completas e inmutables ordenadas por idhistorial_tarifa descendente, con idtarifa, tecnicoid, idperiodo, salario_neto, horas_periodo, tarifa_hora, estado_tarifa, accion, motivo, created_at y created_by. Acciones: alta, cambio_salario, baja, reactivacion y recalculo_periodo. Reactivar recalcula con las horas vigentes.
- Vista previa y aplicación de horas devuelven `{"tecnicos_afectados":2}`. La vista previa cuenta tarifas activas del periodo en todas las plantas; aplicar vuelve a calcular bajo bloqueo, actualiza cada tarifa y escribe su versión en la misma transacción. Si las horas no cambian, devuelve cero. Las actividades congeladas se conservan.
- Las escrituras bloquean periodos y tarifas, con historial y auditoría atómicos. log_audit registra tabla, IDs y acción, sin importes. 403 y 422 carecen de valores salariales. Salarios, tarifa e historial salarial se consultan exclusivamente mediante SRV_TARIFAS r. Las escrituras devuelven IDs o conteo.
- Integración interna para bloque 3: `Srv_tarifasService::lockActiveRate($tecnicoid)` exige transacción abierta, bloquea tarifa y versión y devuelve `tarifa_hora` e `idhistorial_tarifa`. Si no hay tarifa activa con versión lanza 422 con mensaje claro; el llamador controla la transacción y la elegibilidad. `calculateActivityCost($horas, $tarifa)` recibe cadenas y devuelve el costo redondeado.


### MVP4 — 3a: asignación técnica

- Una asignación nueva en Alcance o Agenda congela tarifa_hora, idhistorial_tarifa y tarifa_asignada_at en la misma transacción. D84 completa las tarifas históricas faltantes al primer inicio de la OT, con 409 si no hay tarifa vigente y sin alterar el estimado autorizado. Sin salario activo el endpoint responde 422 con el mensaje correspondiente. Reasignar una actividad con trabajo registrado, incluso con tramos cerrados, responde 409. Mantener el mismo técnico conserva su tarifa congelada.
- La agenda admite por_autorizar. Reasignar antes de autorizar recalcula costo_estimado y total_estimado de la OT. Tras autorizar, el estimado permanece autorizado. Cancelar, no autorizar o reemplazar el alcance libera la programación mediante baja lógica.
- En ejecución, para actividades con tarifa congelada se calcula costo_real a partir de horas_reales (medidas o capturadas, según corresponda) y tarifa_hora con BCMath y half-up a dos decimales. Las asignaciones anteriores sin tarifa conservan su costo manual. La API conserva las claves previas en 3a; la visibilidad de costos por actividad se modifica en 3c.


### D82 — consulta de proveedores MRP

Todas las rutas utilizan AuthMiddleware y consultan la planta del recurso indicado, validando su alcance en el servidor.

| Método | Ruta completa | Permiso | Alcance |
| --- | --- | --- | --- |
| GET | `/api/v1/service-orders/{id}/providers?q=` | SRV_ORDENES r | Planta de la OT y `canView` |
| GET | `/api/v1/service-orders/{id}/providers/{providerId}` | SRV_ORDENES r | Planta de la OT y `canView` |
| GET | `/api/v1/service-inventory/warehouses/{id}/providers?q=` | SRV_ALMACEN r | Planta del almacén, D81 |
| GET | `/api/v1/service-inventory/warehouses/{id}/providers/{providerId}` | SRV_ALMACEN r | Planta del almacén, D81 |

Búsqueda por razón social, nombre comercial o RFC, parametrizada con LIKE escapado, de 2 a 100 caracteres. La búsqueda vacía u omitida devuelve hasta 10 proveedores distintos recientes utilizados en actividades con estado distinto de 0 y vales de la misma planta. La búsqueda devuelve hasta 20 resultados. En ambos casos solo se incluyen proveedores MRP con `estatus_onboarding = 'Aprobado'`, `estatus_operativo = 1`, `deleted_at IS NULL` y asignación a la planta. La respuesta `data` es un arreglo de objetos `{id, razon_social, nombre_comercial, rfc, origen}`; `id` y `providerId` son cadenas decimales unsigned. Consulta inválida: 422; sin permiso: 403; OT, almacén o proveedor inelegible/inexistente en el detalle: 404.

El detalle devuelve los mismos cinco campos y `contacto` con `{nombre, telefono, correo}` del contacto vigente de menor `id_contacto`, y `domicilio` con `{tipo, calle, num_ext, num_int, colonia, cp, municipio, ciudad, estado}` del domicilio principal vigente de menor `id_direccion`. Cada objeto es nulo cuando no existe el registro correspondiente. Servicios realiza consultas de solo lectura del maestro.

### MVP4 — 3b: ejecución externa y documentos

- El alcance y los adicionales aceptan `tipo_ejecutor` (por omisión `tecnico`) e `idproveedor_mrp` como cadena decimal unsigned. El alcance original admite proveedor pendiente (`null` u omitido) únicamente al guardar en `inspeccionada`; el adicional requiere proveedor elegible al solicitarse. En actividad externa, `horas_estimadas` se omite o es cero; sin técnico, tarifa ni horas reales. El alcance técnico acepta `tecnicoid` opcional y el adicional técnico lo exige; el estimado se calcula y congela en servidor al guardar. En el alcance/en adicionales se rechaza `costo_estimado` enviado por el cliente. El importe de cotización se registra con el archivo y se guarda en `costo_estimado` de la actividad. El detalle incluye `tipo_ejecutor`, `idproveedor_mrp`, `proveedor_razon_social`, `proveedor_rfc` y `proveedor_elegible`. Antes de autorizar, la identidad es la actual del maestro y la elegibilidad es booleana (false si el proveedor está pendiente o inelegible). Después de autorizar, presenta identidad congelada con `proveedor_elegible: null`.
- Para editar el alcance de una actividad existente, reenviar su idactividad vigente de la misma OT, una sola vez. Si se conserva el mismo ID MRP seleccionado, se crean nuevos registros de cotización y factura vinculados a la nueva actividad, con el mismo archivo privado y los vínculos anteriores históricos. Si se cambia el ID MRP o se crea otra actividad, los documentos anteriores quedan en su versión y se requiere cotización propia. El alcance original solo se guarda en inspeccionada; una sustitución posterior a autorizar utiliza adicional o reproceso existente.
- #24, `POST /{id}/evidences`: multipart `etapa`, `archivos[]`, más `tipo_documento=cotizacion|factura` e `idactividad` para documentos externos; cotización exige `importe_cotizacion` positivo de hasta dos decimales y actualiza el presupuesto en la transacción del archivo. El servidor fija tipo_archivo=documento y verifica actividad vigente de proveedor de la misma OT. Si falta `idproveedor_mrp`, devuelve 422 antes de almacenar archivos con el mensaje «Selecciona el proveedor antes de cargar la cotización». Cotización mientras la actividad está pendiente de autorización; factura durante ejecución, Calidad o Liberada, también durante la autorización de otro adicional cuando la actividad ya está autorizada. Permiso SRV_ORDENES w; operaciones auditadas. #25 y detalle incluyen idactividad y tipo_documento, sin ruta física.
- #12 exige técnico asignado por actividad técnica; #12 y #13 exigen cotización vigente con importe positivo y proveedor elegible para la planta de la OT (422). #17 exige elegibilidad al solicitar adicional; #18 revalida elegibilidad y cotización. Al autorizar, se congela razón social y RFC. La pérdida posterior de elegibilidad permite continuar ejecución, facturación, Calidad y cierre. #15 asigna únicamente actividades técnicas. #16 registra inicio/fin del proveedor (usuario con w), observaciones e importe de factura (costo_real); horas reales de proveedor dan 422. En en_proceso se exige la fecha de inicio guardada o incluida en el payload; intentar registrar fin sin inicio devuelve 422. Para en_calidad y liberada, el cuerpo se limita a actividades con idactividad y costo_real de proveedor autorizado, y materiales vacío. Se conserva el estatus y se registra auditoría.
- #20 exige inicio y fin de proveedores y conserva la validación de fin y horas reales de técnicos. #22 exige factura vigente e importe real por actividad de proveedor autorizada, además de las condiciones actuales de cierre. Reproceso externo con cobro extra se solicita por #17 y se autoriza por #18 con su propia cotización y factura.
- La agenda, sus empalmes, la bandeja y los tramos excluyen proveedores. Los tres renglones de costos y los permisos se describen en 3c.


### MVP4 — 3c: costos y visibilidad

- En detalle y ejecución, `costos.estimado` y `costos.real` contienen `mano_obra`, `servicios_externos`, `materiales` y `total`. El total suma los tres conceptos con BCMath a dos decimales. Los productos de materiales se acumulan con siete decimales y se redondean half-up a dos al final. Los adicionales solo se incluyen en el estimado una vez autorizados; el real conserva los importes capturados en actividades vigentes. Las actividades anteriores al MVP4 se contabilizan como mano de obra interna.
- SRV_ORDENES r permite consultar los agregados de costos de la OT, costos externos por actividad y materiales. En actividades técnicas con tarifa_hora no nula, las claves existentes `costo_estimado` y `costo_real` se devuelven en null si falta SRV_TARIFAS r. Los importes manuales (tarifa_hora nula, incluidas actividades anteriores al MVP4) son visibles con SRV_ORDENES r. Los agregados se calculan antes de proteger el detalle, por lo que no dependen del permiso de tarifas.
- Con ambos permisos, la actividad técnica incluye también `tarifa_hora` (decimal de cuatro cifras como cadena), `idhistorial_tarifa` y `tarifa_asignada_at`. Una asignación anterior sin tarifa conserva los importes manuales y tiene estos campos nulos. Sin SRV_TARIFAS r esas claves se omiten. La OT no incluye salario_neto; agenda y bandeja conservan sus proyecciones sin salarios, tarifas ni costos internos.
- Las escrituras autorizadas por w/u conservan sus permisos. Si el usuario no tiene SRV_ORDENES r, los importes financieros de sus respuestas se devuelven en null conservando las claves. El cálculo y la persistencia no dependen de sus permisos de consulta.
- `config_servicio` versiones 1 y 2 se conserva intacto.

### MVP6 — 3b: vales, existencias y kárdex

Base `{base_url}/api/v1/service-inventory`, con `AuthMiddleware` y permisos `SRV_ALMACEN`.

D81 aplica el alcance por planta del usuario autenticado a almacenes, centros, vales, existencias, kárdex y salidas de OT. Los vales vinculados a una OT requieren además `canView`. Los detalles, stock y kárdex de almacén ajeno devuelven 404; los listados y sus totales se filtran antes de paginar. Un cursor de vale ajeno se trata como inexistente (422). Las escrituras y reintentos por UUID fuera de alcance devuelven 403 sin datos del vale. Los catálogos de insumos, unidades, conversiones, motivos y parámetro son globales.

`GET /warehouses` y `GET /warehouses/{id}` incluyen `responsableid` y `responsable` (nombre completo del usuario asignado, nulo si ya no existe), sin otros datos del usuario.

Para los selectores de responsable de almacén y técnico receptor, `GET /users?q=texto` requiere `SRV_ALMACEN r`. Busca por nombre completo entre usuarios activos (`status = 1`), con mínimo 2 caracteres después de quitar espacios exteriores (422 si no se cumple). Devuelve `data` como arreglo de hasta 20 objetos `{id, nombre}`, ordenados por nombre e ID. El selector de planta reutiliza `GET /api/v1/catalogs/plants`.

| Método | Ruta | Permiso | Entrada y respuesta |
| --- | --- | --- | --- |
| GET | `/movements` | r | Filtros opcionales `idalmacen` (origen o destino), `idinsumo`, `tipo` (tipo del vale o `reverso`), `fecha_desde`, `fecha_hasta` (inclusivas, YYYY-MM-DD), `limit`, `cursor` (iddocumento), `con_total`. Devuelve encabezados paginados con `idproveedor_mrp` y `proveedor` (razón social congelada). |
| POST | `/movements` | w | `operacion_uuid`, `tipo`, `idalmacen`, `lineas[]`; cada línea con `idinsumo`, `idunidad_capturada`, `cantidad_capturada` y `costo_capturado` cuando corresponda. Según el tipo: `idalmacen_destino`, `idorden` (obligatorio en `salida_ot` y `devolucion_ot`), `idcentro`, `idtecnico` (obligatorio en `salida_ot` y `salida_centro_consumo`), `idproveedor_mrp` (cadena unsigned obligatoria únicamente en compra y devolución a proveedor), `referencia`, `idmotivo`, `motivo_texto`, `confirmar_variacion`. Cada línea de `devolucion_ot` requiere `idlinea_origen` de una salida de la misma OT, almacén e insumo. En salida OT, D85 exige pendiente autorizado más tolerancia y `motivo_texto` cuando se supera el pendiente. Devuelve el vale completo (201 o 200 por reintento). |
| GET | `/movements/{id}` | r | Encabezado y `lineas` con valores y saldos históricos. Incluye `almacen`, `almacen_destino` (nulo si no aplica), `tecnico` (nombre completo del usuario receptor, nulo si no aplica o ya no existe), `registrado_por` (nombre completo del usuario que registró, nulo si ya no existe) e `iddocumento_reverso` (ID del vale que revierte este documento, nulo si sigue aplicado) y, por línea, `clave`, `descripcion`, `unidad` (clave de unidad base), `unidad_capturada` (clave de unidad de captura), `decimales_unidad`, `decimales_unidad_capturada` y `almacen` de la línea. Incluye `idproveedor_mrp` como cadena y `proveedor` como razón social congelada, ambos nulos cuando no aplican. Las respuestas de alta, reverso y reintento incluyen los mismos datos descriptivos. |
| POST | `/movements/{id}/reverse` | u | `operacion_uuid` y `motivo_texto` obligatorios. Devuelve el vale de serie R (201 o 200 por reintento). Los vales de OT devuelven 409. |
| GET | `/stock` | r | `idalmacen` obligatorio. Devuelve las existencias y los insumos con niveles activos del almacén, con cantidad, valor_total, promedio, mínimo, punto_reorden, máximo, semáforo, `unidad` y `decimales_unidad`. |
| GET | `/kardex` | r | `idalmacen`, `idinsumo` obligatorios; `limit`, `cursor` (idlinea), `con_total` opcionales. Devuelve líneas paginadas con folio, serie, fecha y saldos históricos; incluye `clave`, `descripcion`, `unidad`, `unidad_capturada`, `decimales_unidad`, `decimales_unidad_capturada`, `almacen` de la línea, `almacen_origen` del vale y `almacen_destino` (nulo si no aplica). |

- Paginación por cursor: `data={items,next_cursor}`, por defecto `limit=50`, máximo 500. La primera página omite `cursor`. Movimientos ordena por `created_at DESC, iddocumento DESC`; la página siguiente envía como cursor el `iddocumento` del último registro recibido y obtiene los anteriores a su fecha e ID. Kárdex ordena por `idlinea DESC` y continúa con las líneas de ID menor al cursor. `next_cursor` es nulo al final. Un cursor de movimiento inexistente devuelve 422. `con_total=1` agrega `total` con el conteo de todos los registros que coinciden con los filtros, independientemente del cursor.
- Semáforo de existencias: `sin_existencia` si cantidad = 0; `bajo_minimo` si cantidad < mínimo; `sobre_maximo` si cantidad > máximo configurado; `reorden` si cantidad ≤ punto de reorden; `normal` en el intervalo restante; `sin_nivel` si hay existencia y faltan niveles activos. Los niveles sin existencia registrada se muestran con saldo cero.
- Compra y devolución a proveedor exigen ID MRP elegible para la planta del almacén dentro de la transacción (422 si falta o es inelegible). El servidor obtiene la razón social del maestro y la congela en `proveedor`. Los demás tipos rechazan el campo `idproveedor_mrp` (422). Reversos y reintentos UUID conservan identidad original sin revalidar elegibilidad, con alcance D81.
- La salida a centro de consumo exige un técnico activo. La cantidad capturada respeta los decimales de la unidad de captura. El reverso exige motivo no vacío. Los vales y saldos se devuelven con sus decimales como cadenas.

### D85 — Surtido de OT en Almacén

- `GET /api/v1/service-inventory/orders/pending-supply` requiere `SRV_ALMACEN r`, aplica planta y alcance de OT D81 antes de paginar. Filtros `modo=surtir|adicional|devolver` (predeterminado `surtir`), `folio` exacto, `plantaid`, `cursor` (idorden descendente), `limit` (50, máximo 500). Respuesta `{items,next_cursor}` con `idorden, plantaid, folio, estatus, fecha_compromiso`. `surtir` devuelve OT autorizadas/en_proceso con pendiente positivo; `adicional` OT adicional_por_autorizar con pendiente del alcance ya aprobado; `devolver` OT en estados D74 con consumo neto positivo, incluso si se surtió todo o se canceló. Excluye históricas.
- En el mismo GET, `idorden` consulta el detalle de una OT visible, histórica/ajena/inexistente 404. Respuesta `{order,items}`, por insumo con `idinsumo, clave, descripcion, idunidad, unidad, decimales_unidad, estado, variacion_pct, cantidad_estimada, cantidad_entregada, cantidad_devuelta, cantidad_real, cantidad_pendiente, cantidad_maxima`. Cantidad real es entregada − devuelta; pendiente puede ser negativo. Máximo a surtir = max(0, estimado + estimado × variación/100 − real) en unidad base, con cuatro decimales y tolerancia truncada hacia cero. El detalle también permite consultar OT completamente surtidas. El porcentaje específico del insumo tiene prioridad sobre el parámetro global `SRV_ALMACEN_VARIACION_PCT`; si ambos faltan, cero.
- `POST /movements` con `salida_ot` conserva D74, exige `SRV_ALMACEN w`, y vuelve a consultar saldo autorizado después de bloquear la OT. Se compara cantidad base convertida con el máximo acumulado. Exceder el pendiente requiere `motivo_texto`; superar el máximo o insumo sin estimado autorizado devuelve 422 «Excede lo autorizado; solicita un adicional». El consumo histórico fuera de estimado conserva visibilidad. El reintento UUID retorna el vale original según D81 aun si el saldo ahora es menor. Devoluciones conservan D74/D78 y su línea de salida de la misma OT, almacén e insumo; no exceden su cantidad pendiente. Se conserva el orden de locks OT → folio → catálogos FOR SHARE → existencias FOR UPDATE.

### MVP6 — 4b: consumo de OT

- `GET /api/v1/service-orders/supplies?q=texto` (SRV_ORDENES r) busca por clave o descripción de insumos activos, mínimo dos caracteres y máximo 20 resultados. Devuelve `idinsumo`, `clave`, `descripcion` y `unidad` (clave de unidad base). Con `idorden` verifica alcance de la OT y agrega `costo_unitario_estimado` y `costo_en_planta` para su planta. El selector técnico usa `GET /catalogs?idorden=...`, que agrega `tecnicos_alcance` y `puede_ver_tarifas` con las restricciones D62. Los caracteres especiales de LIKE se buscan literalmente.

- `GET /api/v1/service-inventory/orders/{id}/outputs` (SRV_ALMACEN r) devuelve un arreglo de líneas de salida de la OT, ordenadas por `idlinea` descendente. Incluye `idlinea` (origen de la devolución), `iddocumento`, `folio`, `idalmacen`, `almacen`, `idinsumo`, `clave`, `descripcion`, `idunidad` (base), `unidad`, `decimales_unidad`, `cantidad_salida`, `cantidad_devuelta`, `cantidad_pendiente` y `costo_unitario_base`. Las cantidades son positivas o cero, expresadas en unidad base, y los decimales se devuelven como cadenas. Las líneas totalmente devueltas tienen pendiente cero. OT sin salidas, históricas o inexistentes devuelven un arreglo vacío. La consulta es informativa y el registro de devolución vuelve a validar el pendiente dentro de la transacción.

- Alcance y adicionales de una OT con `materiales_historicos=0`: cada material requiere `idinsumo` activo y `cantidad_estimada`. Se guarda la clave de su unidad base y, si se omite `descripcion`, la del catálogo. El servidor calcula `costo_unitario_estimado` con el promedio ponderado de la planta (suma de valor entre suma de cantidad; cero cuando no hay existencia); enviarlo devuelve 422. El detalle agrega `materiales_historicos`, `idinsumo` por material y, en OT de almacén, `consumo_cero_por` y `consumo_cero_fecha`.
- El renglón real de materiales se calcula por importe neto de los vales de almacén de la OT. `PUT /{id}/execution` exige materiales vacío en una OT de almacén. Las OT históricas conservan su estimado y captura manual. Los permisos de costos siguen las reglas de 3c.
- `GET /{id}/consumption` (SRV_ORDENES r, mismo alcance de OT) devuelve `{materiales_historicos,items}`. Cada item contiene `idinsumo`, `descripcion`, `unidad`, `decimales_unidad`, `cantidad_estimada`, `cantidad_real`, `importe_estimado`, `importe_real`, `desviacion_cantidad` y `desviacion_importe` (real menos estimado). El estimado incluye alcance original vigente y adicionales autorizados; el real incluye consumo sin estimado. Las OT históricas devuelven la marca histórica e items vacío.
- El cierre de una OT de almacén con cantidad neta consumida cero exige `confirmar_consumo_cero=true` (422 si falta), con usuario y fecha registrados en la misma transacción. Cuando hay cantidad consumida, se cierra sin registrar esa marca. La cancelación conserva los movimientos.

### D86 — Rechazo vigente en Bandeja

`GET /api/v1/service-tasks` conserva SRV_BANDEJA r y el alcance propio. En actividades propias en reproceso vigente añade `rechazo_calidad` con `intento`, `puntos` (objetos `etiqueta`, `valor=rechazado`, `comentario`), `observaciones`, `usuario`, `created_at` y `evidencias` (ID, nombre, MIME y fecha). JSON inválido o sin puntos devuelve puntos vacío. No incluye costos ni datos de otras actividades.

`GET /api/v1/service-orders/evidences/{evId}/file` conserva el acceso habitual por SRV_ORDENES r y canView. Con SRV_BANDEJA r únicamente autoriza evidencia de calidad ligada al último dictamen, que debe estar rechazado, en una OT con actividad propia técnica en reproceso vigente. Excluye documentos de proveedor, evidencias vinculadas a actividades, otros dictámenes y OT fuera de ejecución. El rechazo de acceso devuelve 404. Se conserva la validación y entrega del archivo privado.


### D87 — Captura manual de tiempos

- `PUT /{id}/execution`, con `SRV_ORDENES w` y alcance D81, acepta una actividad autorizada con `captura_manual: true`, `fecha_inicio`, `fecha_fin` (hora de México, `Y-m-d H:i:s`) y `motivo_captura` (obligatorio para técnico, opcional para proveedor; máximo 400 caracteres). La OT debe estar autorizada o en proceso.
- El intervalo debe iniciar desde la autorización de la OT y, cuando aplica, del adicional o del ciclo de reproceso. Inicio < fin <= hora del servidor. Fechas o motivo inválidos dan 422, fuera de alcance 404 y falta de permiso 403.
- Técnico con tramo abierto, actividad terminada en el ciclo o traslape con trabajo de cualquier OT da 409. Se bloquea la tarifa vigente del técnico tras bloquear la OT y antes de bloquear los tramos, mediante `Srv_tarifasService::lockActiveRate()`. Sin tarifa vigente da 409. Se guarda tramo de trabajo cerrado y se calculan horas y costo con tarifa congelada. Los registros previos conservan sus datos. Proveedor guarda fechas sin tramo. La primera captura efectiva reutiliza la transición de D84.
- El inicio efectivo de proveedor en tiempo real usa `iniciar_proveedor: true`, con hora del servidor. Las modificaciones manuales de tiempos requieren el contrato D87. La factura usa el contrato existente.
- El detalle indica `captura_tiempos_pendiente` y presenta autor y, cuando se indicó, motivo en las observaciones y auditoría. La actividad de técnico terminada sale de Bandeja y el rechazo D86 deja de estar vigente para ella.

## MVP8-03 — Horas extra (D89)

Las rutas de esta sección usan `AuthMiddleware` y la base `/api/v1`. El éxito devuelve 200. El identificador de Bandeja y del dictamen es `idactividad`. En corrección se usa `idtramo` y en Ejecución, `idorden`.

| Método y ruta nueva | Entrada y respuesta | Permiso |
|---|---|---|
| POST `/service-tasks/{id}/switch-to-overtime` | Sin cuerpo. Cierra el tramo normal abierto y abre un extra pendiente con la misma hora del servidor. Devuelve `actividad` y `avisos` | `SRV_BANDEJA u`, actividad propia |
| POST `/service-schedule/activities/{id}/overtime/decision` | `{"decision":"aprobar","comentario":"Trabajo verificado"}` o `{"decision":"rechazar"}`. Comentario opcional de hasta 500 caracteres. Devuelve `idactividad`, `estatus_extra` y número de `tramos` | `SRV_AGENDA u`, planta propia y tramos ajenos |
| GET `/service-rates/overtime-factor` | Sin cuerpo. Devuelve `{"factor":"2.00"}` | `SRV_TARIFAS r` |
| PUT `/service-rates/overtime-factor` | `{"factor":"2.50"}` como texto con dos decimales, de `1.01` a `5.00`. Devuelve el factor guardado | `SRV_TARIFAS u` |

**Bandeja.** `GET /service-tasks` con `SRV_BANDEJA r` devuelve en cada actividad los tramos de trabajo propios del ciclo actual con `idtramo`, `inicio`, `fin`, `es_extra`, `estatus_extra` y `origen_extra`. El fin abierto es nulo. La acción `pasar_a_extra` se ofrece sobre un trabajo normal abierto en una OT en proceso.

- `POST /service-tasks/{id}/start` y `POST /service-tasks/{id}/resume` admiten `es_extra` booleano opcional, por defecto `false`. Un extra del técnico inicia pendiente.
- `POST /service-tasks/{id}/finish` admite `observaciones`, `marcas` y `cortes` opcionales. Ejemplo de una marca y un corte en tramos distintos.

```json
{"marcas":[{"idtramo":10,"es_extra":false}],"cortes":[{"id_normal":11,"id_extra":12,"corte":"2026-12-30 16:00:00"}]}
```

El servidor cierra el tramo abierto y aplica los cambios en la misma transacción. Solo admite tramos propios de trabajo del ciclo actual. El corte debe conservar los extremos de un par normal y extra contiguos. Un tramo solo puede intervenir en un ajuste. Alterar una marca o corte de origen `coordinador` devuelve 422.

**Agenda y Ejecución.** `GET /service-schedule/segments/review` con `SRV_AGENDA r` incluye los tramos de trabajo con marca vigente de hora extra y estado pendiente, además de los tramos por revisar y abiertos que superan el límite. Mantiene el alcance y el límite de 500 filas. El dictamen de horas extra se realiza por actividad en Costos.

`POST /service-schedule/segments/{id}/correct` (O4) requiere `inicio`, `fin` y `motivo`. Agenda y Ejecución usan el mismo formulario. `PUT /service-orders/{id}/execution` (O6, `saveExecution`) mantiene el cuerpo de D87 y admite los campos nuevos en cada actividad de captura manual.

```json
{"inicio":"2026-12-30 08:00:00","fin":"2026-12-30 18:00:00","motivo":"Ajuste de jornada","extra_desde":"16:00"}
```

```json
{"actividades":[{"idactividad":5,"captura_manual":true,"fecha_inicio":"2026-12-30 16:00:00","fecha_fin":"2026-12-30 18:00:00","motivo_captura":"Trabajo adicional","es_extra":true}],"materiales":[]}
```

- `es_extra` es booleano para todo el tramo. `extra_desde` admite `HH:mm`, `HH:mm:ss` en la fecha de inicio o fecha y hora completas. Los campos son excluyentes. El corte crea un tramo normal hasta esa hora y un extra hasta el fin. La marca vigente usa `COALESCE(c.es_extra_nuevo, t.es_extra)`.
- O4 y O6 requieren `SRV_AGENDA u`, planta propia y técnico ajeno. Una solicitud de Ejecución con otros cambios también requiere `SRV_ORDENES w`. O6 permite agregar trabajo cerrado a una actividad terminada de una OT autorizada, en proceso, en calidad o liberada. D87 conserva sus reglas para la captura ordinaria.
- Los extras que define el coordinador quedan aprobados con `origen_extra = coordinador`. Una corrección que conserva una extra aprobada mantiene su factor. Un traslape, un corte fuera del intervalo o una marca sobre un tramo distinto de trabajo devuelve 422. La operación se revierte completa.
- El dictamen bloquea todos los pendientes de la actividad con `FOR UPDATE`, conserva el origen y congela el factor al aprobar. Un pendiente abierto o un dictamen sin pendientes devuelve 409. Las acciones del técnico sobre una actividad terminada devuelven 409. La OT cerrada o cancelada impide cambios. La planta ajena o la intervención del coordinador en sus propios tramos devuelve 403.

**Detalle de OT.** `GET /service-orders/{id}` incluye `propio` en cada actividad y tramo. Es verdadero si su técnico coincide con el usuario de sesión. Ejecución ofrece Corregir con `SRV_AGENDA u` en tramos de trabajo ajenos y cerrados de OT abiertas. Oculta Agregar tramo en actividades propias.

El detalle incluye `horas_extra_pendientes` con `idactividad`, `actividad`, `horas`, `tramos` y `puede_dictaminar`. Con extras aprobadas o pendientes, `costos.real.horas_extra` suma las aprobadas. Solo con `SRV_TARIFAS r` se incluye `costos.real.importe_horas_extra`, cadena decimal con el importe completo de las horas aprobadas. La mano de obra total sigue D62. El cierre con pendientes devuelve 409.

## Indicadores — costo real

Base `/api/v1/service-indicators/real-cost`. Los tres GET requieren autenticación y ambos permisos de lectura (`SRV_ORDENES r` y `SRV_TARIFAS r`, D92). El servidor aplica el alcance antes de agregar datos. Total permite todas las plantas, planta fija la asignada y propio limita por usuario, con planta opcional.

### GET /real-cost/filters

Sin parámetros. Ejemplo 200 para alcance de planta. `planta_fija` es nulo para total y propio. En propio se ofrecen solo plantas con OT del usuario.

```json
{"status":"success","code":200,"message":"Operación exitosa","data":{"plantas":[{"id":56,"nombre":"Norte"}],"planta_fija":56,"tipos":[{"id":1,"clave":"pintura","nombre":"Pintura"}],"modelos":["Modelo A"],"rubros":["materiales","mano_obra","servicios_externos"]}}
```

### GET /real-cost y GET /real-cost/excel

| Parámetro | Regla |
|---|---|
| `desde`, `hasta` | Obligatorios, AAAA-MM-DD válidos, orden ascendente o iguales. Periodo inclusivo de hasta 12 meses en hora de México. |
| `rubros[]` | Repetir por rubro elegido. Uno a tres valores del catálogo, sin duplicados. |
| `plantaid` | Opcional, entero positivo dentro del alcance. |
| `tipo_servicio` | Clave opcional del catálogo, máximo 20 caracteres. |
| `modelo`, `sin_modelo` | Modelo opcional de hasta 100 caracteres o `sin_modelo=1` para modelo nulo. No combinar ambos. |
| `incluir_canceladas` | 1 por defecto, 0 para excluir. Ambos indicadores booleanos admiten 0 o 1. |
| `agrupar`, `pagina`, `limite` | Solo consulta. Agrupar por `ot` (predeterminado), `tipo_servicio` o `modelo`. Página positiva desde 1, límite 1 a 200, predeterminado 50. Excel rechaza estos parámetros. |

Cada OT finalizada o cancelada cuenta una vez por fecha de cierre o cancelación. Se suman solo los rubros elegidos, con costos guardados de actividades vigentes y materiales netos o manuales. Los importes son cadenas decimales. Las tarjetas cubren todas las páginas. En agrupaciones cada fila contiene el tipo o modelo, número de OT, importes elegidos y total. Sin coincidencias se devuelve 200 con filas vacías y totales cero.

Ejemplo `GET /real-cost?desde=2026-01-01&hasta=2026-01-31&rubros[]=materiales` (200).

```json
{"status":"success","code":200,"message":"Operación exitosa","data":{"total":"80.00","ot":1,"promedio_ot":"80.00","agrupacion":"ot","filas":[{"idorden":1,"folio":"OT-2026-000001","vin":"00000000000000001","estatus":"finalizada","fecha":"2026-01-31","tipo_servicio":{"id":1,"clave":"pintura","nombre":"Pintura"},"modelo":"Modelo A","cancelada":false,"historica":false,"materiales":"80.00","total":"80.00"}],"pagina":1,"limite":50,"total_filas":1}}
```

Al elegir mano de obra se incluye `mano_obra_manual` en cada OT. Ejemplo `GET /real-cost/excel?desde=2026-01-01&hasta=2026-01-31&rubros[]=materiales` (200).

```http
HTTP/1.1 200 OK
Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet
Content-Disposition: attachment; filename="costo-real.xlsx"
Cache-Control: private, no-store
```

El cuerpo binario contiene Detalle (OT-2026-000001, materiales y total 80.00) y Resumen (Pintura y Modelo A, 80.00 por agrupación). Incluye todas las páginas. Con mano de obra seleccionada, Detalle agrega las columnas numéricas «Horas extra» e «Importe horas extra» para las horas aprobadas. El importe completo ya forma parte de mano de obra y del total. Resumen conserva los rubros elegidos.

**Errores JSON**. 403 por permiso faltante o alcance denegado, antes de validar rubros. 422 por parámetros inválidos en consulta o Excel.

```json
{"status":"error","code":403,"message":"Se requiere permiso de lectura de Tarifas para consultar indicadores."}
```

```json
{"status":"error","code":422,"message":"Errores de validación","errors":{"hasta":"El periodo inclusivo admite máximo 12 meses."}}
```
