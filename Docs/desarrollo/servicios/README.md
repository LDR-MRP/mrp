# Módulo de Servicios — OT por VIN

Responsable: Cristian Leos · Requerimiento: "Órdenes de Servicio" v1.0 (10-dic-2026) · Estado: MVP1 a MVP3 integrados en `main`; rediseño visual en `feature/servicios-ui` (17-dic-2026)

Una Orden de Trabajo (OT) registra un servicio sobre un VIN (pintura, mecánica o cualquier tipo dado de alta en Catálogos): apertura, inspección inicial, presupuesto, autorización, ejecución en taller, trabajo adicional, calidad con PDI, cierre o cancelación.

## Decisiones vigentes
| ID | Decisión |
| --- | --- |
| D1 | El BPMN del requerimiento es la referencia del proceso |
| D2 | La OT nace con folio al registrar la solicitud, una vez validado el VIN |
| D3 | En el MVP el WMS solo se consulta (no se escribe estatus ni ubicación del VIN) |
| D4 | Se puede cancelar en cualquier estatus antes de Finalizada, con motivo obligatorio; se conservan consumos y costos |
| D5 | Recepción / Solicitante registra la inspección inicial |
| D6 | Calidad siempre libera antes del cierre, también después de cada retrabajo |
| D7 | Un solo tipo de servicio por OT. Desde el MVP2 los tipos salen del catálogo, no del código |
| D8 | Un VIN puede tener varias OT abiertas en paralelo |
| D9 | Trabajo adicional autorizado: se actualiza el alcance y sigue en taller. No autorizado: se termina el alcance original |
| D10 | MVP = una OT de punta a punta con lo mínimo por etapa |
| D11 | Patrón API v1 (como Compras) |
| D12 | Modelo de 6 tablas `srv_tra_` |
| D13 | El PDI de calidad se carga como evidencia ligada al dictamen; obligatorio para aprobar (por confirmar, P-09) |
| D14 | Folio `OT-{año}-{idorden 6 dígitos}` (formato final en P-04) |
| D15 | Backend de Servicios con prefijo `Srv_` en archivos y clases; nomenclatura vigente en `AGENTS.override.md` y equivalencias históricas en `bitacora.md`; se conserva `api/v1/service-orders` |
| D16 | Permisos provisionales del módulo sin modificar RoleEnum: el acceso se controla con los permisos r/w/u/d del módulo (SRV_ORDENES), con alcance por rol o planta, mientras se resuelve P-01. |
| D17 | La consulta al WMS para validar el VIN es de solo lectura (VIN en estado 2 o 3, datos del catálogo); supuesto aplicado para P-02. |
| D18 | Tipos, campos técnicos y checklist de calidad se configuran en pantalla, con permiso propio (`SRV_CATALOGOS`) |
| D19 | La OT congela su configuración al abrirse (`config_servicio`): los cambios de catálogo solo aplican a OT nuevas |
| D20 | Los campos técnicos se capturan por actividad, también en los adicionales |
| D21 | La foto de un reactivo se exige solo si sale `rechazado`; no se aprueba calidad con un reactivo rechazado |
| D22 | Se programa por actividad y es opcional. El lugar es opcional y sin capacidad; solo se avisa el empalme del técnico, que se puede aceptar con motivo |
| D23 | Técnicos: usuarios activos de la planta cuyo rol puede ver la bandeja (`SRV_BANDEJA` r) |
| D24 | El técnico registra avance con botones y el servidor pone la hora: no captura horas ni ve costos |
| D25 | Se miden dos tiempos: el de la actividad (con pausas y esperas) y las horas hombre (solo trabajo). `horas_reales` sale de las horas hombre |
| D26 | Un técnico tiene un solo trabajo abierto a la vez. Durante un secado o curado puede tomar otro |
| D27 | Un tramo no se edita: se corrige con motivo y se conserva la marca original. Lo revisa otra persona, nunca su técnico |
| D28 | Una actividad se mide con tramos o se captura a mano en Ejecución, no ambas |
| D29 | Al iniciar la OT, una actividad programada conserva el técnico de la agenda |
| D30 | Cancelar la OT cierra sus tramos abiertos |
| D31 | En un reproceso las actividades vuelven a la bandeja; los tiempos y la programación del ciclo anterior se conservan |
| D32 | En Ejecución, lo que no se captura no se envía: una actividad sin iniciar no exige inicio ni pasa a captura manual |
| D33 | **Revertida el 17-dic-2026, el mismo día.** Quitaba el checklist de la inspección inicial. Sigue vigente la sección 2.2 del requerimiento: checklist completo y al menos una foto |

