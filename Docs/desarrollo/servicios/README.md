# Módulo de Servicios — OT de pintura y mecánica por VIN

Responsable: Cristian Leos · Requerimiento: "Órdenes de Servicio" v1.0 (10-dic-2026) · Estado: MVP en desarrollo (14-dic-2026)

Una Orden de Trabajo (OT) registra un servicio de **pintura o mecánica** sobre un VIN: apertura, inspección inicial, presupuesto, autorización, ejecución en taller, trabajo adicional, calidad con PDI, cierre o cancelación.

## Decisiones vigentes
| ID | Decisión |
| --- | --- |
| D1 | El BPMN del requerimiento es la referencia del proceso |
| D2 | La OT nace con folio al registrar la solicitud, una vez validado el VIN |
| D3 | En el MVP el WMS solo se consulta (no se escribe estatus ni ubicación del VIN) |
| D4 | Se puede cancelar en cualquier estatus antes de Finalizada, con motivo obligatorio; se conservan consumos y costos |
| D5 | Recepción / Solicitante registra la inspección inicial |
| D6 | Calidad siempre libera antes del cierre, también después de cada retrabajo |
| D7 | Un solo tipo de servicio por OT: `pintura` o `mecanica` |
| D8 | Un VIN puede tener varias OT abiertas en paralelo |
| D9 | Trabajo adicional autorizado: se actualiza el alcance y sigue en taller. No autorizado: se termina el alcance original |
| D10 | MVP = una OT de punta a punta con lo mínimo por etapa |
| D11 | Patrón API v1 (como Compras) |
| D12 | Modelo de 6 tablas `srv_tra_` |
| D13 | El PDI de calidad se carga como evidencia ligada al dictamen; obligatorio para aprobar (por confirmar, P-09) |
| D14 | Folio `OT-{año}-{idorden 6 dígitos}` (formato final en P-04) |
| D15 | Backend de Servicios con prefijo `Srv_` en archivos y clases; nomenclatura vigente en `AGENTS.override.md` y equivalencias históricas en `bitacora.md`; se conserva `api/v1/service-orders` |

## Reglas de negocio clave para el código
- No se inician trabajos sin autorización (RN-04): `start` solo desde `autorizada`.
- Costos estimados y reales separados (RN-06): estimado en el presupuesto, real en la ejecución; `total_real` se fija al cerrar.
- Evidencias obligatorias de condiciones iniciales (RN-07): la inspección inicial exige al menos una foto.
- No se cierra sin calidad (RN-08) y el rechazo regresa al taller en la misma OT (RN-09).
- La cancelación exige motivo (mínimo 10 caracteres) y queda en el historial.
- Todo cambio de estatus queda en `srv_tra_historial` y en `log_audit`.

## Tablas (script `migrations/srv_001_ddl.sql`)
| Tabla | Uso |
| --- | --- |
| `srv_tra_ordenes` | Cabecera: folio, VIN, tipo, estatus, planta, solicitante (`usuarioid`), responsable, totales |
| `srv_tra_actividades` | Alcance y ejecución; un adicional es una actividad con `origen='adicional'` y `estatus_autorizacion` |
| `srv_tra_materiales` | Cantidades y costos estimados y consumidos |
| `srv_tra_inspecciones` | Inicial y de calidad; `respuestas` en JSON; `intento` en calidad |
| `srv_tra_evidencias` | Fotos y archivos; `tipo_archivo` foto, pdi o documento; `idinspeccion` liga el PDI |
| `srv_tra_historial` | Línea de tiempo: acción, estatus anterior y nuevo, comentario |

Convenciones: PK `id<entidad>` BIGINT, `estado` 0/1/2 sin borrado físico, `created_at/by`, `updated_at/by`, `utf8mb4_general_ci`. `created_by` también es quién inspecciona, sube o solicita.

## Fuera del MVP (incrementos)
I2 almacén de insumos · I3 WMS bidireccional · I4 operación del taller y correos · I5 autorización multinivel · I6 reportes · I7 clientes externos y cargos.

## Pendientes que afectan el código
P-01 roles reales (hoy provisionales en `RoleEnum`) · P-04 formato del folio · P-07 nombres oficiales de estatus · P-09 PDI obligatorio.

## Documentos
- Arquitectura: https://claude.ai/artifact/7VfTfXU8tedvEAiWA84cT6
- Proceso y espejo técnico: https://miro.com/app/board/uXjVECgYCGk=/
- Plan y backlog: https://docs.google.com/spreadsheets/d/1FXr1YZjqiYfdjhZuW7_MFeXGCKxKR7qudnCKbdxYMAM/edit
