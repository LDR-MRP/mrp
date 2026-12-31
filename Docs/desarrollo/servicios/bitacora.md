# Bitácora de sesiones — Módulo de Servicios

Cada sesión de agente agrega una entrada **al inicio** de esta lista, en máximo 8 líneas:
- Fecha y hora · sesión (A backend o B frontend) · tareas (IDs del backlog)
- Archivos creados o modificados
- Cómo se verificó (`php -l`, curl, pantalla)
- Pendientes o dudas para la siguiente sesión

---

## 2026-12-26 22:20 (America/Mexico_City) · A · D88 · Altas sin permisos automáticos
- Migraciones 002, 004, 006, 009 y 011 en SQL plano. Una colisión en cualquier reserva bloquea las cinco altas.
- README.md y habilitacion.md indican asignación exclusiva desde Roles y revisión con Carlos ante CONFLICTO o FALLA.
- MySQL 8 temporal con datos sintéticos. Las cinco migraciones bloquearon las colisiones en 208, 214 y por título. Cero permisos nuevos y dos reaplicaciones idénticas.
- Verificador intacto. PHP lint, 12 suites y git diff --check sin fallos. Pendiente habilitación por ambiente.

## 2026-12-26 20:54 (America/Mexico_City) · A · D88 · Habilitación de Servicios
- Migraciones 002, 004, 006, 009 y 011 con reservas 208–214, validación previa y permisos por nombre exacto.
- Nuevo tests/servicios/verificar_habilitacion.php. Actualizados README.md y habilitacion.md.
- MySQL 8 temporal con datos sintéticos. Cinco rechazos por ID y cinco por título, rol 81 ajeno sin permisos y doble reaplicación idéntica.
- PHP lint y 12 suites autónomas sin fallos. Pendiente configurar constantes y verificar en el servidor.

## 2026-12-26 00:34 (America/Mexico_City) · A · D82 · Manejo de errores de proveedores MRP
- Srv_proveedorMrpService.php separa validación 422, negocio 400–409 y errores técnicos 500 con registro. Consultas intactas.
- test_proveedores_mrp.php cubre los tres caminos y la prioridad de errores técnicos con código 409.
- Verificación: 138 comprobaciones, cero fallos, php -l de ambos PHP y git diff --check. Sin pendientes.

## 2026-12-23 10:36 (America/Mexico_City) · B · Presentación de Ejecución
- Tarjetas de técnico con observaciones únicas, tarifa monetaria por hora, valores en curso y columnas de tramos condicionales. Tarjetas de proveedor con acciones al pie, jerarquía de botones y factura pendiente en encabezado únicamente al terminar. Botón global visible cuando existen campos editables.
- Pruebas JS de presentación, permisos, estados y botones. 4 suites JS (214 comprobaciones), node --check, lint de la vista PHP y git diff --check correctos. Sin cambios de API, validaciones ni cálculos. Pendiente revisión visual manual; sin commit.

## 2026-12-23 10:19 (America/Mexico_City) · A/B · Ajustes D87
- La captura de técnico bloquea exclusivamente la tarifa vigente mediante el servicio de Tarifas antes de los tramos; conserva la tarifa congelada y devuelve 409 si falta una vigente. Prueba E2E verifica el orden de locks y ausencia de FOR UPDATE sobre usuarios.
- Motivo obligatorio para técnico y opcional para proveedor, máximo 400 caracteres; modal, Request, servicio, contrato y guion alineados. Se verifica auditoría con motivo cuando se proporciona.
- 12 suites PHP (3051 comprobaciones/casos), 4 JS (198), E2E 13 casos con rollback de 39 tablas, lint 10 PHP, node --check y git diff --check correctos. Sin commit.

## 2026-12-23 10:13 (America/Mexico_City) · A/B · D87 Captura manual de tiempos
- Ejecución recupera modal para capturar inicio, fin y motivo. El servicio usa la transacción de OT, D84, tarifa congelada D60 y tramo cerrado del ciclo vigente; proveedor conserva fechas sin tramo. Se preserva el inicio efectivo de proveedor con hora del servidor.
- Validaciones de fechas, permiso w y alcance, actividad terminada o abierta, traslape entre OT y auditoría. Bandeja ya excluye el ciclo terminado y el rechazo D86 deja de aplicar.
- Pruebas de regresión de captura, permisos, reproceso, proveedor y modal. 12 suites PHP (3038 comprobaciones/casos), 4 JS (195), E2E 13 casos con rollback de 39 tablas, lint 10 PHP, node --check y git diff --check correctos. Pendiente revisión visual manual; sin migraciones, rutas nuevas ni commit.

## 2026-12-23 09:54 (America/Mexico_City) · A · D86 Reproceso pausado
- Bandeja y descarga conservan el rechazo durante el ciclo pendiente aunque no haya tramo abierto. La fecha de fin del ciclo actual determina su cierre; historial anterior se conserva.
- Pruebas de pausa, ausencia de tramo abierto y terminación. 12 suites PHP (2989 comprobaciones/casos), 4 JS (190), E2E 12 casos, lint 4 PHP y git diff --check correctos. Sin commit.

## 2026-12-23 09:44 (America/Mexico_City) · A/B · D86 Rechazo en Bandeja
- Bandeja incluye último rechazo vigente solo en actividades propias en reproceso; tarjeta con puntos rechazados, comentario, intento, autor, fecha y miniaturas SrvVisor. JSON inválido tolerado y se oculta duración cero. Descarga existente autoriza SRV_BANDEJA r únicamente para ese rechazo y mantiene acceso con SRV_ORDENES r y alcance de OT.
- Pruebas de acceso y denegación 404 de evidencias ajenas, antiguas, de otras etapas y OT liberadas/finalizadas. 12 suites PHP (2978 comprobaciones/casos), 4 JS (190), E2E 12 casos con rollback de 39 tablas, lint 6 PHP/2 JS y git diff --check correctos. Pendiente prueba visual; sin rutas nuevas, migraciones ni commit.

## 2026-12-23 08:45 (America/Mexico_City) · A · D85 Insumo duplicado
- MovimientoRequest devuelve 422 en `lineas` con mensaje específico para salida OT. La regla preexistente se ejecuta antes de la transacción; devolución conserva su validación por línea de origen.
- Prueba de dos líneas de 10 con pendiente 10 confirma rechazo sin folio, movimiento, auditoría ni transacción. 12 suites PHP (2955 comprobaciones/casos), E2E 12 casos con rollback de 39 tablas, lint 2 PHP y git diff --check correctos. Sin commit.

## 2026-12-22 23:36 (America/Mexico_City) · A/B · D85 Surtido por Almacén
- Nuevo GET protegido de pendientes y detalle, agregación por OT/insumo y tope acumulado con porcentaje de insumo o global, cero si falta. Comentario obligatorio al superar pendiente; validación después de bloquear OT, conserva D74/D78/D81 y UUID.
- Pestaña Por surtir, filtros y modal de salida/devolución con existencia y conversiones. OT de solo lectura con enlace al folio y signo positivo. Contrato, estados, decisiones, guía y guion actualizados.
- Verificación: 12 suites PHP (2953 comprobaciones/casos), 4 JS (185), E2E MVP4 11 casos más D85 de SQL y movimientos reales, rollback 39 tablas (8647=8647), lint 11 PHP/3 JS y git diff --check correctos. Prueba de espera del bloqueo con dobles.
- Pendiente prueba visual y concurrencia con dos conexiones reales. Sin migraciones ni commit; Routes/api.php únicamente agrega el GET autorizado.

## 2026-12-22 22:52 (America/Mexico_City) · A/B · D84 Inicio efectivo de OT
- Flujo centraliza transición automática e historial/auditoría al primer inicio técnico o externo bajo el bloqueo de OT; conserva asignaciones de Agenda, congela tarifa histórica faltante y revierte si falla la operación. Inicio manual responde 409.
- Bandeja permite iniciar autorizadas y mantiene 404 ajena/409 duplicada. Ejecución muestra asignaciones de lectura y permite inicio externo desde autorizada. Estados, decisiones, contrato, guía y guion actualizados.
- Regresión: 12 suites PHP (2921 comprobaciones/casos), 4 JS (170), lint PHP/JS y git diff --check correctos. E2E MVP4 real (11 casos), rollback con conteos idénticos de 39 tablas. Colisiones concurrentes y rollback de transición probados mediante dobles.
- Pendiente validación visual y concurrencia con dos conexiones reales. Sin migraciones ni commit.

## 2026-12-22 22:36 (America/Mexico_City) · B · UX Ejecución
- `tab_ejecucion.php`, `ordenes/show.js` y `servicios.css`: título único, cuadrícula de lectura para actividades, grupos de columnas numéricas alineadas y de ancho uniforme, cantidades compactas e importes con dos decimales, desviaciones por color y total de importe.
- Con saldo neto cero de cantidad e importe se muestran rayas en real y desviación; incluye el caso de devolución completa, indistinguible con los datos actuales. Guía visual actualizada. API y cálculos conservados.
- `test_orden_almacen.js`: 114 comprobaciones, proveedores 21, visor 18 e inspección 16, cero fallos. `node --check`, `php -l` y `git diff --check` correctos. Pendiente prueba visual en navegador.

## 2026-12-22 22:26 (America/Mexico_City) · A/B · D83 Costos estimados de OT
- Requests, controlador y servicios de OT, flujo, evidencias, costos y tarifas calculan las estimaciones al guardar; técnico obligatorio al enviar, importe positivo al cargar cotización y materiales con promedio de planta. Se conserva D77.
- Alcance y adicionales permiten elegir técnico, consultar insumos con autocompletado y ver subtotales, estimado y avisos en vivo; permisos D62 y alcance D81 conservados. Vistas, contrato y guía visual actualizados.
- Verificación: 12 suites PHP (2887 comprobaciones/casos), tarifas completa, E2E MVP4 (11 casos y rollback verificado en 39 tablas), 4 suites JS (156 comprobaciones) y lint de PHP/JS, cero fallos. git diff --check correcto.
- Pendiente prueba visual en navegador. Sin migraciones ni commit.

## 2026-12-22 20:05 (America/Mexico_City) · B · UX Inspección inicial
- Encabezado único, ayuda, contador de pendientes obligatorios y filas adaptables de checklist; etiquetas de observaciones/fotos y acción de registrar a la derecha.
- Miniaturas locales de fotos generales y por reactivo con SrvVisor, eliminación real del FileList y liberación de URLs; mensajes de obligatoriedad según las reglas actuales D36/D37/D39. API y validaciones conservadas.
- Pruebas JS: inspección 16, OT/almacén 83, proveedores 21, visor 18, cero fallos. node --check 2 JS, lint de tab_inspeccion.php y git diff --check correctos. Pendiente prueba visual.

## 2026-12-22 19:54 (America/Mexico_City) · B · UX Motivos de almacén
- Configuración agrupa motivos en Entradas (+) y Salidas (−), diferencia tipos con badges y muestra tipo y comentario Sí/No en detalle. Oculta claves internas fuera del formulario de alta; se conserva D69.
- Etiquetas compartidas con Vales, nombres de motivos sin claves y comentario obligatorio según el indicador vigente. Campos y API intactos.
- Pruebas OT/almacén 83, proveedores 21, visor 18; cero fallos. node --check 4 JS, lint de vales.php y git diff --check correctos. Pendiente confirmación visual.

## 2026-12-22 19:48 (America/Mexico_City) · B · Visor de evidencias
- `visor.js` reutiliza un modal Bootstrap con imagen ajustada, nombre y metadatos por texto, anterior/siguiente y teclado, indicador de carga/error y descarga por el endpoint autorizado.
- OT integra visor en inspección, calidad, cierre y documentos de proveedor, agrupados por reactivo/etapa o actividad/tipo. PDF conserva pestaña nueva. Vista y guía visual actualizadas.
- Pruebas: visor 18, OT/almacén 68, proveedores 21, cero fallos. node --check 4 JS, php -l de show.php y git diff --check correctos. Pendiente prueba visual en navegador.

## 2026-12-22 18:02 (America/Mexico_City) · B · Corrección en Alcance
- `ordenes/show.js`: el buscador de insumos establece autocomplete="off" mediante .attr() para evitar la invocación del widget jQuery UI desde el constructor. Única aparición en Servicios.
- `test_orden_almacen.js`: el doble reproduce el error previo a la corrección; verifica el atributo en supplyFields y materialRow con material nuevo.
- node --check 2 JS, suites OT/almacén 65 y proveedores 21, cero fallos. git diff --check correcto. Pendiente confirmación manual en navegador.

## 2026-12-22 16:11 (America/Mexico_City) · A · D82 B5a revisión
- Reconstrucción local limitada a 32 tablas srv_ en orden de dependencias; se retira el bloque de borrado de módulos y permisos. Habilitación exige SHOW TABLES LIKE 'srv\_%' vacío antes de recrear. Se conservan IDs, permisos y constantes existentes.
- Verificación estática: srv_002, srv_004, srv_006, srv_009 y srv_011 protegen altas de módulo por título (Almacén también por ID) y permisos por rol/módulo con NOT EXISTS; las cinco migraciones quedan intactas.
- Los reversos de compra y devolución guardan tipo, ID MRP, razón social e idmotivo originales y motivo de corrección; ambos satisfacen los cinco CHECK de srv_tra_alm_documentos. Agregadas 14 comprobaciones sobre las filas del doble en test_almacen_movimientos.php.
- Lint 5 PHP, node --check 3 JS, 12 suites PHP (2829 comprobaciones/casos) y 2 JS (84 comprobaciones), cero fallos. git diff --check correcto. Tarifas solo dobles.
- Pendiente Cristian: reconstrucción local conforme a habilitación actualizada; después tarifas completo, E2E y guion manual. Sin consultas a BD, migraciones ni ejecución del script.

