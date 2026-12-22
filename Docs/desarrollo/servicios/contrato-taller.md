# Contrato de API — Operación del taller (v1)

Agenda por planta, lugares, revisión de tiempos y bandeja del técnico. Complementa `contrato-api.md`: formato de respuesta, autenticación y códigos son los mismos.

- Agenda: `{base_url}/api/v1/service-schedule`. Bandeja: `{base_url}/api/v1/service-tasks`. Todas las rutas con `AuthMiddleware`.
- Pantallas: `/srv_agenda` (calendario, sin programar, tramos por revisar y lugares) y `/srv_bandeja` (para celular).
- Fecha y hora: `AAAA-MM-DD HH:MM:SS`, en hora de México. La hora real la pone siempre el servidor.
- **503** `Falta habilitar la agenda del taller: srv_005`: faltan las tablas de esa migración (ver `habilitacion.md`). Queda en el log.

## Conceptos
- **Programación:** bloque planeado de una actividad, con técnico, lugar opcional, inicio y fin. Hay una vigente por actividad; las anteriores quedan en el historial.
- **Tramo:** tiempo real medido. Tipos: `trabajo`, `pausa` y `en_proceso` (secado, curado u otro).
- **Tiempo de la actividad:** de Iniciar a Terminar, con pausas y esperas.
- **Horas hombre:** solo los tramos `trabajo`. De ahí sale `horas_reales`, ya con correcciones y sumando los reprocesos.
- **Ciclo:** 1 más los rechazos de calidad de la OT.

## Reglas

Desde MVP4 3b, las actividades de proveedor quedan fuera de agenda, empalmes, bandeja y tramos. Su ejecución se registra en la OT con permiso SRV_ORDENES w.

MVP4 3a: la nueva asignación congela tarifa activa (422 si no hay salario). Cambiar de técnico con cualquier trabajo registrado devuelve 409, incluso en reproceso. Las reservas previas a autorizar generan empalmes; cancelar, no autorizar o reemplazar el alcance libera las reservas, conservando el historial. El detalle de OT muestra el estimado recalculado antes de autorización.

1. Programar es opcional. Se puede en `por_autorizar`, `autorizada` y `en_proceso`.
2. Técnicos elegibles: usuarios activos de la planta de la OT cuyo rol puede ver la bandeja (`SRV_BANDEJA` r).
3. El empalme es solo de técnico: avisa con 409 y se puede aceptar con motivo. Los lugares no tienen capacidad ni empalme.
4. Reprogramar y quitar exigen motivo (10 a 500 caracteres).
5. No se cambia al técnico de una actividad con trabajo registrado, aunque los tramos estén cerrados (409).
6. Un técnico tiene a lo más un tramo de trabajo abierto (409).
7. Un tramo no se edita: la corrección se guarda aparte, con valor anterior, nuevo, autor y motivo.
8. Nadie aprueba, cierra ni corrige sus propios tramos (403).
9. Un tramo de trabajo que rebasa el máximo de horas (10, o `SRV_TRAMO_MAX_HORAS`) queda `por_revisar`. Sigue sumando.
10. Una actividad con horas capturadas a mano se termina en Ejecución: no se inicia en la bandeja (409).
11. Con un adicional por autorizar no se inicia ni se reanuda; sí se pausa y se termina.
12. Tras un rechazo de calidad, las actividades técnicas vuelven a la bandeja hasta enviar otra vez a calidad. Se conservan los tiempos del ciclo anterior.

## Agenda: objetos
**Evento**
```json
{"idprogramacion":8,"idorden":12,"folio":"OT-2026-000012","vin":"VIN...","estatus":"autorizada","plantaid":1,
 "idactividad":3,"actividad":"Pintar fascia","origen":"original","ciclo":1,"terminada":false,
 "tecnicoid":12,"tecnico":"Luis Mora","idlugar":2,"lugar":"Cabina 1",
 "inicio":"2026-12-18 09:00:00","fin":"2026-12-18 13:00:00","fecha_compromiso":"2026-12-20","empalme_aceptado":false}
```
**Tramo por revisar**
```json
{"idtramo":5,"idorden":12,"folio":"OT-2026-000012","idactividad":3,"actividad":"Pintar fascia","ciclo":1,
 "tecnicoid":12,"tecnico":"Luis Mora","propio":false,"tipo":"trabajo","motivo":null,"motivo_detalle":null,
 "inicio":"2026-12-17 08:00:00","fin":"2026-12-17 20:00:00","inicio_original":"2026-12-17 08:00:00","fin_original":"2026-12-17 20:00:00",
 "abierto":false,"horas":12.0,"excede_maximo":true,"cerrado_por_otro":false,"revision":"por_revisar","observaciones":null}
```
`inicio` y `fin` son los vigentes, con correcciones; `*_original`, la marca del servidor. `propio`: el tramo es de quien consulta y no puede revisarlo.

**Lugar:** `{"idlugar":2,"plantaid":1,"nombre":"Cabina 1","activo":true}`

