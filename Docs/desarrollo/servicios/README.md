# Módulo de Servicios — OT por VIN

Responsable: Cristian Leos · Requerimiento: "Órdenes de Servicio" v1.0 (10-dic-2026) · Estado: MVP1 a MVP6 integrados en `main`; MVP8 (indicador de costo real) en curso en `feature/servicios-indicador-costo-real` (29-dic-2026)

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
| D21 | **Reemplazada por D36.** La foto de un reactivo se exigía solo si salía `rechazado` y el reactivo la pedía; sigue vigente que no se aprueba calidad con un reactivo rechazado |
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
| D34 | Cada tipo de servicio tiene dos checklists configurables en Catálogos, con la misma estructura (descripción, obligatorio, orden, estado): "Checklist de inspección inicial" y "Checklist de inspección final" (el de calidad). Máximo 15 reactivos activos en cada uno. Cambia la sección 2.2: los puntos de la inspección inicial los define cada tipo |
| D35 | La inspección inicial se responde OK o Con observación (`ok`, `con_observacion`), con comentario opcional |
| D36 | Toda respuesta negativa exige de 1 a 3 fotos de ese reactivo: Con observación en la inspección inicial y Rechazado en el dictamen, también en las OT de versión 1. Las fotos por reactivo solo se aceptan en respuestas negativas. Se quita la casilla "Pedir foto si se rechaza"; `requiere_foto` queda en la tabla sin uso. No se aprueba calidad con un reactivo rechazado. Reemplaza D21 |
| D37 | La OT congela `checklist_inicial` al abrirse (`config_servicio` versión 2). Las OT existentes no cambian: las de versión 1 siguen con los 9 puntos fijos, incluido combustible, y sin fotos por reactivo en la inspección |
| D38 | Un tipo está disponible solo con al menos un reactivo obligatorio activo en cada checklist. `srv_007` no carga reactivos iniciales: hay que configurarlos en cada tipo antes de abrir OT |
| D39 | Máximo 20 archivos y 100 MB por envío de inspección o dictamen (fotos generales, fotos por reactivo y PDI), y 10 MB por archivo. El navegador avisa antes de enviar, porque PHP descarta sin avisar lo que pase de `max_file_uploads` (20) o `post_max_size` (100M). Subir esos límites es un cambio de infraestructura aparte |
| D40 | Solo cambian los nombres visibles y la documentación. Los internos (`calidad`, `en_calidad`, claves y rutas de la API) se conservan; la etapa, la pestaña y los botones de la OT siguen diciendo "Calidad" |
| D41 | Materiales generales y solicitud de adicionales ocultos en pantalla (cambia la presentación de D9 y la sección 2.4); pendiente decidir si se retiran de la API y la base de datos en un cambio posterior. Los materiales se capturan en cada actividad; los generales que una OT ya tenga se ven en lectura con la nota "registro anterior", se reenvían sin cambios al guardar el alcance y conservan la captura de consumo en Ejecución, porque el cierre la exige. Los adicionales existentes se siguen mostrando, con autorizar y rechazar si están pendientes |
| D42 | Dictamen de calidad único: el botón "Dictamen de calidad" sustituye a "Aprobar calidad" y "Rechazar calidad", y el resultado se deriva del checklist de inspección final. "Pendiente" mientras falte un reactivo obligatorio (Guardar deshabilitado); "Rechazada" si algún reactivo, aunque sea opcional, está en Rechazado: pide de 1 a 3 fotos de cada uno y oculta el PDI; "Aprobada" si no hay rechazados: pide el PDI. Las fotos generales siguen en ambos casos y lo oculto no se envía. Observaciones opcionales en ambos resultados y sin mínimo de caracteres. La API responde 422 si `resultado` no coincide con las respuestas. Sin checklist de calidad se conserva el 409 y el aviso actual |
| D43 | Tipografía más legible en todo el módulo, sin cambiar fuente (Poppins), colores, padding ni alto de botones: cuerpo, tablas, pestañas, tarjetas laterales y modales de 13 a 14px; texto secundario y avance de estatus +1px con tope de 13px; etiquetas en mayúsculas de 11 a 12px. Botones, chips, eventos del calendario, valores de indicador y títulos sin cambio; la tabla de Costos del detalle queda en 13px porque a 1366px la columna lateral parte los montos. Se aplica con las variables `--srv-fs-base`, `--srv-fs-sm` y `--srv-fs-xs` de `.srv-modulo`, solo en `servicios.css` |
| D44 | Solo texto de la interfaz: "Tramos por revisar" se muestra como "Tiempos por validar" (KPI del detalle y pestaña de la agenda), "Revisar en la agenda" como "Validar en la agenda", y el estado y motivo por omisión `por_revisar` como "Por validar". Internamente sigue siendo "tramo por revisar": no cambian campos de la API, columnas, enums, claves JSON, ids ni `SRV_TRAMO_MAX_HORAS`. La bandeja no muestra la revisión |
| D45 | Los ejecutores externos se seleccionan del maestro de proveedores MRP conforme a la elegibilidad por planta de D82. Los proveedores ejecutan actividades y cobran a LDR. Clientes externos fuera del alcance. |
| D46 | Sin catálogo de conceptos de cargo. Todo cargo extra se representa mediante una actividad de proveedor. El proveedor no registra tramos ni horas hombre. Un usuario con permiso w marca inicio y fin (P-20). Costo estimado de cotización y costo real de factura, ambas como evidencia |
| D47 | Una actividad tiene un único tipo de ejecutor, técnico o proveedor MRP. Se conserva un técnico por actividad; el alcance original permite proveedor pendiente únicamente en inspeccionada. |
| D48 | Salario neto por técnico mensual, quincenal o semanal, horas configurables por periodo (P-18: 208, 96 y 48 respectivamente), tarifa por hora calculada al guardar, sin vigencia, con historial auditable. La tarifa se congela al asignar el técnico. El diseño admite cargas sociales futuras. Costos de OT en tres renglones: mano de obra interna, servicios externos y materiales |
| D52 | Importes nuevos DECIMAL(14,2) y tarifas DECIMAL(14,4), igual que el esquema actual |
| D53 | La identidad fiscal y la política de RFC pertenecen al maestro MRP. Los RFC genéricos XAXX010101000 y XEXX010101000 pueden repetirse. Servicios identifica proveedores por ID MRP unsigned como texto. |
| D54 | Al versionar alcance en inspeccionada se vinculan cotizaciones y facturas vigentes exclusivamente si se conserva el mismo ID MRP seleccionado; se mantienen los vínculos históricos. Otro proveedor requiere cotización propia. Después de autorizar, cualquier sustitución se tramita mediante adicional o reproceso existente. |
| D55 | Permiso independiente SRV_TARIFAS, habilitado mediante srv_009_modulo_tarifas.sql. Cristian define la constante en Config. Los proveedores se seleccionan conforme a la planta de la OT o almacén. |
| D56 | Bloquear nuevas asignaciones de técnicos sin salario configurado con mensaje claro. Las OT abiertas existentes conservan sus asignaciones, tiempos y costos; si fueron asignadas sin tarifa congelada se conserva su captura manual según P-15 |
| D57 | Cambiar horas por periodo recalcula las tarifas actuales con historial en la misma transacción. Mostrar cuántos técnicos se afectan antes de confirmar. Las tarifas congeladas se conservan |
| D58 | Bloquear reasignación de técnico después de registrar trabajo |
| D59 | Enviar el alcance original exige técnico asignado en actividades internas; enviar y autorizar exige proveedor elegible, cotización vigente e importe positivo en externas. El adicional exige técnico asignado o proveedor elegible al solicitar y cotización con importe al autorizar el externo. Factura obligatoria para cerrar. Se permite enviar a Calidad sin factura. |
| D60 | Al guardar alcance o solicitar adicional con técnico, costo estimado = horas estimadas × tarifa vigente congelada; se recalcula al editar horas o técnico antes de autorizar. El alcance admite técnico pendiente, el envío exige asignación. Si se reasigna después, conservar el estimado autorizado. El costo real de nuevas asignaciones usa horas reales × tarifa congelada |
| D61 | Al autorizar una actividad externa se congelan razón social (255 caracteres) y RFC (13 caracteres) del maestro MRP. La pérdida posterior de elegibilidad permite continuar la actividad autorizada. |
| D62 | SRV_ORDENES r permite consultar el total de mano de obra interna por OT; el desglose interno por actividad, salarios e historial requieren SRV_TARIFAS r. Mantener D24 para técnicos |
| D63 | Reproceso de proveedor con cobro extra se registra como nueva actividad autorizada |
| D64 | srv_008 amplía actividades y evidencias y crea tres tablas de periodos, tarifas e historial salarial. Las actividades anteriores quedan como tecnico sin recálculo retroactivo. config_servicio conserva su versión; materiales siguen asociados a OT y opcionalmente a actividad para MVP6. |
| D65 | Tarifas con BCMath y redondeo half-up a 4 decimales, costo de actividad a 2 al final. Baja y reactivación de tarifa con historial, ID de ruta = tecnicoid. Servicios consulta proveedores del MRP en solo lectura. |
| D66 | Agenda desde por_autorizar. Al cancelar, rechazar la autorización o versionar el alcance se liberan las reservas afectadas con baja lógica y auditoría. Reasignar antes de autorizar recalcula estimado y total de OT; luego se conserva el presupuesto autorizado. |
| D67 | Se admite registrar importe y evidencia de factura de proveedor en en_calidad y liberada, con auditoría y sin transición de estatus (implementación en 3b). |
| D68 | Se restablece en pantalla la solicitud y autorización de adicionales; D41 sigue vigente para materiales generales. |
| D69 | MVP6: planta inmutable en almacenes y centros de consumo; responsable de almacén con usuario existente y activo (`usuarios.status = 1`). La baja de almacén o insumo requiere saldo cero; la unidad base de un insumo solo cambia sin movimientos, conversiones ni niveles registrados. Los motivos permiten alta, baja y reactivación sin edición. |
| D70 | Todo material sale del almacén con documento. Reemplaza D41 para materiales generales: todo insumo existe en el catálogo y se descuenta del almacén. Las OT anteriores al almacén quedan marcadas como históricas y conservan su captura manual. |
| D71 | Vale con encabezado y líneas, folio e inmutabilidad. Folio consecutivo sin huecos por planta y serie. Los movimientos se corrigen con reverso exacto (si no hay posteriores) o ajuste de corrección de captura. Motivo obligatorio en ajustes y devoluciones a proveedor. Compra y devolución guardan el ID MRP y congelan razón social al emitir. El reverso conserva ambos datos del original. |
| D72 | 10 tipos de movimiento. Entradas: inventario inicial, compra, devolución de OT, ajuste positivo y traspaso. Salidas: a OT, a centro de consumo (sin OT), devolución a proveedor, ajuste negativo y traspaso. Motivos por catálogo según la dirección del movimiento. |
| D73 | Conversiones de unidades por insumo. Se captura en unidad alterna y todo se guarda en la unidad base; el factor se congela en la línea; si la base no admite decimales, la cantidad convertida debe ser entera. |
| D74 | Almacén y estados de la OT. Salidas en autorizada, en_proceso y adicional_por_autorizar; devoluciones también en en_calidad, liberada y cancelada, al costo de su salida; sin reversa automática al cancelar; cierre con consumo registrado o confirmación de consumo cero; consumo real por OT + insumo. |
| D75 | Costeo y alerta de variación. Existencia por almacén con cantidad y valor total (promedio = valor ÷ cantidad); la salida que deja cero se lleva el valor restante; devolución a proveedor al promedio actual. % general de variación en srv_cat_parametros (10 %, P-19); la alerta no bloquea, pide confirmación y queda marcada. |
| D76 | API de almacén: las seis rutas de status usan POST con permiso d, como Catálogos y Tarifas. Las altas POST requieren w. |
| D77 | Las OT históricas (materiales_historicos = 1) no admiten salidas ni devoluciones del almacén y conservan su captura manual de materiales. |
| D78 | Los vales de OT no se revierten. Una salida equivocada se corrige con una devolución de OT. Las devoluciones parciales usan half-up al costo de la salida, limitadas al importe pendiente; la devolución total pendiente toma el importe restante exacto. |
| D79 | Los selectores de responsable y receptor de almacén consultan usuarios activos por nombre con SRV_ALMACEN r, mínimo dos caracteres y máximo 20 resultados de ID y nombre. Planta reutiliza el catálogo del MRP. |
| D80 | El estimado de OT consulta insumos activos por clave o descripción con SRV_ORDENES r, mínimo dos caracteres y máximo 20 resultados de ID, clave, descripción y unidad base. Con ID de OT, consulta su planta y agrega promedio ponderado y existencia positiva; se valida canView. Editar el estimado no exige permiso de almacén. Registrar salidas y devoluciones exige SRV_ALMACEN w. |
| D81 | El acceso a almacén reutiliza `Srv_permisosService::scopeFilters()` y los alcances de `RoleEnum`. `total` = todas las plantas (filtros `[]`), `planta` y `propio` = planta del usuario autenticado. Los vales con OT exigen además `canView` de la OT. Almacenes, centros, vales, existencias, kárdex y salidas de OT se filtran por planta. Detalle, existencias o kárdex de almacén ajeno devuelven 404. Los listados filtran filas y totales. Escrituras y reintentos UUID ajenos devuelven 403 sin datos. La planta inmutable de almacenes y centros se valida antes de la transacción. En una escritura, el alcance de la OT se valida después de su `FOR UPDATE` y un rechazo revierte la transacción. El reintento UUID comprueba el alcance del vale existente mediante lectura. Se conserva OT → folio → catálogos con bloqueo compartido (`LOCK IN SHARE MODE`, compatible con MariaDB y MySQL 8) → existencias `FOR UPDATE`. Insumos, unidades, conversiones, motivos y parámetro son globales. La elegibilidad del proveedor de un nuevo vale se valida dentro de la transacción según la planta del almacén. Los reversos y reintentos UUID autorizados conservan la identidad original aunque el proveedor pierda elegibilidad. |
| D82 | Proveedores internos y externos del maestro MRP mediante un modelo propio de solo lectura, con onboarding aprobado, estatus operativo activo, sin baja lógica y asignados a la planta de la OT o almacén. Se retiran los catálogos propios de proveedores y tipos. Búsqueda de 2 a 100 caracteres, máximo 20 resultados y 10 frecuentes elegibles usados en actividades vigentes (`estado != 0`) o vales de la planta. El detalle muestra el contacto vigente (`deleted_at IS NULL`) de menor `id_contacto` y el domicilio principal vigente (`es_principal = 1`, `deleted_at IS NULL`) de menor `id_direccion`. Si falta alguno, devuelve nulo. El alcance original admite proveedor pendiente solo en inspeccionada; envío y autorización exigen proveedor elegible y cotización. Sin proveedor se rechaza la carga de cotización o factura (422). El adicional exige proveedor elegible al solicitar, y cotización y elegibilidad al autorizar. Se congelan razón social y RFC al autorizar; las actividades autorizadas pueden continuar si el proveedor pierde elegibilidad. La sustitución posterior se realiza mediante adicional o reproceso existente. Los vales de compra y devolución guardan ID MRP y razón social congelada. Las consultas requieren permisos y alcance propios de Servicios. Variante A: srv_008 y srv_010 actualizados para instalación limpia; reconstrucción exclusivamente local previa al despliegue. |
| D83 | Alcance y adicionales calculan mano de obra del técnico en el servidor mediante D60. El importe externo se registra junto al archivo de cotización, mayor que cero, en costo_estimado de la actividad y se conserva al versionar con la misma cotización. Materiales de almacén se calculan con promedio de planta al guardar; sin existencias el costo es cero con aviso visual. Los costos automáticos enviados por el cliente devuelven 422. Materiales históricos conservan D77. |
| D84 | La OT autorizada pasa a en proceso con el primer inicio efectivo de una actividad técnica en Bandeja o externa en Ejecución. La transición y el inicio comparten el bloqueo y transacción de OT, con historial y auditoría únicos. Se conserva la asignación de Alcance/Agenda y la tarifa D60; en el primer arranque se completa la tarifa faltante de técnicos históricos sin alterar el estimado autorizado (409 sin tarifa vigente). |
| D85 | El alcance autorizado es la solicitud de materiales. Almacén opera salidas y devoluciones desde Por surtir (vista de OT autorizadas/en_proceso, vista de adicional por autorizar con alcance ya aprobado y Por devolver conforme a D74). Pendiente por OT e insumo = estimado autorizado − entregado + devuelto. El máximo acumulado es estimado × (1 + variación/100); usa porcentaje del insumo, subsidiariamente parámetro global SRV_ALMACEN_VARIACION_PCT, cero si falta ambos. Surtir más del pendiente exige comentario y superar el máximo devuelve 422. Operación con OT bloqueada, permisos D81, UUID y devolución al origen D78. La OT presenta consumo de lectura y enlace a Almacén con permiso de consulta. |
| D86 | Bandeja presenta el último rechazo de calidad solo para una actividad propia en reproceso vigente: intento, puntos rechazados, observaciones, autor, fecha y evidencias. La descarga por SRV_BANDEJA r se limita a evidencias vinculadas al último dictamen rechazado de esa OT mientras conserve una actividad propia en reproceso; demás evidencias requieren SRV_ORDENES r y alcance correspondiente. Fuera de alcance, 404. |
| D87 | Captura manual en Ejecución con SRV_ORDENES w y alcance D81. Inicio y fin locales, posteriores a la autorización, fin no futuro y motivo obligatorio para técnico, opcional para proveedor (máximo 400 caracteres). El técnico recibe un tramo cerrado de trabajo en el ciclo vigente, con tarifa congelada y costo real automático; la actividad sale de Bandeja. El proveedor conserva sus fechas sin generar tramos. El primer inicio usa D84. Bloqueo OT → tarifa vigente del técnico → tramos; sin tarifa vigente, tramo abierto, actividad terminada o traslape del técnico dan 409. Auditoría con autor, intervalo y motivo. |
| D88 | Servicios reserva IDs fijos en todos los ambientes. Una colisión de ID o título en cualquiera de las siete reservas bloquea todas las altas de módulos. Los permisos se asignan exclusivamente desde Roles, también en local. |
| D89 | **Aprobada el 30-dic-2026.** Horas extra por tramo de trabajo en MVP8-03. El técnico marca y revisa sus tiempos en Bandeja. El coordinador resuelve por actividad o registra extras aprobadas al corregir o agregar tramos ajenos de su planta. Se congela `SRV_HE_FACTOR` al aprobar. Pendientes y rechazadas se cobran a tarifa normal. Los pendientes impiden cerrar la OT. [Contrato de horas extra](horas-extra.md) |
| D90 | MVP8 con un solo indicador, **costo real**, en lugar de los 7 reportes del requerimiento: periodo de análisis, rubros combinables y exportación a Excel. Diseño extensible para agregar indicadores. Los demás reportes quedan en MVP8-05 |
| D91 | Reglas del indicador de costo real: periodo por fecha de cierre o cancelación (cada OT cuenta una vez con su costo completo; abiertas fuera); canceladas incluidas por defecto con marca y filtro; históricas (D77) con marca; tres rubros combinables (materiales, mano de obra interna, servicios externos) con total igual a la suma de lo elegido; mano de obra solo con `SRV_TARIFAS` r (403 si se pide sin permiso); el indicador y Excel son más estrictos que D62, que permite consultar el total de mano de obra en el detalle de la OT con `SRV_ORDENES` r; acceso con `SRV_ORDENES` r y alcance D81; Excel de máximo 12 meses con detalle por OT y resumen por tipo y modelo; modelo vacío = "Sin modelo". Reutiliza `Srv_costosService::calculate()` por lote. Especificación en [indicador-costo-real.md](indicador-costo-real.md) |
| D92 | Indicadores exclusivos de gerencia. La pantalla, las tres rutas de costo real y el Excel exigen `SRV_ORDENES r` y `SRV_TARIFAS r` para cualquier combinación de rubros. Si falta uno, se responde 403. El menú usa `SRV_TARIFAS r` porque `data-permiso` admite alternativas. El servidor verifica ambos. Esta regla sustituye el acceso parcial de D91 y conserva D62 para el detalle de la OT. |