## 2026-12-22 15:50 (America/Mexico_City) · A · D82 B5a (variante A)
- Retirados modelo, servicio, request, prueba y CRUD propios de proveedores; 11 líneas de rutas eliminadas previa aprobación. Prueba de registro verifica las cuatro consultas MRP y ausencia del CRUD anterior.
- srv_008 y srv_010 reescritos para instalación limpia con IDs MRP unsigned, referencias lógicas y CHECK de ejecutor/vale. Script ignorado `srv_reconstruir_servicios_local.sql` prepara reconstrucción local; revisión estática de 32 tablas históricas, 44 dependencias y 7 títulos exactos.
- E2E MVP4 usa ID de proveedor elegible existente en la planta dentro de la transacción; omite 3b si no hay. Maestro de solo lectura; protege escrituras a prv_ y verifica conteos. Actualizados D82 y decisiones, contratos, estados, habilitación, guía visual y guion.
- Lint 4 PHP, node --check 3 JS, 12 suites PHP (2815 comprobaciones/casos) y 2 JS (84 comprobaciones), cero fallos. Git diff --check correcto; sin referencias obsoletas en código vigente.
- Pendiente Cristian: respaldo de modulo/permisos, reconstrucción 001–011, revisar constantes y permisos; después ejecutar tarifas completo (sin --solo-dobles), E2E y guion manual. Ninguna consulta a BD, migración ni script ejecutado.

## 2026-12-22 15:06 (America/Mexico_City) · B · D82 B4
- Buscador compartido `proveedores.js`: frecuentes al enfocar, búsqueda desde 2 caracteres con espera de 300 ms, descarta respuestas anteriores y conserva IDs unsigned como texto. Sin coincidencia, solicita alta en Proveedores.
- OT: proveedor pendiente permitido en original, alerta de inelegibilidad, cotización deshabilitada mientras falte proveedor, identidad congelada en autorización y proveedor obligatorio en adicional. Vales: selector por almacén, limpia al cambiar contexto y omite ID en otros tipos. Retirados paneles, modales y JS de proveedores propios en Catálogos.
- Lint 6 JS y 5 PHP, suites JS buscador 21 y OT/almacén 63, PHP 13 suites (2837 comprobaciones/casos), cero fallos; git diff --check correcto. Tarifas en modo solo dobles.
- Pendiente B5 previa indicación de Cristian, reconstrucción local y guion manual en navegador con esquema final. Sin BD ni migraciones ejecutadas.

## 2026-12-22 14:49 (America/Mexico_City) · A · D82 B3
- Compra y devolución a proveedor requieren `idproveedor_mrp` unsigned como texto. Elegibilidad por planta del almacén dentro de la transacción mediante `requireEligible`, después de folio y referencias, antes de existencias. Se conserva D81.
- El vale congela razón social del maestro en `proveedor`. Detalle, listado, reverso y reintento UUID conservan ID e identidad emitidos aun tras baja del proveedor. Otros tipos rechazan el campo ID, incluso si es nulo.
- Lint 4 PHP, 13 suites autónomas (2837 comprobaciones/casos), cero fallos; movimientos 325, ejecución externa 316, proveedores MRP 125. Git diff --check correcto, sin BD ni migraciones ejecutadas.
- B4: enviar `idproveedor_mrp` solo para compra y devolución a proveedor. Pendientes B4 previa indicación de Cristian y esquema final en B5.

## 2026-12-22 14:35 (America/Mexico_City) · A · D82 B2 revisión
- Cotización y factura de actividad externa requieren `idproveedor_mrp` antes de guardar archivos; pendiente devuelve 422 con «Selecciona el proveedor antes de cargar la cotización». Se conserva versionado por el mismo ID MRP.
- Prueba con PDF ficticio en carpeta temporal: ambos documentos se rechazan sin archivo persistido ni registro; elegir proveedor, cargar cotización y enviar a autorización funciona. Lint 2 PHP, 13 suites (2791 comprobaciones/casos), cero fallos; git diff --check correcto.
- B4: deshabilitar botón de cargar cotización mientras el proveedor esté pendiente, con ayuda «Elige el proveedor primero».
- B5: tras reconstruir la base local y aplicar migraciones, ejecutar `test_tarifas.php` completo, sin `--solo-dobles`. Pendiente B3 previa indicación de Cristian. Sin BD ni migraciones ejecutadas.

## 2026-12-22 14:15 (America/Mexico_City) · A · D82 B2
- Backend OT consume `idproveedor_mrp` unsigned como texto. Alcance original admite proveedor pendiente solo en inspeccionada; envío y autorización validan elegibilidad por planta y cotización vigente. Adicional exige proveedor al solicitar y revalida con cotización al autorizar.
- Identidad congelada al autorizar, documentos versionados por ID MRP y continuidad de actividades autorizadas ante baja. `show` consulta identidad actual y elegibilidad solo en actividades sin congelamiento; `catalogs` retira proveedores.
- Pruebas con dobles de esquema final, ID completo, rollback de autorización, continuidad y cierre. Lint 11 PHP, 13 suites (2780 comprobaciones/casos), cero fallos; tarifas en modo `--solo-dobles`. Git diff --check correcto.
- Pendiente B3 previa indicación de Cristian; scripts E2E y migraciones en B5. Sin BD, migraciones ni commit.

## 2026-12-22 14:01 (America/Mexico_City) · A · D82 B1 revisión
- Ajuste de esquema verificado por Cristian: el contacto es el vigente de menor id_contacto, el domicilio sigue siendo el principal vigente de menor id_direccion. Frecuentes de actividades excluyen estado 0; búsqueda q admite máximo 100 caracteres.
- Lista blanca del esquema de las cuatro tablas prv_ en la suite autónoma, con comprobación de columnas calificadas y pruebas de columnas inexistentes. D82 documentada en README.
- Lint de 3 PHP, 13 suites autónomas (2668 comprobaciones/casos), cero fallos; git diff --check correcto. Sin BD ni migraciones ejecutadas. Pendiente indicación para B2.

## 2026-12-22 13:37 (America/Mexico_City) · A · D82 B1
- Modelo de solo lectura `Srv_proveedorMrpModel`, servicio, Request y cuatro rutas GET de consulta OT/almacén aprobadas. Predicado único de elegibilidad por planta, búsqueda escapada, frecuentes y detalle de principales; IDs unsigned como texto.
- Alta de `test_proveedores_mrp.php` y ajuste de prueba de rutas de almacén. Lint de 8 PHP, 13 suites autónomas (2656 comprobaciones/casos), cero fallos. Cuatro rutas registradas con AuthMiddleware; `git diff --check` correcto. Sin BD ni migraciones ejecutadas.
- Cristian confirmó variante A para B5: reescribir srv_008 y srv_010, sin srv_012. Script local ignorado por Git para reconstruir tablas srv_ y retirar las filas de módulo/permisos insertadas por srv_002, 004, 006, 009 y 011; ejecución exclusiva de Cristian.
- Pendiente B2 previa indicación de Cristian. Adicionales conservan su flujo actual, proveedor obligatorio al solicitar y cotización al autorizar; alcance original admite proveedor pendiente solo en inspeccionada, sin reapertura.

## 2026-12-21 22:50 (America/Mexico_City) · A/B · Revisión D81
- `Srv_inventario` usa el contexto de sesión de `Inv_llaves::getPlantaFiltro()` y `idUser` del mismo controlador. `canView` requiere `usuarioid` o `plantaid`, ambos presentes en `Srv_movimientoModel::order()`.
- Reintento UUID de OT valida alcance por lectura sin transacción. ERROR incluye clase, archivo y línea de la excepción sin su mensaje. Pruebas de OT propia, reintentos y logs actualizadas.
- El umbral de variación y las unidades del reverso se leen antes del bloqueo de existencias, respetando OT → folio → catálogos `FOR SHARE` → existencias `FOR UPDATE`.
- Regresión de 12 suites PHP (2550 comprobaciones/casos, movimientos 277 y catálogos de almacén 270), E2E MVP4 11 casos con rollback y conteos idénticos en 37 tablas, JS 45 comprobaciones. Cero fallos. Lint de 5 PHP y `git diff --check` correctos.
- Pendiente ejecutar 6-PER-05 autenticado en navegador con MySQL real. Sin migraciones ni commit.

## 2026-12-21 16:49 (America/Mexico_City) · A/B · MVP6 precommit D81
- Permisos, movimientos, modelos y servicios de catálogos de almacén: alcance por planta con la política existente, `canView` de OT bajo bloqueo, rechazo previo de catálogos ajenos, UUID protegido en ambos caminos y logs WARNING/ERROR sin payload. MovimientoRequest inicializa líneas.
- Pantalla y configuración de almacén: selector de plantas según alcance. README D81, contrato API y guion 6-PER-05 actualizados.
- Regresión sin fallos en las 12 suites PHP (2543 comprobaciones/casos, movimientos 270 y catálogos de almacén 270), E2E MVP4 11 casos con rollback y conteos idénticos en 37 tablas, suite JS 45 comprobaciones.
- Lint de 14 PHP y un JS correcto. `git diff --check` correcto. Pendiente ejecutar 6-PER-05 autenticado en navegador con MySQL real. Sin migraciones ni commit.

## 2026-12-21 15:57 (America/Mexico_City) · A/B · MVP6 6c: documentación final
- README: alcance de almacén y OT, nueve tipos de vale, diez tipos de movimiento, permisos, estatus, tablas de srv_010 y decisiones D69–D80. I2 incorporado al MVP6.
- Guion de pruebas: 39 casos manuales MVP6 (catálogos, siete vales, conversiones, variación, reversos, existencias, kárdex, OT, cierre y permisos). Conservados los 32 casos MVP4 con requisitos de materiales y cierre actualizados.
- Habilitación: srv_010 y srv_011, SRV_ALMACEN = 214, utf8mb4, carga inicial de unidades/almacenes/centros y permisos. Guía visual de las pantallas y formato compartido del almacén.
- Verificación: 12 suites PHP autónomas (2460 comprobaciones/casos) y suite JS (45), cero fallos; IDs del guion, tablas y enlaces locales comprobados; git diff --check correcto.
- MVP6 completado en código y documentación. Pendiente ejecutar el guion manual autenticado con MySQL real y habilitar por ambiente. Sin migraciones ejecutadas ni commit.

## 2026-12-21 15:43 (America/Mexico_City) · B frontend / A backend · MVP6 6b: OT con almacén
- Vista de OT y ordenes/show.js: selector activo en alcance y adicionales, costo opcional con promedio al guardar, unidad base de lectura, consumo por insumo con precisión de unidad, vales según D74 y confirmación de consumo cero. OT históricas conservan captura y payload anteriores.
- Modal de salida con almacén de la planta, receptor y unidades base/alternas; devolución por salida pendiente, con tope y costo original. UUID por formulario y utilidades extraídas a inventario/utils.js para ambas vistas.
- Srv_ordenesController, Srv_ordenesService, Srv_ordenModel y SupplySearchRequest: catálogo ligero con SRV_ORDENES r (D80) y precisión de unidad en consumo. Inserción única de ruta aprobada; contrato actualizado.
- Lint de 11 PHP, node --check de 4 JS, 12 suites PHP autónomas (2460 comprobaciones/casos), 45 comprobaciones JS con dobles y cero fallos. Git diff --check correcto.
- Pendiente validación autenticada en navegador/MySQL real y bloque 6c. Sin migraciones, operaciones reales de almacén ni commit.

## 2026-12-21 15:20 (America/Mexico_City) · A backend · MVP6 6a: salidas de OT para devolución
- Srv_movimientoModel, Srv_movimientosService y Srv_movimientosController incorporan consulta por OT con cantidades en unidad base, pendiente por línea y costo original; históricas sin salidas. Permiso SRV_ALMACEN r e inserción aprobada en Routes/api.php.
- Detalle de OT ya expone plantaid entero; comprobación agregada a test_integracion. Test_almacen_movimientos cubre pendiente inicial, devolución parcial y total, aislamiento, permiso y ruta. Contrato API actualizado.
- Lint de 6 PHP, 12 suites autónomas con 2450 comprobaciones/casos y cero fallos (almacén movimientos 227, integración 170); git diff --check correcto.
- Pendiente 6b, 6c y validación autenticada con MySQL real. Sin migraciones ni commit.

## 2026-12-21 14:47 (America/Mexico_City) · B frontend / A backend · MVP6 5c: ajustes de revisión
- Detalle y reintento de vale devuelven nombre completo del técnico receptor mediante LEFT JOIN, sin otros datos de usuario. Existencias, detalle y kárdex incluyen decimales de unidad base y, cuando aplica, de captura.
- Formato compartido es-MX en inventario/index.js: importes y valores con $ y 2 decimales, costos y promedios con $ y 4, cantidades con precisión y clave de su unidad. Aplicado también a vista previa y alerta de variación; payload conserva cadenas originales.
- Lint de 2 PHP, node --check de 4 JS, 35 comprobaciones JS con dobles y 12 suites autónomas sin fallos; almacén movimientos 218, catálogos 250. Contrato actualizado; git diff --check correcto.
- Pendiente validación autenticada en navegador y bloque 6. Sin movimientos reales, migraciones ni commit.

## 2026-12-21 14:30 (America/Mexico_City) · B frontend · MVP6 5c: operación de almacén
- Existencias inicial con selector, indicadores filtrables, semáforo, costo promedio ponderado y enlace al kárdex. Vales con filtros, cursor, detalle y alta de siete tipos sin OT; reverso con motivo. Kárdex con selectores y saldos históricos paginados.
- JS separados existencias.js, vales.js y kardex.js; utilidades de API y búsqueda de usuarios compartidas. Conversión decimal a cuatro posiciones, UUID conservado y confirmación de variación con promedios. Inserción única de menú SRV_ALMACEN r aprobada por Cristian.
- Lint de 5 PHP, node --check de 5 JS, HTML generado con dobles (pestañas, IDs y orden de scripts) y 24 comprobaciones JS de tipos, conversiones, UUID, confirmación, reverso y cursores. Las 12 suites autónomas pasan; almacén catálogos 250, movimientos 213.
- Pendiente validación autenticada en navegador y bloque 6 de consumos OT. Sin operaciones de almacén reales, migraciones ni commit; git diff --check correcto.

