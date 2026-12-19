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
 "costos":{"estimado":{"mano_obra":800.00,"materiales":900.00,"total":1700.00},"real":{"mano_obra":0,"materiales":0,"total":0}}}
```
`vehiculo` se consulta en vivo al WMS (solo lectura); si no responde, `null`. `acciones_permitidas` la calcula el backend (ver `estados.md`): el frontend solo muestra los botones que vienen ahí.

`config_servicio` es la copia congelada al abrir la OT (ver `contrato-catalogos.md`); el frontend dibuja con ella los campos, el checklist de inspección final (`checklist`, de calidad) y, en la versión 2, el de inspección inicial (`checklist_inicial`). Es `null` solo en OT abiertas con el código del MVP1 y sin migrar: se consultan, pero su dictamen responde 409. `campos` trae lo capturado en cada actividad, con la etiqueta y el valor de ese momento. `reactivo_clave` indica qué reactivo respalda la foto.

Cada actividad trae además, del MVP3:
- `programacion`: la vigente, o `null`. `{"idprogramacion","ciclo","tecnicoid","tecnico","idlugar","lugar","inicio","fin","terminada"}`.
- `tramos`: `[{"idtramo","ciclo","tipo","motivo","motivo_detalle","tecnicoid","tecnico","revision","observaciones","inicio","fin","inicio_original","fin_original","horas"}]`; vacío si no se usó la bandeja.

En la pantalla de Ejecución, una actividad o un material sin capturar no se envía en #16. Con tramos solo se envían costo, observaciones y el mismo `fecha_inicio`.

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
| 11 | PUT | `/{id}/scope` | `{"fecha_compromiso","actividades":[{"idactividad"?,"descripcion","horas_estimadas","costo_estimado","campos"?:[{"clave","valor"}],"materiales":[{"idmaterial"?,"descripcion","unidad","cantidad_estimada","costo_unitario_estimado"}]}],"materiales_generales":[...]}` (reemplaza el alcance original) | `{"total_estimado"}` | sin cambio |
| 12 | POST | `/{id}/submit` | `{"comentario"?}` | `{"estatus"}` | `por_autorizar` |
| 13 | POST | `/{id}/approve` | `{"comentario"?}` | `{"estatus"}` | `autorizada` |
| 14 | POST | `/{id}/reject` | `{"comentario"}` (mín. 10) | `{"estatus"}` | `cancelada` |
| 15 | POST | `/{id}/start` | `{"asignaciones":[{"idactividad","tecnicoid"}]}`. Una actividad programada conserva el técnico de la agenda: otro distinto da 422 | `{"estatus"}` | `en_proceso` |
| 16 | PUT | `/{id}/execution` | `{"actividades":[{"idactividad","fecha_inicio","fecha_fin"?,"horas_reales"?,"costo_real"?,"observaciones"?}],"materiales":[{"idmaterial","cantidad_consumida","costo_unitario_real"}]}`. Con tramos, cambiar inicio, fin u horas da 422; costo y observaciones sí se guardan | `{"costos":{...}}` | sin cambio |
| 17 | POST | `/{id}/extras` | `{"descripcion","horas_estimadas","costo_estimado","campos"?:[{"clave","valor"}],"materiales":[...],"comentario"?}` | `{"idactividad","estatus"}` | `adicional_por_autorizar` |
| 18 | POST | `/{id}/extras/{extraId}/approve` | `{"comentario"?}` (`extraId` = `idactividad` del adicional) | `{"estatus","total_estimado"}` | `en_proceso` |
| 19 | POST | `/{id}/extras/{extraId}/reject` | `{"comentario"}` (mín. 10) | `{"estatus"}` | `en_proceso` |
| 20 | POST | `/{id}/send-to-quality` | `{"comentario"?}`. Con un tramo abierto da 409 | `{"estatus"}` | `en_calidad` |
| 21 | POST | `/{id}/quality` | **multipart**: `resultado` (`aprobada` o `rechazada`; debe coincidir con `respuestas`: `aprobada` con un reactivo `rechazado` da 422 en ese reactivo y `rechazada` sin ninguno da 422 en `resultado`, D42), `respuestas` (JSON), `observaciones`? (opcionales en ambos resultados, sin mínimo), `pdi` (archivo; **obligatorio si aprueba**), `fotos[]`?, `foto_reactivo[clave][]` (de 1 a 3 por reactivo `rechazado`, en cualquier versión; solo en esos reactivos) | `{"idinspeccion","intento","estatus"}` | `liberada` o `en_proceso` |
| 22 | POST | `/{id}/close` | `{"comentario"?}` | `{"estatus","total_real"}` | `finalizada` |
| 23 | POST | `/{id}/cancel` | `{"comentario"}` (motivo, mín. 10) | `{"estatus"}` | `cancelada` |
| 24 | POST | `/{id}/evidences` | **multipart**: `etapa` (`inspeccion`, `avance`, `calidad`, `cierre`), `archivos[]` | `[{"idevidencia","nombre_original"}]` | sin cambio |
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
- Para #24, `store($id, $etapa, $files, $user, $idinspeccion = null, $tipoArchivo = 'foto')` acepta un bloque de `$_FILES` o una lista de archivos; devuelve `evidencias` (la salida pública de #24), `ids_evidencia` y `rutas` (solo uso interno). Para PDF se debe invocar con tipo `documento`; `pdi` requiere dictamen de calidad. `list($id, $user)` entrega #25 sin rutas internas. Validaciones del servicio de archivos lanzan `InvalidArgumentException` con errores JSON (422).

## Checklists
- Inspección inicial, versión 2: el `checklist_inicial` de `config_servicio`, con opciones `ok` y `con_observacion` ("Checklist de inspección inicial").
- Inspección inicial, versión 1: fijo en `Srv_checklistEnum` (opciones `ok`, `con_observacion`, `no_aplica`, más comentario), sin fotos por reactivo: `carroceria`, `danos_visibles`, `pintura`, `cristales_faros_espejos`, `accesorios`, `fluidos`, `llaves`, `interior`. Además `combustible` con opciones `vacio`, `1/4`, `1/2`, `3/4`, `lleno`. Todos obligatorios.
- Calidad ("Checklist de inspección final"): el `checklist` de `config_servicio`, con opciones `aprobado` y `rechazado`. Ambos se configuran por tipo en `contrato-catalogos.md`.
- **Fotos por reactivo:** cada respuesta negativa (`con_observacion` o `rechazado`) exige de 1 a 3 en `foto_reactivo[clave][]`. Más de 3, foto en otra respuesta, clave ajena al checklist o fotos por reactivo en una inspección de versión 1: 422 en `foto_reactivo.<clave>`. `requiere_foto` se ignora.
- **Aprobar con cualquier reactivo en `rechazado` es 422**, sea obligatorio u opcional. Un opcional sin contestar no se envía.
- `respuestas` se guarda como `[{"clave","valor","comentario"}]`; en calidad y en la inicial de versión 2 agrega `etiqueta`, tomada de la configuración y no del cliente. En los dictámenes anteriores se resuelve al leer. Una clave que no pertenece al checklist es 422.