Después de migrar, define en `Config/Config.php` `SRV_SERVICIOS = 208`, `SRV_ORDENES = 209`, `SRV_CATALOGOS = 210`, `SRV_AGENDA = 211`, `SRV_BANDEJA = 212`, `SRV_TARIFAS = 213`, `SRV_ALMACEN = 214`. Ejecuta [la verificación de habilitación](habilitacion.md#verificación-antes-de-otorgar-permisos) y asigna permisos desde Roles solo si todo está en OK. Ante `CONFLICTO` o `FALLA`, detén la habilitación y revisa el caso con Carlos.

### MVP4 y D82 — ejecución externa y tarifas

- Tarifas: habilitación separada de SRV_TARIFAS en srv_009 y recálculo con historial. Los proveedores se consultan del maestro MRP según D82.
- Bloque 3 (alcance, ejecución y costos): aplicar D54 en la transacción que versiona el alcance. Crear registros de evidencia asociados a la actividad nueva con los documentos vigentes, manteniendo los registros de la versión anterior. Si comparten el archivo privado, protegerlo mientras existan referencias históricas o vigentes. Validar pertenencia a la OT y permiso de descarga. Congelar identidad del proveedor al autorizar y tarifa al asignar en agenda e inicio; separar ejecución externa de los tramos y presentar los tres conceptos de costo.
- Bloque 4 (pantallas y pruebas): probar versionado con cotización y factura, conservación de vínculos anteriores, múltiples versiones, vigencia, descarga y rollback transaccional fallido. Probar RFC genéricos repetidos por ID MRP, elegibilidad por planta, permisos salariales, congelamiento, recálculo, asignación antes/después de autorización, cotización/factura, reprocesos y regresión de OT anteriores.

## MVP6 — almacén de insumos de servicio

### Alcance funcional

- Menú Almacén (`/srv_inventario`), con Existencias, Vales, Kárdex y Configuración. Catálogos de almacenes por planta, insumos, unidades base y alternas con conversiones, niveles, centros de consumo, motivos y porcentaje de variación.
- Siete tipos de vale desde Almacén: inventario inicial, compra, ajuste positivo, ajuste negativo, traspaso, salida a centro de consumo y devolución a proveedor. Desde la OT se registran salida a OT y devolución de OT. Un traspaso genera dos afectaciones de existencias (salida y entrada), por lo que el kárdex distingue los diez tipos de movimiento de D72.
- Cada vale conserva folio (`E`, `S`, `A`, `T` o `R` seguido del consecutivo de seis dígitos), UUID de operación, encabezado y líneas inmutables. Consecutivo sin huecos por planta y serie. Existencias, folio, afectaciones y auditoría se registran en una transacción. Reintentar el mismo UUID devuelve el vale registrado.
- Existencias por almacén e insumo en unidad base, cantidad y valor total. Promedio ponderado = valor / cantidad, con cantidad a cuatro decimales, costo unitario a cuatro e importe a dos. La captura alterna congela el factor usado; si una salida agota la existencia, se lleva el valor exacto restante. El aviso de variación compara el promedio resultante con el anterior, usando el umbral del insumo o el general (10 % inicial, P-19), y conserva la confirmación.
- Reversos exactos de vales sin OT con motivo obligatorio y sin movimientos posteriores de los pares almacén/insumo afectados. Si hay movimientos posteriores, la corrección procede mediante el ajuste pertinente. Los vales de OT se corrigen por devolución vinculada a su línea de origen, con tope de cantidad e importe y costo original (D78).
- OT nuevas (`materiales_historicos=0`): alcance y adicionales seleccionan insumos activos y unidad base. El costo unitario vacío se propone con el promedio ponderado de la planta y puede sustituirse por un costo estimado explícito. Ejecución muestra consumo neto de almacén por insumo, estimado vigente (incluidos adicionales autorizados), real y desviación; el costo real de materiales se deriva de los vales. Al cierre sin cantidad neta consumida se requiere `confirmar_consumo_cero=true` y se guarda usuario y fecha.
- OT existentes al habilitar almacén (`materiales_historicos=1`): conservan captura, costos y cierre manuales. Cancelar una OT nueva conserva sus movimientos y permite devolución; no genera reversos automáticos. Las reglas de ejecución técnica y externa de MVP4 siguen vigentes.

### Permisos y estatus

| Permiso | Operación |
| --- | --- |
| `SRV_SERVICIOS r` | Menú Servicios |
| `SRV_ALMACEN r` | Pantalla y consultas de almacén, catálogos, receptores, vales, existencias, kárdex y bandeja Por surtir/Por devolver |
| `SRV_ALMACEN w` | Altas de catálogos y conversiones, registro de vales, salidas y devoluciones de OT |
| `SRV_ALMACEN u` | Edición de catálogos que la admiten, niveles, conversiones, parámetro de variación y reversos permitidos |
| `SRV_ALMACEN d` | Baja lógica y reactivación de catálogos y conversiones |
| `SRV_ORDENES r` | Detalle, selector de insumos activos y consulta de consumo de la OT dentro de su alcance |
| `SRV_ORDENES w/u/d` | Operación, autorización/cierre y cancelación según el flujo vigente |

Las salidas de OT se admiten en `autorizada`, `en_proceso` y `adicional_por_autorizar`. Las devoluciones también en `en_calidad`, `liberada` y `cancelada`. El almacén es de la planta de la OT y el receptor de una salida es un usuario activo. El backend vuelve a validar estatus, permisos y saldo autorizado acumulado bajo el bloqueo de OT al registrar el vale (D85). La tolerancia es de insumo o global, no de planta. La consulta de insumos del estimado funciona con `SRV_ORDENES r` sin acceso a almacén (D80).

### Tablas y habilitación

| Tabla (`srv_010_almacen_servicio.sql`) | Uso |
| --- | --- |
| `srv_cat_almacenes` | Almacenes por planta, clave y responsable activo |
| `srv_cat_unidades` | Unidades y precisión de captura |
| `srv_cat_insumos` | Catálogo de insumos, unidad base y umbral de variación opcional |
| `srv_cat_insumo_conversiones` | Factor de unidad alterna a base por insumo |
| `srv_cat_niveles_inventario` | Mínimo, punto de reorden y máximo por almacén e insumo |
| `srv_cat_centros_consumo` | Destinos de consumo sin OT por planta |
| `srv_cat_motivos_movimiento` | Motivos por tipo y requisito de texto |
| `srv_cat_parametros` | `SRV_ALMACEN_VARIACION_PCT` (10 % inicial) |
| `srv_tra_existencias` | Cantidad y valor total vigente por almacén e insumo |
| `srv_tra_alm_folios` | Consecutivos por planta y serie |
| `srv_tra_alm_documentos` | Encabezados de vales, UUID, destino, OT, ID MRP y razón social congelada en compra/devolución a proveedor, y referencia de reverso |
| `srv_tra_alm_lineas` | Afectaciones inmutables, unidad de captura, factor, costo, importe, saldo resultante y línea de origen |
| `srv_tra_materiales` (ampliada) | `idinsumo` para el estimado de OT con almacén |
| `srv_tra_ordenes` (ampliada) | `materiales_historicos`, `consumo_cero_por` y `consumo_cero_fecha` |

`srv_011_modulo_almacen.sql` habilita el módulo 214 `SRV_ALMACEN` con el título reservado. Los permisos se asignan desde Roles. Las decisiones de Almacén incluyen D69–D81 y D85 de la tabla anterior. Ver [habilitación](habilitacion.md) para las migraciones y carga inicial, [contrato API](contrato-api.md) para rutas y respuestas, [guion de pruebas](guion-pruebas.md) para aceptación y [guía visual](guia-visual.md) para las pantallas.

## MVP8 — indicador de costo real y horas extra

- Primer indicador del módulo (D90, D91 y D92). Muestra el costo real de las OT terminadas en un periodo, con rubros combinables, agrupación por OT, tipo de servicio y modelo, y exportación a Excel.
- Especificación completa, escenarios de aceptación y fuera de alcance en [indicador-costo-real.md](indicador-costo-real.md).
- MVP8-03 incorpora `srv_012` y el factor inicial 2.00. El costo real de la actividad incluye los extras aprobados. Costos y Excel muestran el importe completo con permiso de lectura de Tarifas. El indicador conserva los tres rubros.
- SQL compatible con MariaDB 12.3 (servidores) y MySQL 8 (local). No usar `FOR SHARE` ni sintaxis exclusiva de MySQL 8.

## Reglas de negocio clave para el código
- No se inician trabajos sin autorización (RN-04): D84 inicia por la primera actividad efectiva desde `autorizada`.
- Costos estimados y reales separados (RN-06): estimado en el presupuesto, real en la ejecución; `total_real` se fija al cerrar.
- Evidencias obligatorias de condiciones iniciales (RN-07): la inspección inicial exige al menos una foto en total (generales o por reactivo) y de 1 a 3 por reactivo Con observación (D36).
- No se cierra sin calidad (RN-08) y el rechazo regresa al taller en la misma OT (RN-09).
- La cancelación exige motivo (mínimo 10 caracteres) y queda en el historial.
- Todo cambio de estatus queda en `srv_tra_historial` y en `log_audit`.

## Interfaz
- Rediseño visual (17-dic-2026, rama `feature/servicios-ui`): solo presentación. No cambia el contrato de la API, los estatus ni las acciones, las rutas, los permisos ni la base de datos; no hay migraciones ni constantes nuevas.
- Estilos en `Assets/css/modulos/servicios/servicios.css`, cargado desde cada vista del módulo; los archivos compartidos de la plantilla no se tocan. Clases y colores en `guia-visual.md`.

## Tablas (scripts `srv_001_ddl.sql`, `srv_003_catalogos.sql`, `srv_005_agenda.sql`, `srv_007_checklist_inicial.sql` y `srv_008_proveedores_tarifas.sql` de `migrations/`)
| Tabla | Uso |
| --- | --- |
| `srv_tra_ordenes` | Cabecera: folio, VIN, tipo, estatus, planta, solicitante (`usuarioid`), responsable, totales |
| `srv_tra_actividades` | Alcance y ejecución; un adicional es una actividad con `origen='adicional'` y `estatus_autorizacion`; ejecutor, ID lógico de proveedor MRP, identidad fiscal congelada y tarifa congelada (MVP4/D82) |
| `srv_tra_materiales` | Cantidades y costos estimados; captura de consumo manual en OT históricas, vínculo a insumo en OT con almacén |
| `srv_tra_inspecciones` | Inicial y de calidad; `respuestas` en JSON; `intento` en calidad |
| `srv_tra_evidencias` | Fotos y archivos; `tipo_archivo` foto, pdi o documento; `idinspeccion` liga el PDI y las fotos a su inspección, y `reactivo_clave` a su reactivo; `idactividad` y `tipo_documento` identifican cotizaciones y facturas |
| `srv_tra_historial` | Línea de tiempo: acción, estatus anterior y nuevo, comentario |
| `srv_tra_actividad_campos` | Campos técnicos capturados por actividad, con copia de etiqueta y valor |
| `srv_cat_tipos_servicio` | Tipos de servicio |
| `srv_cat_campos` | Campos técnicos de cada tipo |
| `srv_cat_campo_opciones` | Opciones de los campos de tipo lista |
| `srv_cat_checklist` | Reactivos de los dos checklists de cada tipo; `checklist`: `inicial` o `calidad` (inspección final) |
| `srv_cat_lugares` | Lugares del taller, por planta |
| `srv_tra_programacion` | Bloques planeados por actividad; vigente e históricos |
| `srv_tra_tramos` | Tiempo real: trabajo, pausa y en proceso |
| `srv_tra_tramo_correcciones` | Correcciones de tramos, con valor anterior y nuevo |

| `srv_cat_periodos_salario` | Horas por periodo salarial |
| `srv_cat_tarifas_tecnico` | Salario neto y tarifa actual por técnico |
| `srv_tra_tarifas_historial` | Versiones salariales inmutables |

Convenciones: PK `id<entidad>` BIGINT, `estado` 0/1/2 sin borrado físico, `created_at/by`, `updated_at/by`, `utf8mb4_general_ci`. `created_by` también es quién inspecciona, sube o solicita.

## Fuera del MVP (incrementos)
I3 WMS bidireccional · I4 operación del taller y correos · I5 autorización multinivel · I6 reportes (el indicador de costo real se incorpora en MVP8, D90; los demás reportes del requerimiento quedan en MVP8-05) · I7 clientes externos. Los cargos extra de proveedor se incorporan en MVP4 (D46) y el almacén de insumos I2 en MVP6.

## Pendientes que afectan el código
P-01 roles reales (hoy provisionales en `RoleEnum`) · P-04 formato del folio · P-07 nombres oficiales de estatus · P-09 PDI obligatorio · P-13 zona horaria: las tablas del taller guardan hora de México y las demás, `created_at` en UTC · P-15 tarifa por hora: captura manual para actividades previamente asignadas sin tarifa congelada; nuevas asignaciones según D48 y D56 · P-18 horas por periodo salarial inicialmente 48 semanal, 96 quincenal, 208 mensual · P-20 inicio y fin externos con SRV_ORDENES w.

Preguntas para Carlos (detalle en `habilitacion.md`): si staging se despliega automáticamente, quién corre las migraciones en cada ambiente y la zona horaria de MySQL y PHP en staging y producción.

## Documentos
- Habilitar en un ambiente: `habilitacion.md`
- API de las OT: `contrato-api.md` · API de catálogos y escenarios CAT: `contrato-catalogos.md` · API de agenda y bandeja: `contrato-taller.md`
- Estatus, acciones y permisos: `estados.md` · Pruebas: `guion-pruebas.md` · Estilos: `guia-visual.md`
- Indicador de costo real (MVP8): `indicador-costo-real.md`
- Horas extra (MVP8-03, D89) en [horas-extra.md](horas-extra.md).
- Arquitectura: https://claude.ai/artifact/7VfTfXU8tedvEAiWA84cT6
- Proceso y espejo técnico: https://miro.com/app/board/uXjVECgYCGk=/
- Plan y backlog: https://docs.google.com/spreadsheets/d/1RyaqpjLuZeyislrNpRuErPspwfCB0T2fCqeVFB1gyhQ/edit (v3; la v2 quedó superada)