## 2026-12-21 12:57 (America/Mexico_City) · B frontend / A backend · MVP6 5b: ajustes de revisión
- Srv_almacenModel incorpora nombre del responsable en listado y detalle, sin otros datos de usuario. Configuración muestra nombre en lista, detalle y selector; motivos muestran Aplica a. Contrato actualizado.
- srv_010 declara SET NAMES utf8mb4 COLLATE utf8mb4_general_ci; habilitación exige mysql --default-character-set=utf8mb4. Verificadas srv_001 a srv_009: todas declaran SET NAMES utf8mb4 antes de cualquier texto SQL acentuado; sin cambios en ellas.
- Lint de 2 PHP, node --check y 7 comprobaciones JS con dobles. 12 suites autónomas sin fallos: almacén catálogos 250, movimientos 213; git diff --check correcto.
- Pendiente validar en navegador y continuar 5c. No se ejecutaron migraciones ni se corrigieron semillas de una BD existente. Sin commit.

## 2026-12-21 12:44 (America/Mexico_City) · B frontend · MVP6 5b: configuración de almacén
- Pantalla Srv_inventario con guardia SRV_ALMACEN r, vista y partial de configuración; seis subpestañas con lista, búsqueda, detalle, niveles y conversiones. Permisos w/u/d y mensajes de API seguros.
- JavaScript separado en inventario/index.js (pestañas, API, permisos y errores) y configuracion.js, cargados en ese orden desde la vista. Reutiliza CSS del módulo, catálogo de plantas y búsqueda de usuarios activa; responsable previo se conserva por ID cuando no se conoce su nombre.
- Lint de 3 PHP y node --check de 2 JS correctos; guardia 403/r y HTML con dobles PHP, 18 comprobaciones JS de formularios, rutas y permisos. 12 suites autónomas sin fallos, almacén catálogos 240 y movimientos 213.
- Pendiente regenerar autoload por Cristian, validar pantalla autenticada en navegador y continuar 5c. Sin cambios compartidos, consultas de almacén ni commit.

## 2026-12-21 12:32 (America/Mexico_City) · A backend · MVP6 5a: ajustes para pantallas
- Detalle de vale, reintentos y kárdex con datos descriptivos de insumos, unidades y almacenes en Srv_movimientoModel.
- Selector GET service-inventory/users con SRV_ALMACEN r, validación de q, 20 usuarios activos máximo y proyección de ID y nombre; controlador, servicio, modelo y UsuarioRequest. Inserción de ruta aprobada por Cristian; contrato y D79 actualizados.
- Lint de 8 PHP y 12 suites autónomas correctas: almacén catálogos 240, movimientos 213, enums 241, costos 8 casos, catálogos 336, evidencias 145, integración 169, agenda 470, bandeja 300, ejecución externa 204, proveedores 18, tarifas 81. Cero fallos; git diff --check correcto.
- Pendiente 5b; sin prueba HTTP del nuevo endpoint ni consultas a la BD del almacén. Sin migraciones ni commit.

## 2026-12-21 11:55 (America/Mexico_City) · A backend · MVP6 4b: ajustes finales
- Cierre lee consumo con FOR SHARE en el bloque SQL de agregación y pagina el resultado; consultas ordinarias conservan lectura sin bloqueo. Prueba SQL actualizada.
- Aplicada la inserción GET consumption aprobada en Routes/api.php. E2E MVP4 modificada en una sola línea, para confirmar consumo cero al cerrar con facturas.
- Lint de los cinco PHP ajustados y git diff --check correctos. Las 13 suites pasan: movimientos 208, almacén catálogos 227, enums 241, costos 8 casos, catálogos 336, evidencias 145, integración 169, agenda 470, bandeja 300, ejecución externa 204, proveedores 18, tarifas 81 y E2E MVP4 11 casos.
- E2E con MySQL real: rollback confirmado, conteos idénticos en las 37 tablas. Pendiente validación de concurrencia real entre devoluciones. Sin migraciones ni commit.

## 2026-12-21 11:34 (America/Mexico_City) · A backend · MVP6 4b: estimado, consumo y cierre de OT
- `returnOrigin` usa FOR SHARE para leer saldo vigente; prueba SQL actualizada. Cambios de estimado, costos y cierre en modelos, servicios y Requests de OT, controlador y contrato API.
- OT de almacén: idinsumo activo, unidad base y propuesta de costo ponderado por planta editable; cero si no hay existencias. Costos reales y consumo por insumo desde kárdex, con desviación frente al estimado vigente. Captura y cierre históricos conservados.
- Cierre con consumo cero exige confirmación, usuario y fecha en la misma transacción; si hay cantidad real ignora la marca. Cancelación conserva movimientos; respuestas de escritura sin r protegen importes.
- Lint de 14 PHP y git diff --check correctos. Suites autónomas OK: movimientos 208, almacén catálogos 227, enums 241, costos 8 casos, catálogos 336, evidencias 145, integración 168, agenda 470, bandeja 300, ejecución externa 204, proveedores 18.
- Tarifas: arranque local OK y 81 comprobaciones sin fallos. E2E MVP4: falla «Cierre con facturas: esperado 200, recibido 422» (llamada sin confirmación); rollback con conteos idénticos en 37 tablas. Suite E2E intacta.
- Diff de una inserción de ruta GET consumption en `/tmp/mvp6-bloque-4b-rutas.diff`, git apply --check correcto; pendiente autorización/aplicación de ruta, decisión sobre E2E y concurrencia real de devoluciones. Sin migraciones ni commit.

## 2026-12-21 11:12 (America/Mexico_City) · A backend · MVP6 4a: movimientos de OT
- Modificados `Srv_movimientosService`, `Srv_movimientoModel`, `MovimientoRequest`, `test_almacen_movimientos.php`, README (D77/D78) y contrato API. Ruta POST y permiso w existentes.
- Salidas y devoluciones por OT con bloqueo FOR UPDATE → folio → catálogos → existencias; saldo por devolver consultado en la misma transacción. Se validan planta, estatus, OT histórica, técnico y línea de origen. Reversos de OT rechazados.
- Reutilizado costeo de salida; devolución sin alerta al costo original, half-up limitado al importe pendiente y saldo exacto final. Pruebas de 3 piezas por 0.02 y 5 por 0.03, incluso con parciales que agotan el importe.
- Lint de cuatro PHP y git diff --check correctos. Suites sin fallos ni BD: movimientos 208, almacén catálogos 227, enums 241, costos 6 casos, catálogos 336, evidencias 145, integración 165, agenda 470, bandeja 300, ejecución externa 104, proveedores 18.
- Pendiente 4b y validación de concurrencia real en MySQL/HTTP; pruebas de orden y saldo con dobles. Sin migraciones, cambios en archivos compartidos ni commit.

## 2026-12-21 10:51 (America/Mexico_City) · A backend · MVP6 3b: cursor y rutas
- Movimientos por cursor de fecha/iddocumento y kárdex por idlinea; limit=50 (máx. 500), next_cursor nulo al final, total solo con con_total=1. Actualizados modelo, servicio, Request, contrato y ambas suites.
- DDL srv_010 revisado: índice de kárdex cubierto y documentos con índices por almacén/fecha y destino/fecha; falta índice global de documentos por created_at/iddocumento. Migración intacta.
- Aplicado diff previamente aprobado de seis rutas con AuthMiddleware y un import. Lint de seis PHP correcto; movimientos 132 comprobaciones, catálogos 227, sin fallos ni BD. `git diff --check` correcto.
- Pendiente autoload por Cristian e integración HTTP/MySQL, incluido EXPLAIN del listado global.

## 2026-12-21 10:18 (America/Mexico_City) · A backend · MVP6 correcciones 3a y bloque 3b
- `Mysql::update()` devuelve booleano; upserts de contador y existencias aceptan cero filas afectadas, con prueba de ambos casos. Técnico obligatorio en salida a centro, motivo obligatorio en reverso y validación de decimales de la unidad capturada. D76 conserva la regla API antes incluida en D70.
- Creado `Srv_movimientosController` y `ConsultaMovimientoRequest`; modelo y servicio incluyen listados paginados de vales y kárdex, stock con niveles y semáforo, y permisos r/w/u. Contrato API actualizado.
- Lint de siete PHP correcto; suites movimientos 110 comprobaciones y catálogos 227, sin fallos ni BD; `git diff --check` correcto.
- Diff de seis rutas con AuthMiddleware y un import en `/tmp/mvp6-bloque-3b-rutas.diff`, verificado con `git apply --check`. Pendiente aprobación de rutas, autoload por Cristian e integración HTTP/MySQL.

## 2026-12-21 10:04 (America/Mexico_City) · A backend · MVP6 bloque 3a
- Incorporadas D70–D75 de Drive al README; conservada la regla API de D70 del bloque 2c.
- Creados `Srv_movimientoModel`, `Srv_movimientosService`, `MovimientoRequest`, `ReversoRequest` y `test_almacen_movimientos.php`: vales sin OT, folios, existencias, costeo BCMath, alerta, idempotencia y reverso exacto en transacción.
- Lint de los cinco PHP correcto en mrp-app; suites movimientos 60 comprobaciones, catálogos 227 y costos 6 casos, sin fallos ni BD; `git diff --check` correcto.
- Pendiente bloque 3b (API, consultas y aprobación de inserciones en rutas), autoload por Cristian e integración real con MySQL.

## 2026-12-21 09:44 (America/Mexico_City) · A backend · MVP6 cierre 2c
- Inserciones de rutas aprobadas por Cristian: 29 endpoints de inventario con `AuthMiddleware`; las seis rutas de status usan POST y permiso d, según D70 y el patrón existente. Núcleo intacto.
- Suite `test_almacen_catalogos.php`: 227 comprobaciones sin fallos, incluye métodos HTTP, controladores, middleware y permisos. Lint de Routes/api.php y suite correcto; sin BD.
- Pendiente regenerar autoload por Cristian y validar HTTP en entorno local.

## 2026-12-21 09:31 (America/Mexico_City) · A backend · MVP6 revisión 2b y preparación 2c
- Motivos reactivables; unidad base bloqueada con conversiones, niveles o movimientos; bajas con saldo positivo devuelven 409; planta inmutable y responsable activo en almacenes; errores 500 registrados con metadatos de excepción sin payload. D69 agregado.
- Creado `Srv_inventarioController.php` con 29 operaciones, permisos por método y validación de IDs. Propuesta de inserciones para `Routes/api.php` y soporte `Route::patch()` pendiente de aprobación; archivos compartidos sin editar.
- Verificación: lint de 8 PHP, suite de almacén con 133 comprobaciones sin fallos y `git apply --check` de ambos diffs; sin BD. Pendiente aplicar rutas y regenerar autoload por Cristian.

## 2026-12-20 23:46 (America/Mexico_City) · A backend · MVP6 bloque 2b
- Creados ocho Requests y tres modelos/servicios para almacenes, niveles, unidades, insumos, conversiones, centros de consumo, motivos y parámetro de variación.
- Bases de inventario comparten validación decimal, SQL parametrizado, permisos SRV_ALMACEN y transacción con bloqueo de catálogo y auditoría; claves únicas respetan el DDL de srv_010.
- Verificación: `php -l` en los 18 PHP nuevos y `test_almacen_catalogos.php` con 78 comprobaciones sin fallos, dobles en memoria y sin BD. Pendiente bloque 2c y regeneración de autoload por Cristian.

## 2026-12-20 23:35 (America/Mexico_City) · A backend · MVP6 bloque 2a
- Creados `migrations/srv_011_modulo_almacen.sql` y `migrations/srv_011_rollback_local.sql`: módulo 214, permisos r/w/u/d para el rol 81 y protección ante colisiones de ID o título.
- Migración idempotente según srv_009; conserva permisos existentes. Reversa local limitada al módulo identificado por ID y título.
- Verificación estática con `git diff --check`; migraciones sin ejecutar. Pendiente aplicación por Cristian y bloque 2b.

## 2026-12-20 18:19 (America/Mexico_City) · B frontend · MVP4 bloque 4b
- OT: selector de ejecutor, cotización y factura por ID vigente, alertas y ejecución externa sin horas; lectura con identidad del ejecutor y evidencias vinculadas.
- Alcance: revisión del payload confirma idactividad existente, tipo_ejecutor explícito e idproveedor (null para técnico); proveedor con horas cero. Inicio asigna solo técnicos.
- Costos desglosados y restringidos en KPI, tarjeta y cierre; tarifa solo si la respuesta la incluye. Restaurados adicionales y acciones de autorización/rechazo, con D68 (D66/D67 existentes).
- Modificados show.js, show.php, partials modales, tab_alcance y tab_cierre; README, guía visual y guion manual actualizados. Materiales generales conservan D41.
- Verificación: lint de cuatro PHP en mrp-app, node --check y git diff --check correctos. Pendiente validar flujo manual en navegador; sin E2E.

## 2026-12-20 18:08 (America/Mexico_City) · B frontend · Ajuste MVP4 bloque 4a
- Catálogos: pestañas Tipos de servicio y Proveedores externos, restauradas por hash; contenido de tipos de servicio conservado.
- Proveedores: lista de tipos con estado y conteo activo, detalle con búsqueda por razón social o RFC y alta con tipo seleccionado.
- Modificados Views/Srv_catalogos/index.php, servicios/catalogos/index.js y guia-visual.md; modales y API reutilizados.
- Verificación: node --check, php -l en mrp-app y git diff --check correctos. Pendiente validación manual.