## Agenda: endpoints (15)
| # | Método | Ruta | Permiso | Entrada | Devuelve (`data`) |
| --- | --- | --- | --- | --- | --- |
| 1 | GET | `/` | `SRV_AGENDA` r | `desde`, `hasta` (AAAA-MM-DD, máximo 62 días), `tecnicoid`?, `idlugar`? | `{"eventos":[Evento],"incompleto"}` |
| 2 | GET | `/pending` | `SRV_AGENDA` r | — | `{"actividades":[...],"incompleto"}`: actividades programables sin reserva en el ciclo actual |
| 3 | GET | `/catalogs` | `SRV_AGENDA` r | `plantaid`? | `{"plantaid","tecnicos":[{"idusuario","nombre"}],"lugares":[{"idlugar","nombre"}]}` |
| 4 | GET | `/activities/{id}/history` | `SRV_AGENDA` r | — | `[Evento + vigente, motivos, autores y fechas]` |
| 5 | POST | `/` | `SRV_AGENDA` w | `{"idactividad","tecnicoid","idlugar"?,"inicio","fin"}` | 201 `{"programacion":Evento,"avisos":[]}` |
| 6 | PUT | `/{id}` | `SRV_AGENDA` u | Igual que #5, sin `idactividad` y con `motivo` | Igual que #5, con 200 |
| 7 | POST | `/{id}/remove` | `SRV_AGENDA` d | `{"motivo"}` | — |
| 8 | GET | `/segments/review` | `SRV_AGENDA` r | — | `[Tramo por revisar]`, incluidos los abiertos que ya rebasaron el máximo |
| 9 | POST | `/segments/{id}/approve` | `SRV_AGENDA` u | — | Tramo |
| 10 | POST | `/segments/{id}/close` | `SRV_AGENDA` u | `{"motivo"}` | Tramo. Cierra con la hora actual, queda `por_revisar` y la actividad pasa a pausa |
| 11 | POST | `/segments/{id}/correct` | `SRV_AGENDA` u | `{"inicio","fin","motivo"}` | Tramo |
| 12 | GET | `/places` | `SRV_CATALOGOS` r | `plantaid`? | `[Lugar]` |
| 13 | POST | `/places` | `SRV_CATALOGOS` w | `{"nombre","plantaid"?}` | 201 |
| 14 | PUT | `/places/{id}` | `SRV_CATALOGOS` u | `{"nombre"}` | Lugar |
| 15 | POST | `/places/{id}/status` | `SRV_CATALOGOS` d | `{"activo":false}` | Lugar |

- `incompleto`: hay más registros de los que se devuelven; conviene acortar el periodo.
- `avisos`: la programación se guardó, pero termina después de la fecha compromiso.
- **Empalme (#5 y #6):** 409 con `errors.empalmes: [{"idprogramacion","folio","inicio","fin"}]`. Para aceptarlo se reenvía lo mismo con `empalmes_aceptados` (los `idprogramacion`) y `motivo_empalme`. `folio` es `null` si quien programa no tiene acceso a esa OT.
- Corregir da 409 si el horario nuevo se cruza con otro trabajo del técnico, o si la OT está finalizada o cancelada.
- Los lugares se limitan a la planta del usuario, salvo alcance total. El nombre es único por planta.

## Bandeja: objeto Actividad
```json
{"idactividad":3,"actividad":"Pintar fascia","origen":"original","folio":"OT-2026-000012","vin":"VIN...","vin_modelo":"Tunland G7",
 "estatus":"en_proceso","ciclo":1,"reproceso":false,"programado_inicio":"2026-12-18 09:00:00","programado_fin":"2026-12-18 13:00:00",
 "lugar":"Cabina 1","atrasada":false,"estado":"trabajo","motivo":null,"motivo_detalle":null,"desde":"2026-12-18 09:04:10",
 "horas_estimadas":4.0,"horas_hombre":1.25,"horas_actividad":1.5,"acciones":["pausar","en_proceso","terminar"]}
```
- `estado`: `sin_iniciar`, `trabajo`, `pausa`, `en_proceso`, `terminada` o `manual` (con horas capturadas en Ejecución).
- `horas_hombre` y `horas_actividad` son del ciclo actual. Nunca se devuelven costos.
- El frontend solo muestra los botones de `acciones`.

## Bandeja: endpoints (6)
El técnico es siempre el usuario de la sesión. Una actividad ajena responde 404.

| # | Método | Ruta | Permiso | Entrada | Efecto |
| --- | --- | --- | --- | --- | --- |
| 1 | GET | `/` | `SRV_BANDEJA` r | — | `{"hoy":[],"proximas":[],"sin_fecha":[]}`. `hoy` incluye lo atrasado y lo ya iniciado |
| 2 | POST | `/{id}/start` | `SRV_BANDEJA` u | — | Abre un tramo `trabajo` |
| 3 | POST | `/{id}/pause` | `SRV_BANDEJA` u | `{"observaciones"?}` | Cierra el trabajo y abre `pausa` |
| 4 | POST | `/{id}/hold` | `SRV_BANDEJA` u | `{"motivo","motivo_detalle"?,"observaciones"?}` | Cierra el trabajo y abre `en_proceso`; el técnico queda libre |
| 5 | POST | `/{id}/resume` | `SRV_BANDEJA` u | `{"observaciones"?}` | Abre otro tramo `trabajo` |
| 6 | POST | `/{id}/finish` | `SRV_BANDEJA` u | `{"observaciones"?}` | Cierra el tramo abierto y marca el fin de la actividad |

- Las acciones 2 a 6 devuelven `{"actividad":Actividad,"avisos":[]}`. Avisos: trabajo fuera de lo programado y horas hombre mayores a lo estimado. No bloquean.
- `motivo`: `secado`, `curado` u `otro`; `otro` exige `motivo_detalle` (máximo 255). `observaciones`: máximo 500.
- Ninguna acepta horas. El avance no cambia el estatus de la OT: el coordinador la inicia y la envía a calidad.