## Reglas de negocio clave para el código
- No se inician trabajos sin autorización (RN-04): `start` solo desde `autorizada`.
- Costos estimados y reales separados (RN-06): estimado en el presupuesto, real en la ejecución; `total_real` se fija al cerrar.
- Evidencias obligatorias de condiciones iniciales (RN-07): la inspección inicial exige al menos una foto.
- No se cierra sin calidad (RN-08) y el rechazo regresa al taller en la misma OT (RN-09).
- La cancelación exige motivo (mínimo 10 caracteres) y queda en el historial.
- Todo cambio de estatus queda en `srv_tra_historial` y en `log_audit`.

## Interfaz
- Rediseño visual (17-dic-2026, rama `feature/servicios-ui`): solo presentación. No cambia el contrato de la API, los estatus ni las acciones, las rutas, los permisos ni la base de datos; no hay migraciones ni constantes nuevas.
- Estilos en `Assets/css/modulos/servicios/servicios.css`, cargado desde cada vista del módulo; los archivos compartidos de la plantilla no se tocan. Clases y colores en `guia-visual.md`.

## Tablas (scripts `srv_001_ddl.sql`, `srv_003_catalogos.sql` y `srv_005_agenda.sql` de `migrations/`)
| Tabla | Uso |
| --- | --- |
| `srv_tra_ordenes` | Cabecera: folio, VIN, tipo, estatus, planta, solicitante (`usuarioid`), responsable, totales |
| `srv_tra_actividades` | Alcance y ejecución; un adicional es una actividad con `origen='adicional'` y `estatus_autorizacion` |
| `srv_tra_materiales` | Cantidades y costos estimados y consumidos |
| `srv_tra_inspecciones` | Inicial y de calidad; `respuestas` en JSON; `intento` en calidad |
| `srv_tra_evidencias` | Fotos y archivos; `tipo_archivo` foto, pdi o documento; `idinspeccion` liga el PDI |
| `srv_tra_historial` | Línea de tiempo: acción, estatus anterior y nuevo, comentario |
| `srv_tra_actividad_campos` | Campos técnicos capturados por actividad, con copia de etiqueta y valor |
| `srv_cat_tipos_servicio` | Tipos de servicio |
| `srv_cat_campos` | Campos técnicos de cada tipo |
| `srv_cat_campo_opciones` | Opciones de los campos de tipo lista |
| `srv_cat_checklist` | Reactivos de calidad de cada tipo |
| `srv_cat_lugares` | Lugares del taller, por planta |
| `srv_tra_programacion` | Bloques planeados por actividad; vigente e históricos |
| `srv_tra_tramos` | Tiempo real: trabajo, pausa y en proceso |
| `srv_tra_tramo_correcciones` | Correcciones de tramos, con valor anterior y nuevo |

Convenciones: PK `id<entidad>` BIGINT, `estado` 0/1/2 sin borrado físico, `created_at/by`, `updated_at/by`, `utf8mb4_general_ci`. `created_by` también es quién inspecciona, sube o solicita.

## Fuera del MVP (incrementos)
I2 almacén de insumos · I3 WMS bidireccional · I4 operación del taller y correos · I5 autorización multinivel · I6 reportes · I7 clientes externos y cargos.

## Pendientes que afectan el código
P-01 roles reales (hoy provisionales en `RoleEnum`) · P-04 formato del folio · P-07 nombres oficiales de estatus · P-09 PDI obligatorio · P-13 zona horaria: las tablas del taller guardan hora de México y las demás, `created_at` en UTC · P-15 tarifa por hora: mientras no exista, el costo real de mano de obra se captura a mano.

Preguntas para Carlos (detalle en `habilitacion.md`): si staging se despliega automáticamente, quién corre las migraciones en cada ambiente y la zona horaria de MySQL y PHP en staging y producción.

## Documentos
- Habilitar en un ambiente: `habilitacion.md`
- API de las OT: `contrato-api.md` · API de catálogos y escenarios CAT: `contrato-catalogos.md` · API de agenda y bandeja: `contrato-taller.md`
- Estatus, acciones y permisos: `estados.md` · Pruebas: `guion-pruebas.md` · Estilos: `guia-visual.md`
- Arquitectura: https://claude.ai/artifact/7VfTfXU8tedvEAiWA84cT6
- Proceso y espejo técnico: https://miro.com/app/board/uXjVECgYCGk=/
- Plan y backlog: https://docs.google.com/spreadsheets/d/1FXr1YZjqiYfdjhZuW7_MFeXGCKxKR7qudnCKbdxYMAM/edit