## 2026-12-20 17:54 (America/Mexico_City) · B frontend · MVP4 bloque 4a
- Catálogos: tablas y modales de tipos de proveedor y proveedores; RFC en mayúsculas, permisos y mensajes 409/422.
- Tarifas: controlador con bloqueo 403 sin r, vista y JS de técnicos, historial y periodos con vista previa y confirmación; aviso de tarifa congelada.
- Actualizadas guía visual y pruebas manuales 4a. Reutilizados estilos existentes.
- Lint de cuatro PHP en mrp-app, node --check de dos JS y git diff --check correctos. Sin E2E ni navegador.
- Menú: inserción aprobada en nav_admin.php antes de Agenda del taller; lint correcto. MODS se genera dinámicamente en footer_admin.php y sys_core.js resuelve el permiso sin registro adicional. Pendiente regenerar autoload y validar manualmente.

## 2026-12-20 17:31 (America/Mexico_City) · A · Revisión 3c
- Costos manuales de técnicos sin tarifa congelada, incluidos históricos, visibles con SRV_ORDENES r. Solo importes de actividades con tarifa no nula (también cero) requieren SRV_TARIFAS r.
- Srv_costosService acumula importes con BCMath a dos decimales. Materiales: productos y acumulación a siete, half-up a dos al final; conserva números JSON. Regresiones de precisión y visibilidad actualizadas.
- Suites afectadas mrp-app: costos 6, tarifas 81, integración 165, agenda 470, bandeja 300, ejecución externa 104; cero fallos. Lint de cuatro PHP y git diff --check correctos. E2E sin ejecutar.

## 2026-12-20 17:24 (America/Mexico_City) · A · MVP4 bloque 3c: costos y visibilidad
- Srv_costosService separa mano_obra, servicios_externos y materiales en estimado/real; conserva total, criterio de adicionales y captura histórica.
- Srv_ordenesService calcula agregados con datos originales, protege costos internos por actividad y metadatos de tarifa con SRV_TARIFAS r; Srv_flujoService y escrituras de OT devuelven importes nulos cuando falta SRV_ORDENES r, preservando permisos de operación.
- Pruebas de tarifas con config_servicio v1/v2, permisos, totales no afectados por ocultamiento, escritura sin lectura; agenda/bandeja con filas sensibles y ejecución externa verificadas. Contrato API actualizado.
- mrp-app: lint 8 PHP; diez suites (enums 241, costos 5, catálogos 336, evidencias 145, integración 165, agenda 470, bandeja 300, proveedores 18, tarifas 77, ejecución externa 104), 1,861 comprobaciones/casos, cero fallos. Regresión de arranque de tarifas correcta.
- Git diff --check correcto. E2E sin modificar ni ejecutar por decisión de Cristian; validación funcional al terminar MVP4. Pendiente: revisión, commit y pantallas 4.

## 2026-12-20 17:14 (America/Mexico_City) · A · Revisión 3b
- La validación contextual de ejecución exige inicio guardado o enviado; 422 al terminar sin inicio. La captura exclusiva de factura en Calidad/Liberada no exige reenviar fechas. Se rechaza inicio nulo explícito.
- E2E exige SRV_E2E=1, host mrp-db y base db_mrp. Sin hostname fijo. Ejecución: `docker exec -e SRV_E2E=1 mrp-app php tests/servicios/test_e2e_mvp4.php`.
- Suites afectadas en mrp-app: bandeja 299, ejecución externa 99, integración 165, cero fallos. E2E 11 escenarios y rollback en 25 tablas (7,479 registros antes/después); sin variable aborta. Lint de 5 PHP y git diff --check correctos.
- El borrado físico solo revierte archivos recién escritos en la operación fallida; versionar alcance conserva los archivos compartidos. Pendiente: revisión y commit, después 3c.

## 2026-12-20 17:04 (America/Mexico_City) · A · MVP4 bloque 3b: ejecución externa
- Alcance, adicionales, autorización y ejecución con proveedor activo, cotización/factura, identidad congelada, inicio/fin sin horas, reproceso con adicional autorizado; agenda, bandeja y tramos excluyen proveedor.
- Documentos externos con idactividad, tipo_documento y auditoría; al versionar con el mismo proveedor se conserva archivo privado mediante vínculos históricos/nuevos. Factura tardía en Calidad/Liberada con permiso w y sin transición.
- Actualizados contrato-api, contrato-taller, estados y guion. Ajustados dobles de integración sin reducir sus 165 comprobaciones; nueva suite de ejecución externa (98).
- Verificación mrp-app: lint 19 PHP, diez suites (enums 241, costos 3, catálogos 336, evidencias 145, integración 165, agenda 462, bandeja 292, proveedores 18, tarifas 37, ejecución externa 98), 1,797 comprobaciones/casos, cero fallos.
- E2E 3a+3b: 11 escenarios de servicios reales, archivos ficticios en directorio temporal eliminado, auditoría real de factura; rollback y conteos idénticos en 25 tablas (7,479 registros antes/después). Git diff --check correcto.
- Pendiente: revisión y commit de Cristian, 3c (tres renglones y visibilidad de costos internos) y pantallas 4. Sin rutas nuevas, migraciones, infraestructura ni modificación de config_servicio.

## 2026-12-20 16:15 (America/Mexico_City) · A · MVP4 bloque 3a: asignación y tarifas
- Srv_tarifasService, Srv_agendaService, Srv_flujoService, Srv_ordenesService, Srv_tiemposService, Srv_tallerService; modelos Srv_agenda y Srv_alcance: congelamiento transaccional, estimado previo, costo real automático, captura manual histórica, 422 sin salario y 409 con trabajo.
- Agenda en por_autorizar con empalmes; cancelación, rechazo y nueva versión de alcance liberan reservas con historial y auditoría. Reasignación posterior a autorizar conserva estimado.
- Ampliadas pruebas agenda, bandeja, integración y tarifas; README D66-D67, contrato-api, contrato-taller, estados y guion de pruebas actualizados.
- Verificación mrp-app: lint 12 PHP, nueve suites (enums 241, costos 3, catálogos 336, evidencias 145, integración 165, agenda 462, bandeja 292, proveedores 18, tarifas 37), 1,699 comprobaciones/casos, cero fallos.
- Arranque local real: 2 respuestas 200, 8 respuestas 403, asignación sin salario 422 con bloqueo real y consulta de columnas congeladas, transacción revertida. Consultas limitadas, sin datos expuestos. Git diff --check correcto.
- Pendiente: validación de Cristian en navegador y commit; bloque 3b proveedor/evidencias, 3c costos/visibilidad. Sin cambios de pantallas, rutas, config_servicio, infraestructura ni migraciones.

## 2026-12-20 15:04 (America/Mexico_City) · A · MVP4 bloque 2, regresión de arranque
- CLI reprodujo 500 en periods e index: SRV_TARIFAS ausente en configuración local; el permiso 81/213 existía. Cristian corrigió la constante local y confirmó ambos 200 en navegador.
- Ampliado test_tarifas.php: proceso separado con arranque local real, validación de constante y módulo, SQL del modelo acotado con LIMIT 1, caché de permisos reales consultados por módulo; dos endpoints 200 y ocho 403 con rol de usuario activo sin permiso, sin exponer datos.
- Lint correcto, nueve suites en mrp-app, 1,657 comprobaciones en memoria y diez respuestas de regresión local, cero fallos. Git diff --check correcto.
- Diagnóstico mediante CLI sin archivo temporal, sin cambios en código productivo, Config, Logs ni BD. Pendiente: bloque 3.

## 2026-12-20 12:25 (America/Mexico_City) · A · MVP4 bloque 2 (proveedores y tarifas)
- Creados srv_009_modulo_tarifas.sql y srv_009_rollback_local.sql; Cristian confirmó dos ejecuciones exitosas y SRV_TARIFAS = 213, r/w/u/d rol 81.
- Proveedores: Srv_proveedorModel, Srv_proveedoresService, ProveedorRequest, TipoRequest y EstadoRequest reutilizados; RFC normal único salvo genéricos, bloqueo GET_LOCK 5 s y baja lógica.
- Tarifas: Srv_tarifaModel, Srv_tarifasService, Requests/Srv_tarifas y Srv_tarifasController; BCMath half-up, historial y auditoría transaccionales, vista previa, recálculo, baja/reactivación y método lockActiveRate para bloque 3.
- Routes/api.php: 21 inserciones aprobadas, 18 endpoints con AuthMiddleware; sin ruta genérica de catálogos. Contratos, habilitación y README D65 actualizados.
- Verificación mrp-app: lint de 12 PHP, enums 241, costos 3, catálogos 336, evidencias 145, integración 164, agenda 440, bandeja 273, proveedores 18, tarifas 37; todas sin fallos. Git diff --check correcto. Pruebas con dobles, sin BD/HTTP real.
- Pendiente: Cristian realiza autoload si hace falta; prueba de API y concurrencia con MySQL real en entorno local, bloque 3. Las migraciones SQL están ignoradas por Git; no se agregó nada al índice.

## 2026-12-19 21:19 (America/Mexico_City) · A · MVP4 bloque 1 (diseño y migración srv_008)
- Creados srv_008_proveedores_tarifas.sql y srv_008_rollback_local.sql (solo local). Cinco tablas nuevas, actividades y evidencias ampliadas; semillas por periodo e idempotencia por estructura.
- README: D45–D48 y D52–D64, precisión, RFC genéricos, versionado de evidencia, permisos, tarifas, costos y planificación de bloques 2–4.
- Rollback protegido ante datos MVP4; migración sin ejecución. Verificación estática y git diff --check.
- Pendiente: Cristian ejecuta migración con respaldo; bloque 2 incluye srv_009_modulo_tarifas.sql y constante SRV_TARIFAS en Config, que define Cristian.

## 2026-12-18 10:14 (America/Mexico_City) · B · Bloque 7, ajuste D44 y cierre de D43 (Costos)
- D44, solo textos visibles: KPI y pestaña "Tiempos por validar", enlace "Validar en la agenda", Revisión y motivo por omisión "Por validar" (`show.php`, `Srv_agenda/index.php`, `ordenes/show.js`, `agenda/index.js`). Sin cambios en `por_revisar`, ids, API, enums ni `SRV_TRAMO_MAX_HORAS`; la bandeja no tenía textos de revisión.
- D43: tabla `.srv-costos` en `--srv-fs-sm` (13px); a 1366px vuelve a verse como antes del ajuste.
- Pruebas de navegador: Srv_ordenes2 31/31 (KPI, enlace y "Por validar"), Srv_agenda 35/35 y Srv_agenda_b 36/36 (pestaña, motivo por omisión y vacío), más t5_v2 42, t5_v1 9, t7_ui 34, t8_ui 16, t9_ind 11, p_orden 7 y bandeja 20/22/23; `node --check` y `php -l` sin errores.
- Docs: README D44 (y nota de Costos en D43), guia-visual, guion caso 27. Pendiente: comparar.php (captura de Cristian), `/checklist-precommit`, `pr-checklists.md`, pruebas manuales y commit.

## 2026-12-18 10:03 (America/Mexico_City) · B · Bloque 7, ajuste D43: escala tipográfica del módulo
- `servicios.css`: variables `--srv-fs-base` 14, `--srv-fs-sm` 13 y `--srv-fs-xs` 12 en `.srv-modulo`; cuerpo, tablas, pestañas, tarjetas y modales 13→14; secundario y avance 12→13; etiquetas en mayúsculas 11→12. Botones, chips, eventos, KPI y títulos sin cambio. Nada fuera de `.srv-modulo`.
- Medido en navegador antes y después (detalle, listado, alta, catálogos, agenda y bandeja): todos los tamaños coinciden con la tabla aprobada.
- Verificado a 1366 y 1920 px: avance en una línea, pestañas sin salto, historial sin corte, modales y páginas sin scroll horizontal; siete pruebas de navegador en verde (t5_v2 42/42, t5_v1 9/9, t7_ui 34, t8_ui 16, t9_ind 11, Srv_ordenes2 29, p_orden 7) y `node --check`. Capturas en el scratchpad (`d43/`).
- Corrección: en la entrada D42, t5_v2 era 42/42 (no 43). Pendiente: decidir el ajuste de la tarjeta Costos a 1366 px.

## 2026-12-18 09:49 (America/Mexico_City) · B · Bloque 7, ajuste D42: dictamen de calidad único
- Un botón "Dictamen de calidad" (u); el resultado sale del checklist: chip Pendiente/Aprobada/Rechazada, PDI solo al aprobar, fotos del rechazado (también opcional) y Guardar "Aprobar calidad" o "Rechazar calidad" en rojo; deshabilitado con "Completa el checklist". Historial con "—" si no hay comentario.
- Backend: observaciones opcionales y sin mínimo (`RECHAZAR_CALIDAD` sale de `requiresComment()`, único uso en `Srv_flujoService`); 422 si `rechazada` llega sin reactivos rechazados (aprobada con rechazado ya daba 422). Sin checklist se conserva el 409.
- Archivos: `Srv_accionEnum`, `QualityVerdictRequest`, `Srv_flujoService`, `show.js`, `modales.php`, pruebas enums/evidencias/integración; README (D42), estados, contrato-api #21, guion 4, 13 y 42.
- Verificado: `node --check`, `php -l`, siete suites en mrp-app (enums 241, costos 3, catálogos 336, evidencias 145, integración 164, agenda 440, bandeja 273) y navegador (t5_v2 42/42, t5_v1 9/9, t7_ui, t8_ui, t9_ind, Srv_ordenes2, p_orden sin regresión).
- Pendiente: `/checklist-precommit`, `pr-checklists.md`, pruebas manuales y commit (Cristian).

## 2026-12-18 09:31 (America/Mexico_City) · B · Bloque 7, corrección: indicador "Costo estimado / real" (error del rediseño, bloque 1)
- Causa: el indicador leía `total_real`, que solo se fija al cerrar; en OT-2026-000011 (`en_calidad`) salía "—" mientras la tarjeta lateral mostraba $350. Ahora usa `costos.real.total`; "—" antes de iniciar (registrada a autorizada) o sin costos. La nota "Real parcial" no cambia.
- Horas hombre 0 h en esa OT es correcto: la actividad 21 tiene 0.00 h (un tramo de 4 s) y la 20 está dada de baja (`estado = 0`, alcance guardado otra vez); detalle, flujo y costos la excluyen (`getActivities` con `estado != 0`, cubierto en `test_integracion`). Por eso la OT pudo pasar a calidad. Consulta de solo lectura aprobada por Cristian.
- Archivo: `show.js`. Verificado: `node --check`, siete suites en `mrp-app`; navegador `t9_ind.js` 11/11 a 390 y 1440 px (el código anterior falla en el costo), incluye horas capturadas a mano y "Real parcial" solo con actividades vigentes.

## 2026-12-18 09:16 (America/Mexico_City) · B · Bloque 7, ajuste: materiales generales y adicionales ocultos en pantalla (D41)
- Alcance sin sección, tabla, botón ni total de materiales de uso general; los que la OT ya tenga se ven en lectura ("registro anterior"), se reenvían sin cambios al guardar el alcance y conservan la captura de consumo en Ejecución (el cierre la exige; decidido con Cristian).
- "Solicitar adicional" oculto aunque venga en `acciones_permitidas`; la sección Adicionales solo aparece si hay alguno, con autorizar y rechazar si está pendiente. Modal y código del adicional sin cambios; bandeja y backend sin cambios.
- Archivos: `show.js`, `tab_alcance.php`; docs: README (D41), `guion-pruebas.md` (casos 2, 3, 10 y 30 marcados como no disponibles en pantalla) y `guia-visual.md`.
- Verificado: `node --check`, `php -l`, siete suites en `mrp-app`; navegador a 390 y 1440 px: payload del alcance idéntico con y sin generales, pantalla 16/16, t7_ui 34/34, t5_v2 29/29, t5_v1 9/9, `Srv_ordenes2` 29/29, `p_orden` 7/7.
- Pendiente: decidir si se retiran de la API y la base; `/checklist-precommit` y `pr-checklists.md`.

## 2026-12-18 09:03 (America/Mexico_City) · A/B · Checklists configurables, bloque 6: documentación
- README con D34 a D40 (D21 reemplazada por D36; cambia la sección 2.2); `contrato-catalogos`, `contrato-api`, `estados`, `guia-visual` (incluye el bloque 7) y `guion-pruebas` (casos 38 a 44).
- `habilitacion.md`: `srv_007`, paso 6 "Configurar los checklists de cada tipo" antes de usar el módulo, y límites de PHP `max_file_uploads = 20`, `post_max_size = 100M` (y `upload_max_filesize` ≥ 10M); subirlos es infraestructura aparte.
- Comparación de la API (Cristian): FALLA 0, solo los 4 cambios previstos; `comparar.php` ajustado y probado con capturas sintéticas.
- Pendiente: `/checklist-precommit` y `pr-checklists.md`; pruebas manuales.

## 2026-12-18 09:01 (America/Mexico_City) · B · Checklists configurables, bloque 7: presentación del detalle de la OT
- Inspección y dictámenes guardados en tabla (reactivo, chip, comentario, miniaturas que abren la evidencia); el formulario de inspección se oculta si ya hay inspección inicial. También versión 1.
- Datos generales en lectura con "Editar datos" en modal (`#modal-datos`, mismo `#form-datos`); alcance con actividad en una fila ("Mano de obra (estimado)"), materiales en tabla con subtotales y totales; sin estatus o permiso de editar, solo lectura (total de la OT = `total_estimado`).
- Archivos: `show.js`, `tab_inspeccion.php`, `tab_alcance.php`, `modales.php`, `servicios.css` (miniaturas y `position: relative` en `srv-tabla-marco`, que evita desborde a 390 px). Sin cambios de backend ni de payloads.
- Verificado: `node --check`, `php -l` (3 vistas), siete suites en `mrp-app`; navegador a 390 y 1440 px: presentación 34/34, payloads de datos, inspección y alcance idénticos al código anterior, t5_v2 29/29, t5_v1 9/9, `Srv_ordenes2` 29/29 (fecha ya no fija), `p_orden` 7/7.

## 2026-12-17 20:23 (America/Mexico_City) · B · Checklists configurables, bloque 5: Nueva OT y detalle de la OT
- Nueva OT: solo tipos disponibles; sin ninguno, aviso `#tipos-aviso` (pide configurar los dos checklists en Catálogos) y Guardar deshabilitado.
- Inspección v2: checklist congelado con título "Checklist de inspección inicial", OK / Con observación; v1 sigue con los 9 puntos de la API. Dictamen: "Checklist de inspección final"; Rechazado pide fotos en todo reactivo (también v1), sin `requiere_foto`.
- Fotos `foto_reactivo[clave][]` de 1 a 3 solo en la respuesta negativa; antes de enviar, máximo 20 archivos y 100 MB (generales, por reactivo y PDI) con alerta en texto. Etapa, pestaña y botones siguen en "Calidad".
- Detalle guardado: etiqueta, valor con etiqueta (también v1: ok → OK, aprobado por Cristian) y fotos por reactivo.
- Archivos: `ordenes/create.js`, `ordenes/show.js`, `Views/Srv_ordenes/create.php`, `partials/tab_inspeccion.php`, `partials/modales.php`.
- Verificado: `node --check`, `php -l` (3 vistas), siete suites en `mrp-app`; navegador a 390 y 1440 px: v2 29/29, v1 9/9, Nueva OT 4/4 y 4/4, regresión `Srv_ordenes2` 29/29, `t_create` 7/7, `p_orden` 7/7.
- Pendiente: bloque 6 (docs D34+, `habilitacion.md`, `comparar.php`, comparación de API, `/checklist-precommit`).

## 2026-12-17 20:04 (America/Mexico_City) · B · Checklists configurables, bloque 4: pantalla de Catálogos
- Pestañas "Checklist de inspección inicial" y "Checklist de inspección final" con las mismas acciones; un solo modal de reactivo (título según checklist), sin la casilla ni la columna de foto.
- El alta envía `checklist: inicial|calidad` según la pestaña; la edición no lo envía. Chips "Falta checklist de inspección inicial/final" según `checklists_faltantes`; "Disponible" solo con los dos.
- El aviso nombra el checklist que falta y conserva el consejo de capturar al final el obligatorio: con él el tipo queda disponible y una OT abierta en ese momento congela los checklists como estén.
- Archivos: `Views/Srv_catalogos/index.php`, `partials/modales.php`, `catalogos/index.js`. Sin cambios de CSS ni backend.
- Verificado: `node --check`, `php -l`, las siete suites en `mrp-app`; navegador `t_cat3.js` 23/23 a 390 y 1440 px (sin HTML del usuario ni desborde).
- Pendiente: bloque 5 (Nueva OT y detalle de la OT; el navegador debe impedir más de 20 archivos o 100 MB) y bloque 6.

## 2026-12-17 19:57 (America/Mexico_City) · A · Checklists configurables, bloque 3: backend de la OT
- `configFor()` congela `config_servicio` versión 2 con `checklist` y `checklist_inicial` (sin `requiere_foto`); 422 "Falta configurar el Checklist de inspección …".
- Inspección inicial: la validación pasa del Request al flujo. Versión 2: checklist congelado, solo `ok`/`con_observacion`, respuestas con etiqueta. Versión 1: 9 puntos sin cambios y sin fotos por reactivo (antes se ignoraban; ahora 422).
- Fotos por reactivo (`foto_reactivo[clave][]`): de 1 a 3 en cada respuesta negativa (Con observación o Rechazado, también en dictámenes de versión 1); 422 en las demás o con clave ajena. Envío: 20 archivos y 100 MB (Request y servicio), aviso si PHP descarta el cuerpo.
- Archivos: `Srv_checklistEnum`, `Srv_catalogosService`, `Srv_ordenesService`, `Srv_flujoService`, `Srv_evidenciasService`, `BaseOrdenRequest`, `StoreInspectionRequest`, `QualityVerdictRequest` y cuatro suites.
- Verificado: `php -l` y las siete suites en `mrp-app` sin avisos (evidencias 136, integración 161); regresión de versión 1 con puntos faltantes, valor inválido y clave repetida; 12 mutaciones detectadas.
- Bloque 5: el navegador debe impedir enviar más de 20 archivos o más de 100 MB; PHP descarta los archivos sobrantes sin avisar (max_file_uploads = 20).

## 2026-12-17 19:45 (America/Mexico_City) · A · Checklists configurables, bloques 1 y 2: migración y backend de catálogos
- Bloque 1: `srv_007_checklist_inicial.sql` (columna `checklist` inicial/calidad; llaves únicas por checklist; sin reactivos iniciales) y rollback local. Cristian la corrió dos veces, idéntica (commit 3dddb20d).
- Bloque 2: `Srv_catalogoModel` (sección `REACTIVO_INICIAL` en la misma tabla, filtro fijo por checklist, `checklistOf`), `Srv_catalogosService`, `ReactivoRequest(bool $create)` y el controlador de catálogos.
- Reglas: disponible solo con un reactivo obligatorio activo en cada checklist; último obligatorio por checklist; máximo 15 activos por checklist (409); `requiere_foto` se descarta y ya no se devuelve. API: `checklist` al crear; `checklist_inicial`, `reactivos_inicial_activos` y `checklists_faltantes`.
- Verificado: `php -l` y las siete suites en `mrp-app` (catálogos 335 comprobaciones), sin avisos; mutaciones de disponibilidad, tope, último obligatorio y filtro detectadas.
- Pendiente: bloque 3 (`configFor` v2 con inspección inicial; hoy aún abre OT sin ella y congela `requiere_foto ?? false`), pantallas, documentación y `comparar.php`.

## 2026-12-17 17:58 (America/Mexico_City) · B · Rediseño visual, bloque 5: cierre
- Nueva `guia-visual.md` (colores, tipografía, chips, botones, tarjetas, tablas, pestañas, avance, indicadores y cómo cargar `servicios.css`). README: sección Interfaz y estado.
- El rediseño (bloques 1 a 5) es solo de presentación: sin cambios de contrato, estatus, acciones, rutas, permisos ni base de datos; sin migraciones ni constantes nuevas; sin tocar archivos compartidos.
- Las capturas de la API antes y después de cada bloque salieron idénticas; pruebas manuales aprobadas por Cristian en cada bloque.
- `/checklist-precommit` sobre la rama contra `main` y texto del PR en `~/projects/srv-ui-comparacion/pr-ui.md` (fuera del repo).
- Corregido el hallazgo medio: `loadReview()` en `ordenes/show.js` usa `silent: true`; si falla, el indicador queda en "—" sin mostrar el mensaje remoto como HTML. Bajos aceptados.
- Pendiente: commit de la documentación, PR y revisión del Tech Lead.

## 2026-12-17 17:50 (America/Mexico_City) · B · Rediseño visual, bloque 4: catálogos de servicio
- Solo presentación: sin cambios de backend, endpoints, payloads ni de la carga, `values()`, `save()` o `toggle()`.
- Cambian `Srv_catalogos/index.php`, `partials/modales.php`, `catalogos/index.js` y `servicios.css` (solo se agregan reglas).
- Barra con ruta, tarjetas `srv-card`, pestañas con subrayado, tablas `srv-tabla`, chips (Disponible, Falta checklist, Inactivo, Activo) y botones `srv-`; modal de campo con opciones en `srv-item`.
- Cambios visibles aprobados: tipo seleccionado en azul claro (conserva `active` y `aria-current`); Reactivar secundario; encabezados `h2`/`h3`.
- Verificación: `node --check`, `php -l`, siete suites en verde; nueva prueba de catálogos en Chromium (12/12 antes del cambio, 13/13 después, a 390 y 1440 px) y bloques 1 a 3 sin cambios.
- Pendiente: captura "después", comparación y pruebas manuales. Siguiente: bloque 5 (cierre).

## 2026-12-17 17:44 (America/Mexico_City) · B · Rediseño visual, bloque 3: agenda del taller y bandeja del técnico
- Solo presentación: sin cambios de backend, endpoints, payloads ni de la lógica de FullCalendar.
- Cambian `Srv_agenda/index.php`, `partials/modales.php`, `Srv_bandeja/index.php`, `agenda/index.js`, `bandeja/index.js` y `servicios.css`.
- Agenda: barra con ruta, pestañas con subrayado, eventos en colores suaves (programada, empalme, terminada; misma regla), leyenda, tarjetas y chips `srv-`. Los botones del calendario conservan el estilo de la plantilla (usa `!important`); solo se ajusta su tamaño.
- Bandeja: tarjetas `srv-card`, chips como en el detalle, botones de 48 px; Pausar y En proceso con contorno; Terminar en verde (#0a6b5d sobre #e3f4f1, 5.6:1) y separado 16 px. Sin ruta para ahorrar espacio.
- Verificación: `node --check`, `php -l`, siete suites en verde; Chromium a 390 y 1440 px: agenda 33, bandeja 23, y bloques 1 y 2 sin cambios (55).
- Pendiente: captura "después", comparación y pruebas manuales. Siguiente: bloque 4 (catálogos).

## 2026-12-17 17:36 (America/Mexico_City) · B · Rediseño visual, bloque 2: bandeja de OT, consulta por VIN y Nueva OT
- Solo presentación: sin cambios de backend, rutas, endpoints, permisos, consultas ni payloads.
- Cambian `Srv_ordenes/index.php`, `create.php`, `vin.php`, `ordenes/index.js`, `create.js`, `vin.js` y `servicios.css`: barra de título con ruta, indicadores con sus iconos, filtros y tablas `srv-`, chips de tipo y estatus, VIN en monoespaciada y tarjetas `srv-card`.
- Cambios visibles aprobados: aviso de vencimiento en la bandeja (no en finalizadas ni canceladas); último elemento de la ruta sin enlace; "—" en vez de "Sin dato"; aviso de OT abiertas con `srv-aviso-curso` por contraste.
- Los chips de la bandeja se arman con `.text()` y se pasan a DataTables como HTML ya escapado.
- Verificación: `node --check`, `php -l`, siete suites en verde y 55 comprobaciones en Chromium (filtros, Limpiar, payload de Nueva OT, XSS, detalle del bloque 1).
- `capturar.sh` (fuera del repo) agrega `service-orders/catalogs` y `by-vin/{vin}`. Pendiente: captura "después", comparación y pruebas manuales (Responsive de DataTables solo carga por CDN). Siguiente: bloque 3.

## 2026-12-17 17:25 (America/Mexico_City) · B · Rediseño visual, bloque 1: detalle de la OT
- Rama `feature/servicios-ui`. Solo presentación: sin cambios de backend, rutas, endpoints, permisos ni flujo.
- Nuevo `Assets/css/modulos/servicios/servicios.css` (clases `srv-`, botón principal #1b74a8, texto tenue #5f666d), cargado con `<link>` desde la vista.
- Cambian `Srv_ordenes/show.php`, sus siete parciales y `ordenes/show.js` (solo dibujo): ruta, chips, barra de avance, 4 indicadores, pestañas subrayadas, tarjetas de actividad con bloque "Capturar" en `en_proceso`, materiales en tabla y columna lateral.
- Cambios visibles aprobados: adicional no ejecutable en solo lectura; "—" en vez de "Sin dato"; historial con etiquetas y fechas dd/mm/aaaa; tramos por revisar solo con `SRV_AGENDA` r y u (endpoint existente).
- Verificación: `node --check`, `php -l`, siete suites en verde y 36 comprobaciones en Chromium (payloads, XSS, permisos, 1440/768/390 px).
- Pendiente: captura "después" y comparación de la API (Cristian); pruebas manuales. Siguiente: bloque 2.

## 2026-12-17 16:05 (America/Mexico_City) · A y B · Se revierte D33 y se cancela D34
- D33 (inspección inicial sin checklist) se aplicó y se revirtió el mismo día. La inspección vuelve a exigir el checklist completo y al menos una foto.
- `show.js` y la documentación de D33 habían entrado en `b3cc6f1c` y `06c7bb7a`; se corrigen en el commit de la reversión. Servidor, vista y pruebas nunca tuvieron commit.
- Entre `b3cc6f1c` y ese commit, la pantalla no envía el checklist y el servidor lo exige: la inspección responde 422. No publicar esos commits sin la reversión.
- El caso 38 sale del guion. D34 se canceló antes de aplicarse: no cambió nada en el repo.

## 2026-12-17 15:40 (America/Mexico_City) · A y B · Inspección inicial sin checklist (D33)
- **Cambio de comportamiento:** la inspección inicial solo exige una foto. La pantalla ya no muestra el checklist ni el combustible. Cambia la sección 2.2 del requerimiento.
- Cambian `Srv_checklistEnum`, `StoreInspectionRequest`, `Srv_flujoService`, `tab_inspeccion.php`, `ordenes/show.js` y tres suites. Sin migración: `respuestas` guarda `[]`.
- Las inspecciones anteriores se muestran igual. `GET checklists/inspeccion_inicial` se conserva, con los reactivos como opcionales.
- Los casos 16 a 37 pasaron en las pruebas manuales de Cristian.
- Verificación: siete suites y Chromium con API simulada. Pendiente: caso 38 y cierre del PR.

## 2026-12-17 14:14 (America/Mexico_City) · B frontend · MVP3, bloques 4 y 5: agenda, bandeja y detalle de la OT
- Nuevos: `Controllers/Srv_{agenda,bandeja}.php`, `Views/Srv_agenda/`, `Views/Srv_bandeja/` y `servicios/{agenda,bandeja}/index.js`. Menú: `nav_admin.php` (+14). `Routes/api.php` sin cambios.
- **Cambio en Ejecución** (`ordenes/show.js`): ya no exige inicio en todas las actividades; lo que no se captura no se envía, tampoco los materiales vacíos. Con tramos solo se capturan costo y observaciones.
- El detalle muestra programación, tramos y los dos tiempos. Al iniciar la OT, el técnico programado no se puede cambiar ahí.
- Corrección del contrato: los empalmes del 409 vienen en `errors.empalmes`.
- Verificación: php -l, node --check y 70 comprobaciones en Chromium con API simulada, fuera del repo.
- Pendiente: pruebas manuales (casos 16 a 37), incluidas dos sesiones simultáneas.

## 2026-12-17 13:41 (America/Mexico_City) · A backend · MVP3, bloque 3: bandeja, tiempos e integración con la OT
- **Cambio de comportamiento:** `iniciar` responde 422 si el técnico enviado difiere del programado en la agenda; sin técnico, toma el programado. Sin programación funciona igual que antes.
- Además: enviar a calidad con un tramo abierto da 409, cancelar cierra los tramos ("OT cancelada") y los tiempos medidos no se capturan a mano (422).
- Nuevos: `Srv_bandeja{Service,Model,Controller}`, `Srv_tiemposService`, `Requests/Srv_bandeja/` (2) y `test_bandeja.php`. Cambian flujo, órdenes, tramos, taller, dos modelos y `Routes/api.php` (+8, aplicado).
- Sin `srv_005`, iniciar, enviar a calidad, cancelar y guardar ejecución dan 503 con mensaje claro y log CRITICAL; el detalle abre sin esas secciones.
- Documentos: `contrato-taller.md` (nuevo), contrato de OT, estados, guion (casos 16 a 32), habilitación y D22 a D31.
- Verificación: php -l y las siete suites OK, sin BD. Pendiente en MySQL: `EXPLAIN` del bloque 3, comparación antes/después y dos sesiones simultáneas.
- Para bloques 4 y 5: la pantalla de Ejecución exige inicio en todas las actividades y vuelve "manuales" las no iniciadas. Corregir.

## 2026-12-17 12:55 (America/Mexico_City) · A backend · MVP3, bloque 2: agenda, lugares y revisión de tramos
- Nuevos: `Services/Srv_{taller,reloj,agenda,lugares,tramos}Service.php`, `Models/Srv_{agenda,lugar,tramo}Model.php`, `Requests/Srv_agenda/` (7), `Controllers/Api/V1/Srv_agendaController.php` y `tests/servicios/test_agenda.php`.
- Empalme solo de técnico. `GET_LOCK` por planta antes de la transacción, liberado en `finally` después del commit o rollback. Hora solo de `Srv_relojService`.
- Nadie revisa, cierra ni corrige sus propios tramos (403). Cerrar un tramo ajeno deja la actividad en pausa. Una corrección no puede duplicar horas del técnico (409) ni tocar una OT finalizada o cancelada.
- Verificación: php -l, `test_agenda` (438) y las cinco suites anteriores OK. `EXPLAIN` de 26 consultas y candado correctos en MySQL local.
- Rutas aplicadas (15). Lugares con `SRV_CATALOGOS` (r ver, w crear, u editar, d inactivar), limitados a la planta. `log_audit.comentario` es TEXT: los motivos caben completos. Pendiente: probar dos sesiones simultáneas.
- Para el bloque 3: al corregir un tramo hay que recalcular `horas_reales` de la actividad. Aún no se hace.

## 2026-12-17 12:20 (America/Mexico_City) · MVP3, bloque 1: migraciones del taller
- `migrations/srv_005_agenda.sql` (lugares, programación, tramos y correcciones) y `srv_006_modulos_taller.sql` (`SRV_AGENDA`, `SRV_BANDEJA`). Rollback local de ambas, sin versionar.
- Las horas las escribe PHP en hora de México: sin `CURRENT_TIMESTAMP` en las tablas nuevas.
- La base impide dos programaciones vigentes o dos tramos abiertos por actividad, y dos tramos de trabajo abiertos por técnico.
- Verificación: solo revisión del texto. Sin ejecutar en MySQL; las corre Cristian. Sin commit (`git add -f`, `*.sql` está ignorado).
- Acordado: `pausa` no suma horas hombre ni ocupa al técnico. Cerrar un tramo ajeno exige `SRV_AGENDA` u y motivo, y lo deja `por_revisar`; después se corrige.
- P-13: las tablas nuevas guardan hora de México y las del MVP1 guardan `created_at` en UTC. Tenerlo en cuenta en reportes.
- P-15 (pendiente): tarifa por hora para calcular la mano de obra real. Mientras tanto el costo se captura a mano; las horas salen de los tramos. Faltan también las constantes en Config.

## 2026-12-17 09:57 (America/Mexico_City) · A backend · MVP2: mensaje del 409 sin configuración
- `Services/Srv_flujoService.php`: el 409 del dictamen ya no menciona el script; dice "Esta orden no tiene checklist de calidad configurado. Contacta a Sistemas."
- `test_evidencias` verifica el código 409, no el texto: sin cambios.
- Verificación: php -l y las cinco pruebas OK. Sin commit.

## 2026-12-16 17:41 (America/Mexico_City) · MVP2: revisión previa al PR (checklist-precommit)
- Alcance: `feature/servicios-catalogos` contra main (d2893c14), 8 commits más lo que está sin commit. Solo lectura, sin cambios de código.
- Sin causas de rechazo: capas, ServiceResponse, transacciones, IDOR, SQL parametrizado, archivos y secretos revisados.
- Verificación: php -l en 33 archivos sin errores ni avisos, node --check y git diff --check correctos; enums (235), costos (3 casos), catálogos (248), evidencias (78) e integración (146) OK.
- Por decidir: rama destino del PR (el checklist pide staging; la rama salió de main y el MVP1 entró por main en el PR #277).
- Pendiente: caso 15 en staging (409 y reparación), CAT-14 sin prueba de concurrencia y preguntas para Carlos.

## 2026-12-16 17:31 (America/Mexico_City) · MVP2: documentación y procedimiento de habilitación
- Creados `habilitacion.md` (procedimiento único por ambiente) y `contrato-catalogos.md` (11 endpoints y CAT-01 a CAT-17). Actualizados `contrato-api.md`, `estados.md`, `README.md` y `guion-pruebas.md` (casos 7 a 15).
- `Views/Srv_ordenes/index.php`: los filtros dicen "Creada desde" y "Creada hasta".
- **Pregunta para Carlos:** ¿qué zona horaria usan MySQL y PHP en staging y producción? Confirmado en local: MySQL guarda en UTC (OT 3 creada cerca de las 15:45 de México, `created_at` 21:45). Es de todo el MRP y depende del ambiente; no se corrige en el MVP2.
- También para Carlos: si staging se despliega automáticamente al integrar el PR y quién corre las migraciones en cada ambiente. Decisiones nuevas en el README: D18 a D21.
- Verificación: php -l correcto; contratos contrastados con rutas, Requests y servicios. CAT-14 (concurrencia) no tiene prueba.
- Pendiente: `/checklist-precommit`; en staging, el caso 15 (OT sin configuración). Sin commit.

## 2026-12-16 17:27 (America/Mexico_City) · B frontend · MVP2: fecha compromiso y menú
- `ordenes/{create,index,vin}.js`: nueva `localDate()`; agrega T00:00:00 solo a AAAA-MM-DD. Causa: `new Date('AAAA-MM-DD')` es medianoche UTC y en México mostraba el día anterior.
- `Views/Template/nav_admin.php`: opción Catálogos (`SRV_CATALOGOS|r`) en el bloque de Servicios. El rol necesita además Ver en "Servicios - Menú" (`SRV_SERVICIOS`); incluirlo en el procedimiento de habilitación.
- **Aviso al equipo:** `Sys_Core.Format.toDate()` tiene ese desfase con fechas sin hora. Revisar Requisiciones (`fecha_requerida`) y Cuentas por pagar (`fecha_vencimiento`); no se comprobó y no se tocó `sys_core.js`.
- Filtros Desde/Hasta: sin ese desfase (mandan AAAA-MM-DD y comparan en SQL contra `created_at`). Por confirmar: si MySQL guarda `created_at` en UTC, una OT creada después de las 18:00 de México cae en el día siguiente.
- Verificación: node --check y php -l correctos; `localDate()` probada en los tres archivos con zona de México (fecha, fecha con hora, vacío, null). Sin commit.

## 2026-12-16 16:34 (America/Mexico_City) · B frontend · MVP2: pantalla de administración de catálogos
- Creados `Controllers/Srv_catalogos.php`, `Views/Srv_catalogos/{index,partials/modales}.php` y `Assets/js/modulos/servicios/catalogos/index.js`. Sin cambios de backend, rutas ni archivos compartidos.
- Tipos, campos con opciones y checklist: alta (w), edición (u), inactivar y reactivar (d). Tipo inactivo en solo lectura. Aviso mientras falte el reactivo obligatorio.
- **Para el procedimiento de habilitación:** la pantalla requiere haber corrido srv_004 y definir la constante `SRV_CATALOGOS` en la configuración con el idmodulo de ese ambiente; después, asignar el permiso al rol.
- Sin permiso `r`: ni este controlador ni `Srv_ordenes` redirigen; la pantalla debe abrir sin datos y la API responder 403 (por lectura del código; se confirma con un rol de prueba).
- Verificación: php -l (3) y node --check correctos; test_catalogos (248) OK; 22 comprobaciones y 5 combinaciones de permisos en Chromium local con API simulada, fuera del repo.
- Pruebas manuales en local (Cristian), todas OK: A catálogos, B OT de Herrería de punta a punta con foto por reactivo, C configuración congelada, D permisos con rol de prueba (ya retirado) y E tipo inactivo.
- Pendiente: menú y documentación.

## 2026-12-16 15:37 (America/Mexico_City) · B frontend · MVP2: integración de los catálogos con la OT
- Modificados `ordenes/{show,create,index,vin}.js`, `Views/Srv_ordenes/index.php` y `partials/modales.php`.
- Alcance y adicional dibujan los campos de `config_servicio`; el dictamen usa su checklist y, al rechazar, pide foto en cada reactivo rechazado que la requiera. Un opcional sin contestar no se envía.
- El alta ofrece solo tipos disponibles; tablas, encabezado, dictámenes y evidencias muestran etiquetas. OT sin configuración: el modal de calidad avisa y bloquea el envío.
- Verificación: node --check y php -l correctos; 21 comprobaciones de `show.js` en Chromium local con las vistas reales y API simulada. `create`, `index` y `vin` solo con node --check.
- Pruebas manuales en local (Cristian), OK: bandeja con etiquetas; campos de mecánica; CAT-17 revisado en base; adicional con campos; rechazo sin fotos (sin el 422 del MVP1); 422 al aprobar con un reactivo rechazado; aprobación con PDI hasta el cierre.
- Ajuste visual posterior en los dictámenes: separador solo si hay comentario; tipo y resultado con etiqueta.
- Pendiente: probar la foto por reactivo con datos reales (al tener la pantalla de administración), pantalla de administración, menú y documentación. Sin commit.

## 2026-12-16 15:06 (America/Mexico_City) · A backend · MVP2: integración de los catálogos con la OT
- Creados `Services/Srv_camposService.php` y `tests/servicios/test_integracion.php`; borrado `Enums/Srv_tipoServicioEnum.php` (autorizado, sin referencias en PHP ni JS).
- Modificados `Srv_checklistEnum`; modelos de orden, alcance y evidencia; servicios de órdenes, flujo, evidencias y catálogos; Requests Base, StoreScope, StoreExtraWork y QualityVerdict; `test_enums` y `test_evidencias`.
- La OT congela `config_servicio` al abrir; alcance y adicional piden campos; el dictamen usa el checklist congelado. CAT-16: aprobar con un reactivo rechazado da 422. CAT-11: foto solo en reactivo rechazado que la requiera. OT sin configuración: dictamen 409.
- Corregido del MVP1: dictaminar con el campo `fotos[]` vacío daba 422.
- Verificación: php -l Docker correcto; enums (235), costos (3 casos), catálogos (248), evidencias (78) e integración (146) OK, sin BD ni HTTP. El SQL nuevo no se ha ejecutado contra MySQL.
- Prueba real en local (Cristian): `comparar.php` con 0 fallas y 0 avisos, solo las 8 claves nuevas esperadas.
- **Prueba pendiente para staging:** una OT sin `config_servicio` da 409 al dictaminar y, al volver a correr srv_003, queda reparada y continúa su flujo. No se probó con MySQL real; en local la cubre `test_evidencias` con dobles.

## 2026-12-16 13:56 (America/Mexico_City) · A backend · MVP2: uso de lo que se retira (para la descripción del PR)
- Búsqueda en los 12,254 archivos versionados y en los nuevos sin commit, incluido `vendor/`: `calidad_pintura`, `calidad_mecanica`, `checklists/` y `Srv_tipoServicioEnum`. Excluidos sin abrir: `Config/`, `Helpers/` y `Docs/db historicos/`.
- Resultado: ningún uso fuera del módulo de Servicios. El único consumidor de `GET service-orders/checklists/calidad_*` es `ordenes/show.js` (líneas 177 y 182). No cubre clientes externos al repositorio.
- `Srv_tipoServicioEnum` se usa en `Srv_ordenModel`, `BaseOrdenRequest`, `Srv_flujoService`, `Srv_ordenesService`, `test_enums` y `test_evidencias`; se borra cuando la búsqueda en código dé cero.
- Cambio incompatible para el PR: `checklists/{tipo}` aceptará solo `inspeccion_inicial`; los de calidad darán 422 y su checklist vendrá en `config_servicio` del detalle. Backend y frontend van en dos commits del mismo PR y se publican juntos.
- Sin cambios de código en esta entrada. Pendiente: captura previa de la API y segunda corrida de srv_003 (CAT-15), a cargo de Cristian.

## 2026-12-16 13:25 (America/Mexico_City) · A backend · MVP2: migraciones y backend de catálogos
- Creadas `migrations/srv_003_catalogos.sql`, `srv_004_modulo_catalogos.sql` y `srv_003_rollback_local.sql` (esta no se sube); Cristian corrió srv_003 y srv_004 en local sin errores.
- Creados `Enums/Srv_tipoDatoEnum.php`, `Models/Srv_catalogoModel.php`, `Services/Srv_catalogosService.php`, `Requests/Srv_catalogos/` (5), `Controllers/Api/V1/Srv_catalogosController.php` y `tests/servicios/test_catalogos.php`.
- Modificado `Services/Srv_permisosService.php`: can() acepta un módulo opcional; por defecto sigue evaluando SRV_ORDENES.
- Auditoría: cada cambio de tipo, campo, reactivo y opción (alta, renombre, inactivación, reactivación) queda en log_audit con la tabla afectada.
- Verificación: php -l Docker correcto en los 11 PHP; pruebas catálogos (248), enums (259), costos (3 casos) y evidencias (55) OK, sin BD ni HTTP. El SQL del modelo no se ha ejecutado contra MySQL.
- Aplicadas en `Routes/api.php` las 11 rutas aprobadas de `service-catalogs`. Pendiente: prueba HTTP, integración con la OT, pantalla, menú, contrato-catalogos.md y procedimiento de habilitación. Sin commit.

## 2026-12-14 20:14 (America/Mexico_City) · A backend · MVP-08: corrección X de descarga
- Modificados `Controllers/Api/V1/Srv_ordenesController.php`, `Services/Srv_evidenciasService.php` y `tests/servicios/test_evidencias.php`; controlador sin limpieza ni cabeceras, exit tras stream.
- Servicio limpia todos los búferes después de validar y abrir el archivo; si headers_sent, registra CRITICAL con archivo:línea y lanza RuntimeException 500 antes de emitir el binario; stream cerrado en finally.
- Cinco cabeceras: MIME de BD, nosniff, longitud, disposición inline con filename saneado/filename* UTF-8 y Cache-Control private, no-store; punto de sustitución protected sendDownloadHeader para CLI.
- Revisados 27 PHP del módulo: ninguno con BOM UTF-8 ni cierre ?> final; no hubo archivos que corregir por estas causas.
- H-05 (causa confirmada por Cristian, sin abrir ni modificar esos archivos): `Libraries/Core/Mysql.php` tiene espacio tras ?>; `Cli_gruposModel`, `Cli_regionalesModel`, `Cli_tipos_clientesModel` y `Com_requisicionCotizacionModel` no inician con <?php.
- Verificación: php -l Docker correcto en los tres PHP modificados; test_evidencias.php OK, 55 comprobaciones, incluidas cinco cabeceras y descarte de dos búferes con bytes previos; sin BD ni HTTP. Pendiente integración HTTP por Cristian y revisión separada de H-05; sin commit.

## 2026-12-14 18:20 (America/Mexico_City) · A backend · MVP-08: Requests y API
- Creados los 10 Requests de `Requests/Srv_ordenes/` y `BaseOrdenRequest.php` para validaciones compartidas, campos permitidos y errores por campo.
- VIN normalizado con strtoupper(trim()) antes de validar 17 caracteres; comentarios según Srv_accionEnum, respuestas multipart decodificadas y validaciones de estructura, fechas, números y cargas.
- Creado `Controllers/Api/V1/Srv_ordenesController.php`: 26 endpoints delegados a servicios; excepciones de evidencias a 422/403/404/409 o 500 genérico con log CRITICAL; descarga privada sin JSON y exit tras stream.
- Modificado `Routes/api.php` con el diff aprobado: bloque Servicios al final, 26 rutas con AuthMiddleware y fijas antes de {id}.
- Ajustes posteriores: Routes conserva ?> sin salto final (tail/od confirmado); downloadEvidence limpia todos los búferes con ob_end_clean antes del stream y mantiene exit; php -l correcto en ambos PHP.
- Verificación exclusiva: docker exec mrp-app php -l correcto en los 13 PHP creados/modificados. Sin pruebas HTTP, credenciales, consultas BD, Composer, infraestructura ni commit.
- Pendiente: Cristian ejecutará las pruebas HTTP de integración, incluidos ambos GET solicitados, multipart, descargas y permisos.

## 2026-12-14 18:15 (America/Mexico_City) · B frontend · MVP-09c: consulta por VIN
- Creados `Views/Srv_ordenes/vin.php` y `Assets/js/modulos/servicios/ordenes/vin.js`; modificado `Controllers/Srv_ordenes.php` con vin($params), strtoupper(trim), validación alfanumérica de 17 caracteres y redirección inválida a bandeja.
- VIN en data-vin y page_functions_js en arreglo; búsqueda por ruta, datos del vehículo y DataTable de OT mediante endpoint 5 (by-vin), con enlaces /srv_ordenes/show/{id}; endpoint 4 revisado, reservado a consulta de apertura.
- Datos insertados con .text(), incluidos mensajes de error; estados de carga, error, vehículo sin datos y lista vacía; estilo de bandeja conservado.
- Verificación local: php -l correcto en vista y controlador; node --check correcto en vin.js; git diff --check correcto en archivos del alcance.
- Pendiente: integración en navegador con sesión/API real y permisos por perfil. Sin Docker, Composer, BD, servicios externos ni commit.

## 2026-12-14 17:55 (America/Mexico_City) · B frontend · MVP-09b: detalle de OT
- Modificado `Controllers/Srv_ordenes.php`: show con ID validado, redirección y JS en arreglo; creado `Views/Srv_ordenes/show.php` con data-idorden.
- Creados `Views/Srv_ordenes/partials/{tab_inspeccion,tab_alcance,tab_ejecucion,tab_calidad,tab_cierre,tab_historial,modales}.php` y `Assets/js/modulos/servicios/ordenes/show.js`.
- Detalle completo, datos generales, alcance, asignaciones/ejecución, adicionales, checklists API, dictámenes multipart con PDI requerido al aprobar, evidencias por endpoint 26 e historial.
- Transiciones solo desde acciones_permitidas; refuerzo data-permiso, edición según estatus, PUT mediante method, FormData, onDone y recarga; mensajes remotos como texto mediante filtro AJAX limitado a esta API.
- Verificación local: php -l correcto en controlador y ocho vistas; node --check correcto; comprobaciones aisladas JS de permisos, PUT/multipart, recarga y 409/422; render PHP de seis pestañas/cinco modales e IDs únicos; git diff --check correcto.
- Pendiente: integración en navegador con sesión/API real, cargas/descargas y permisos por perfil. Sin Docker, BD, servicios externos, infraestructura, Composer ni commit.

## 2026-12-14 17:54 (America/Mexico_City) · A backend · MVP-07: evidencias y PDI
- Creados `Services/Srv_evidenciasService.php` y `tests/servicios/test_evidencias.php`; actualizados contrato API (Archivos) y esta bitácora.
- Cargas HTTP, MIME real con finfo, errores 422 indexados, máximo 10 MB/10 archivos; nombre de 32 hex y extensión MIME, carpetas 0750 y archivos 0640; nombre original saneado a 255 solo en BD.
- `inspect` y `qualityVerdict` construyen el Closure del Workflow vigente: rutas por referencia antes de insertar, PDI ligado al dictamen y una transacción con limpieza ante fallo; `Srv_flujoService` intacto.
- Descarga con alcance 404, realpath contra almacenamiento privado, MIME de BD, nosniff y disposición inline con filename/filename*; listado sin rutas internas y store independiente transaccional.
- Verificación Docker: php -l correcto en ambos PHP; prueba CLI OK, 48 comprobaciones (MIME, límites, nombres/permisos, alcance/rutas, inspección/PDI y rollback); git diff --check correcto, incluidos archivos nuevos. Sin BD/HTTP; cargas y persistencia con dobles, archivos reales temporales limpiados.
- Pendiente: conectar Requests/controlador/rutas API y verificar multipart/cabeceras HTTP con BD. La plantilla `Services/Lgs_uploadService.php` no existe en este checkout. Sin commit ni cambios de infraestructura/autoload.

## 2026-12-14 16:59 (America/Mexico_City) · B frontend · MVP-09a: correcciones de integración
- Modificados `Controllers/Srv_ordenes.php` y `Assets/js/modulos/servicios/ordenes/{index,create}.js`.
- `page_functions_js` ahora es arreglo; enlaces de detalle y redirección usan `/srv_ordenes/show/{id}`.
- Eliminados bandera `saving` y callback `onComplete` del POST; Sys_Core administra el botón para permitir reintentos tras error.
- Verificación: `node --check` correcto en ambos JS; `php -l` Docker correcto en el controlador; `git diff --check` correcto.
- Pendiente: prueba integrada en navegador. Sin commit.

## 2026-12-14 16:44 (America/Mexico_City) · B frontend · MVP-09a
- Creados `Controllers/Srv_ordenes.php`, `Views/Srv_ordenes/{index,create}.php` y `Assets/js/modulos/servicios/ordenes/{index,create}.js`.
- Bandeja con KPIs, filtros y DataTable; alta con catálogos, búsqueda VIN, vehículo de solo lectura, aviso de OT abiertas y redirección a show.
- Modificado `Views/Template/nav_admin.php`: bloque Servicios aprobado entre Compras y Logística; permisos SRV_SERVICIOS/r y SRV_ORDENES/r; Nueva OT con SRV_ORDENES/w.
- Verificación: `php -l` Docker correcto en controlador, ambas vistas y menú; `node --check` correcto en ambos JS; `git diff --check` correcto en archivos del alcance.
- Pendiente: prueba integrada en navegador con API/sesión; show y vin se implementarán con sus vistas en B2/B3. Sin Composer, vendor, backend ni commit.

## 2026-12-14 16:43 (America/Mexico_City) · A backend · MVP-07: apertura, consulta y VIN
- Creados `Services/Srv_vinService.php` y `Services/Srv_ordenesService.php`: listados/KPIs con alcance, catálogos, VIN, checklist, detalle completo, apertura, edición, alcance y ejecución.
- Modificados `Models/Srv_vinConsultaModel.php` (consulta WMS autorizada), `Models/Srv_ordenModel.php` (usuarios activos por planta y actualización de cabecera), `contrato-api.md` (nulabilidad/P-02) y esta bitácora.
- Apertura: transacción, folio, historial abrir y auditoría; escrituras existentes bloquean OT y validan alcance/permisos/estatus; reemplazo lógico del alcance original y recálculo, sin cambiar estatus fuera del workflow.
- VIN válido = estado 2 o 3 (supuesto, P-02). Marca/modelo/año/color nulos no bloquean apertura; `vin_modelo` conserva el modelo consultado.
- Metadatos locales autorizados: 16 columnas presentes, consulta con LIMIT 30; salida en `/tmp/srv-vin-columnas.txt`. `Inv_unidadesModel.php` no existe en este checkout; se aplicó el SQL indicado por Cristian y año confirmado como `cat_anio_vin.anio`.
- Verificación: `php -l` Docker correcto en los cuatro PHP creados/modificados; `git diff --check` correcto. Sin consultas a registros de negocio ni pruebas de escritura en BD.
- Pendiente: integración Requests/controlador/rutas y pruebas funcionales API/BD; confirmar P-02. Sin commit; autoload preexistente sin modificar.

## 2026-12-14 16:18 (America/Mexico_City) · A backend · D15: prefijo Srv_ por decisión del equipo
- Renombrados archivo y clase de tres servicios y cuatro enums mediante `mv` normal; equivalencias históricas en la tabla siguiente.
- Referencias actualizadas en los siete PHP renombrados, `Models/Srv_ordenModel.php`, ambas pruebas, `estados.md`, `contrato-api.md`, esta bitácora y `AGENTS.override.md`; D15 agregada a `README.md`.
- `AGENTS.override.md` incorpora Nomenclatura por función, sin nombres anteriores, y reserva servicios de órdenes/evidencias/VIN, Requests y controlador API; URL `api/v1/service-orders` conservada.
- Verificación Docker: `php -l` correcto en los 10 PHP afectados; enums 259 comprobaciones y costos 3 casos OK, sin BD.
- Grep solicitado: nombres anteriores únicamente en la tabla histórica D15 de esta bitácora; ninguna coincidencia en los demás archivos. `git diff --check` correcto.
- Pendientes del renombrado: ninguno. Nombres reservados sin implementar; sin cambios fuera del alcance, sin commit y sin modificar autoload preexistente.

Tabla de equivalencias D15 (archivo y clase con el mismo nombre base):

| Ruta anterior | Ruta nueva |
| --- | --- |
| `Services/ServiceOrderWorkflowService.php` | `Services/Srv_flujoService.php` |
| `Services/ServiceOrderCostService.php` | `Services/Srv_costosService.php` |
| `Services/ServiceOrderPolicy.php` | `Services/Srv_permisosService.php` |
| `Enums/ServiceOrderStatusEnum.php` | `Enums/Srv_estatusEnum.php` |
| `Enums/ServiceOrderActionEnum.php` | `Enums/Srv_accionEnum.php` |
| `Enums/ServiceTypeEnum.php` | `Enums/Srv_tipoServicioEnum.php` |
| `Enums/ServiceChecklistEnum.php` | `Enums/Srv_checklistEnum.php` |

## 2026-12-14 15:52 (America/Mexico_City) · A backend · Seguridad de callbacks y ubicación de pruebas
- Modificado `Services/Srv_flujoService.php`: `transition()` descarta callbacks ajenos a `Closure`; `saveFiles()` exige `Closure` antes de ejecutar.
- Movidos con `mv` normal `test_enums.php` y `test_costos.php` a `tests/servicios/`; protección CLI como primera instrucción ejecutable y rutas de require ajustadas.
- Actualizadas las referencias de esta bitácora a la ubicación actual de ambas pruebas.
- Verificación Docker: `php tests/servicios/test_enums.php` OK (259 comprobaciones) y `php tests/servicios/test_costos.php` OK (3 casos); sin BD.
- Verificación Docker: `php -l` correcto en el workflow y ambas pruebas; `git diff --check` correcto.
- Verificación adicional con PHP local y dobles: 64 comprobaciones del workflow y 8 de seguridad de callbacks en `/tmp/mrp_test_callback_security.php`, sin BD.
- Pendientes de estas correcciones: ninguno. Sigue pendiente integrar Requests/API y archivos; sin commit.

## 2026-12-14 15:44 (America/Mexico_City) · A backend · Costos y workflow de OT
- Creados `Services/Srv_costosService.php`, `Services/Srv_flujoService.php` y `tests/servicios/test_costos.php`.
- Modificados `Models/Srv_alcanceModel.php` (solo `resolveExtra`, con fecha SQL) y esta bitácora; enums y política reutilizados.
- Workflow: conexión compartida, bloqueo de OT, alcance/permisos/transición, condiciones, historial y auditoría atómicos; costos recalculados al autorizar adicionales y cerrar.
- Callback de inspección/calidad: `(int $idinspeccion, array &$rutas)` devuelve `['ids_evidencia' => int[], 'rutas' => string[]]`; anexa rutas nuevas al escribirlas para limpiar incluso si lanza una excepción.
- Verificación: lint Docker de los 4 PHP modificados correcto; `docker exec mrp-app php tests/servicios/test_costos.php`: 3 casos OK, sin BD.
- Verificación adicional: 64 comprobaciones con dobles en memoria en `/tmp/mrp_test_workflow.php`, ejecutadas con PHP local; incluyen rollback, limpieza, PDI del dictamen y paginación de 501 actividades; sin BD.
- Pendiente: integrar Requests/API y servicio de archivos siguiendo el callback; comprobar integración real posteriormente. Sin consultas de BD, cambios compartidos ni commit.

## 2026-12-14 15:30 (America/Mexico_City) · A backend · Corrección de firma autorizada
- Modificados `Enums/Srv_accionEnum.php`, `tests/servicios/test_enums.php` y esta bitácora.
- Renombrado el método de orígenes a `fromStatuses(): array`, incluidos `allowedFor()` y todos sus usos; `from()`/`tryFrom()` permanecen nativos, sin sobrescribir ni envolver.
- Verificación: `docker exec mrp-app php -l` correcto en ambos PHP modificados; `docker exec mrp-app php tests/servicios/test_enums.php` OK, 259 comprobaciones sin BD.
- Confirmados 14 acciones, 10 estatus y 8 orígenes de cancelar; 3 transiciones válidas y 3 inválidas, matriz completa, checklists y conversiones nativas válidas e inválidas.
- Resuelto el bloqueo de la entrada anterior. Pendiente únicamente el TODO VIN de marca/modelo/color ya registrado; sin cambios en RoleEnum ni commit.

## 2026-12-14 15:26 (America/Mexico_City) · A backend · Enums, política y modelos
- Creados `Enums/Srv_estatusEnum.php`, `Srv_accionEnum.php`, `Srv_tipoServicioEnum.php` y `Srv_checklistEnum.php`.
- Creados `Services/Srv_permisosService.php`, `Models/Srv_{orden,alcance,inspeccion,evidencia,vinConsulta}Model.php` y `tests/servicios/test_enums.php`.
- Verificación: `docker exec mrp-app php -l` correcto en los 11 archivos PHP nuevos.
- Bloqueo de ejecución: PHP reserva `from()` en enums respaldados por string; la prueba falla al cargar `Srv_accionEnum`. Pendiente decidir el cambio de firma solicitado a Cristian.
- TODO VIN: confirmar la relación completa de marca/modelo/color con WMS y catálogos; por ahora `findByVin()` devuelve solo `numero_serie`, comparado contra un parámetro.
- Sin consultas a BD ni cambios en RoleEnum; pendiente completar la prueba tras resolver la firma.

## 2026-12-14 · Preparación (Cristian)
- Rama `feature/servicios-mvp` desde `dev`. Contexto del módulo en `Docs/desarrollo/servicios/`.
- Tablas creadas con `migrations/srv_001_ddl.sql`; módulos y permisos con `srv_002_modulos_permisos.sql`; constantes `SRV_SERVICIOS` y `SRV_ORDENES` en Config.

## 2026-12-14 · Hallazgo de BD (Cristian)
- Cotejamientos mixtos: `rol` usa utf8mb4_swedish_ci; las variables de MySQL 8, utf8mb4_0900_ai_ci; las tablas srv_, utf8mb4_general_ci.
- Al comparar o hacer JOIN entre columnas de texto de tablas distintas (p. ej. vin contra wms_numeros_series.numero_serie), usa `COLLATE utf8mb4_general_ci` en la comparación o compara contra un parámetro. Los JOIN por ID numérico no tienen problema.

## Cierre del MVP2: pendientes
El PR del MVP2 ya está integrado en `main`.

1. **Migraciones:** confirmar con Carlos quién corre `srv_001` a `srv_004` y define las constantes en staging y producción, y cuándo se publica `main`. Sin las migraciones, al publicar fallan la apertura de OT, la bandeja, el detalle y la pantalla de Catálogos; sin la constante `SRV_CATALOGOS`, falla Catálogos. Pasos en `habilitacion.md`.
2. **Staging:** caso 15 de `guion-pruebas.md`: una OT sin `config_servicio` da 409 al dictaminar y se repara al volver a correr `srv_003`.
3. **CAT-14:** sin prueba de concurrencia (editar un tipo mientras otro usuario abre una OT).
4. **Avisos a Carlos, ajenos al módulo:**
   - `Models/UsuariosModel.php`: al `UPDATE` le falta `SET` cuando se cambia la contraseña de un usuario.
   - `Sys_Core.Format.toDate()` muestra un día antes las fechas sin hora; revisar Requisiciones y Cuentas por pagar.
   - Zona horaria de MySQL y PHP: en local, `created_at` se guarda en UTC.
   - Hallazgos de seguridad: reportados por mensaje directo.
5. **Alejandro:** definir los tipos de servicio iniciales desde la pantalla de Catálogos.
6. **Plugin:** en `/checklist-precommit`, cambiar la regla de PR a `staging` por PR a `main`.
7. **Limpieza local:** ramas `feature/servicios-mvp`, `feature/servicios-catalogos` y `respaldo/servicios-mvp-15dic`, stash "config local" y capturas con VIN.

## 2026-12-28 · Bloqueos compartidos
Se sustituyó FOR SHARE por LOCK IN SHARE MODE en nueve consultas para MariaDB 12.3 y MySQL 8.
El bloqueo del consumo agrupado permanece dentro de la subconsulta. Se actualizaron comentarios y pruebas.
Las cuatro suites PHP pasaron con 1165 comprobaciones sin BD. Queda pendiente validar el bloqueo en MariaDB.

## 2026-12-29 · MVP8-01, costo real
Se habilitaron las rutas y la consulta por lotes con alcance de OT, fechas de México y costos registrados. El XLSX usa ZipArchive y hojas temporales. Se documentaron la captura manual y el alcance propio.
La suite de costo real validó el XML de ambas hojas y generó /tmp/costo-real-ejemplo.xlsx en mrp-app. Pendientes la apertura en Excel y la comparación entre motores.

## 2026-12-29 · MVP8-02, pantalla de costo real
Se agregó la vista de Indicadores y el filtro de plantas por nombre. El alcance propio conserva el filtro por usuario y permite elegir entre sus plantas. Solo el alcance de planta fija el selector.
Pasaron 13 suites PHP sin BD y cinco suites JS sin HTTP. Se agregó el enlace directo a Indicadores con SRV_ORDENES r y se probaron la respuesta JSON de éxito y la descarga de Excel como Blob. Queda pendiente la prueba en navegador.

## 2026-12-29 · D92, Indicadores de gerencia
La pantalla y las tres rutas de costo real exigen SRV_ORDENES r y SRV_TARIFAS r. El menú usa SRV_TARIFAS r porque data-permiso admite alternativas. Se conservó la defensa de la casilla de mano de obra.
Las pruebas confirmaron 403 al faltar cualquiera de los permisos y tres rubros con ambos. Pasaron 13 suites PHP sin BD y cinco JS sin HTTP. Pendiente la prueba en navegador.

## 2026-12-30 · Cierre documental MVP8-01/02
Se documentaron las tres rutas, los 14 casos de aceptación y la habilitación de gerencia según D92. El README ya incluía la especificación. Queda pendiente ejecutar el guion en ambos motores.

## 2026-12-30 · Habilitación y numeración de MVP8
Se retiró el paso manual de Composer tras verificar el autoload por ruta en la demo. Horas extra corresponde a MVP8-03 y notificaciones a MVP8-04. El guion usa identificadores CR para distinguir los casos de costo real de las actividades del MVP.

## 2026-12-31 · MVP8-03, horas extra

Se incorporaron `srv_012`, el factor configurable y las operaciones de Bandeja, Agenda, Ejecución y Costos. El coordinador puede corregir o agregar trabajo cerrado con una marca o un corte. Se conserva el factor aprobado al corregir el horario. El cierre se bloquea con pendientes. El Excel muestra el importe completo de las extras en Detalle.

Se agregó `origen_extra` a la respuesta de Bandeja para bloquear los tramos definidos por el coordinador. Se actualizaron D89, el contrato, el guion HE-01 a HE-13 y la habilitación. Las cuatro rutas se prepararon en un diff independiente.

Pasaron 13 suites PHP sin BD con 3,337 comprobaciones y casos y seis suites JS sin HTTP con 272 comprobaciones. Cristian informó que `srv_012` está aplicada en local. Quedan pendientes la prueba en navegador, la concurrencia y la verificación de migración y reversa en ambos motores.

## 2026-12-31 · MVP8-03, corrección desde Ejecución

La OT y Agenda comparten el formulario de corrección. El detalle identifica actividades y tramos propios para limitar las acciones. Agenda incluye las extras pendientes. Se verificaron los tres mensajes de autorización en dictamen, corrección y captura.

Pasaron 13 suites PHP sin BD con 3,341 comprobaciones y casos y seis suites JS sin HTTP con 286 comprobaciones. Queda pendiente la prueba en navegador.
