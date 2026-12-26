# Guía visual — Módulo de Servicios

Estilos del módulo en `Assets/css/modulos/servicios/servicios.css`. Todas las clases llevan el prefijo `srv-` y se aplican dentro de `.srv-modulo`, para no chocar con la plantilla. La tipografía es la de la plantilla (Poppins) y los iconos son `ri-`.

## Cargar el CSS en una vista nueva
El CSS se carga desde la propia vista, sin tocar `header_admin`, `footer_admin` ni `nav_admin`:

```php
<?php headerAdmin($data); ?>
<link rel="stylesheet" href="<?= base_url(); ?>/Assets/css/modulos/servicios/servicios.css">
<div class="main-content srv-modulo"><div class="page-content"><div class="container-fluid">
    <div class="srv-titulo d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h4>Título de la pantalla</h4>
        <nav aria-label="Ruta"><ol class="breadcrumb">
            <li class="breadcrumb-item">Servicios</li>
            <li class="breadcrumb-item active" aria-current="page">Título de la pantalla</li>
        </ol></nav>
    </div>
    <!-- contenido -->
</div></div></div>
<?php footerAdmin($data); ?>
```

## Colores
| Uso | Valor |
| --- | --- |
| Fondo de la página | `#f3f3f9` |
| Tarjeta | blanco, borde `#e9ebec`, radio 4px, sombra `0 1px 2px rgba(56,65,74,.15)` |
| Encabezado de tabla y bloque de captura | `#f3f6f9` |
| Texto / secundario / tenue | `#212529` / `#495057` / `#5f666d` (`srv-tenue`; no usar uno más claro) |
| Principal / al pasar el cursor | `#1b74a8` / `#16618c` |
| Peligro (texto / borde) | `#b42f1d` / `#e3a59c` |

`#1b74a8` y `#5f666d` sustituyen a `#1f7fb8` y `#6c757d`, que no alcanzaban el contraste AA.

## Tipografía
Barra de título: 15px, 600, mayúsculas. Folio: 22px, 600 (`srv-folio`). Valor de indicador: 20px, 600. Etiqueta de indicador: 12px, 600, mayúsculas. Cuerpo: 14px. VIN: monoespaciada (`srv-mono`).
- Escala tipográfica del módulo (bloque 7, D43), con variables en `.srv-modulo`: `--srv-fs-base` 14px (cuerpo, tablas, pestañas, tarjetas laterales, formularios, modales y `legend`); `--srv-fs-sm` 13px (texto secundario: VIN y meta, notas de indicador, "Cargado…", notas de celda, breadcrumb, leyenda, avance de estatus, eventos del calendario, tabla de Costos del detalle y títulos de sección en mayúsculas); `--srv-fs-xs` 12px (etiquetas en mayúsculas de indicador y de captura, chips y avance en móvil). Botones (13px; bandeja 15px), valores de indicador y títulos conservan su tamaño fijo. Usa las variables en reglas nuevas; no fijes `font-size` en px para texto de cuerpo.

## Chips de estatus (`srv-chip` + variante)
| Variante | Fondo / texto | Estatus |
| --- | --- | --- |
| (sin variante) | `#f3f6f9` / `#495057` | registrada; sin iniciar, inactivo |
| `srv-chip-info` | `#e6f3fb` / `#16618c` | inspeccionada, autorizada, en_calidad; tipo de servicio |
| `srv-chip-curso` | `#fef4e4` / `#8a5300` | por_autorizar, en_proceso, adicional_por_autorizar; trabajando, en pausa |
| `srv-chip-hecho` | `#e3f4f1` / `#0a6b5d` | liberada, finalizada; terminada, activo, disponible |
| `srv-chip-cancelado` | `#fbe9e7` / `#b42f1d` | cancelada; atrasada |

El texto del chip sale de la API (`estatus_label`, `tipo_servicio_label`) y siempre entra con `.text()`.

## Botones (`btn srv-btn` + variante)
| Variante | Uso |
| --- | --- |
| `srv-btn-primario` | Acción principal: fondo `#1b74a8`, texto blanco |
| (sin variante) | Secundario: contorno `#1b74a8` |
| `srv-btn-peligro` | Cancelar, inactivar, quitar: texto `#b42f1d`, borde `#e3a59c`; en `srv-acciones` va al final |
| `srv-btn-terminar` | Terminar en la bandeja del técnico: `#0a6b5d` sobre `#e3f4f1` (5.6:1), borde `#0a8f7c`, separado 16px de los demás |

Qué botones aparecen lo decide la API (`acciones_permitidas`, `acciones`); la variante es solo estilo. En móvil, botones, pestañas y campos miden al menos 44px; los de la bandeja del técnico, 48px en cualquier pantalla.

## Tarjetas, tablas y pestañas
- Tarjeta: `srv-card` con `srv-card-titulo` y `srv-card-body`. Dentro, `srv-item` para actividades, inspecciones y opciones. Sin bordes laterales de color ni degradados.
- Bloque de captura dentro de una tarjeta: `srv-captura` con `srv-captura-titulo`. Datos de solo lectura: `srv-lectura` o `srv-datos` (`<dl>`).
- Tabla: `table srv-tabla` dentro de `table-responsive srv-tabla-marco`. Fila inactiva: `srv-fila-inactiva`. En tablas de DataTables se omite `srv-tabla-marco`.
- Pestañas: `nav srv-tabs` (subrayado de 2px `#1b74a8`, activa en 600) y paneles `srv-panel`. Dentro de una tarjeta con padding: añadir `srv-tabs-interna`.
- Checklists: Inspección inicial tiene un encabezado con ayuda y contador de reactivos obligatorios pendientes, tarjeta con borde y nombre en negrita (asterisco si obligatorio), selector y comentario en una fila en escritorio y apilados en móvil. Fotos generales y por reactivo muestran obligatoriedad junto al campo, miniaturas de selección local con ampliación en el visor y botón Quitar; Registrar inspección al final a la derecha. Dictamen conserva su título de checklist y etiquetas (Aprobado, Rechazado). La respuesta negativa muestra debajo el campo "Fotos de {reactivo} (de 1 a 3)". Avisos de bloqueo (sin tipos disponibles en Nueva OT, checklist faltante en Catálogos): `alert alert-warning`, con `.text()`.
- Inspección y dictámenes guardados: tabla por reactivo (`srv-tabla`) con chip de resultado (OK y Aprobado en `srv-chip-hecho`, Con observación en `srv-chip-curso`, Rechazado en `srv-chip-cancelado`), comentario y miniaturas `srv-miniatura` dentro de `srv-miniaturas` que abren el visor modal de imágenes; un PDF (PDI) va como enlace en pestaña nueva. Encabezado "Inspección inicial · fecha · usuario"; observaciones y fotos generales debajo. El visor se reutiliza también en Cierre/Evidencias, cotizaciones y facturas: imagen contenida, nombre y metadatos disponibles, anterior/siguiente dentro del grupo (flechas del teclado), descarga autorizada, estado de carga/error y cierre con Esc.
- Datos generales de la OT en `srv-lectura`, con "Editar datos" que abre un modal. Alcance: cada actividad en `srv-item` con Actividad, Horas estimadas y Mano de obra (estimado) en una fila (apilados en móvil) y sus materiales en una `srv-tabla` con subtotales y total (`srv-actividad-total`); sin estatus o permiso para editar, solo tablas de lectura. En OT históricas, los generales que la OT ya tenga se ven en lectura con la nota "Materiales de uso general (registro anterior)" y en Ejecución conservan la captura de consumo (D41/D77). En OT nuevas, los materiales se operan por almacén (D70). Los adicionales se muestran en su sección cuando existen, y "Solicitar adicional" según acciones permitidas (D68). `srv-tabla-marco` lleva `position: relative` para contener el texto oculto de las columnas sin título.
- Dictamen de calidad (bloque 7, D42): un solo botón primario "Dictamen de calidad". En el modal, chip de resultado derivado del checklist: Pendiente (`srv-chip-info`), Aprobada (`srv-chip-hecho`) o Rechazada (`srv-chip-cancelado`). Guardar va deshabilitado con "Completa el checklist" mientras esté Pendiente; cambia a "Aprobar calidad" (`srv-btn-primario`) o a "Rechazar calidad" (`srv-btn-peligro`).

## Barra de avance e indicadores
- Avance del flujo: `<ol class="srv-avance">` con un `<li>` por estatus; `srv-hecho` (`#0a8f7c`), `srv-actual` (`#f0a030`, con `aria-current="step"`) y pendiente (`#e9ebec`). La OT cancelada solo lleva su chip, sin barra.
- Indicadores: `srv-indicadores` con `srv-indicador`, `srv-indicador-icono` (opcional), `srv-indicador-etiqueta`, `srv-indicador-valor` y `srv-indicador-nota`. Avisos: `srv-aviso-curso` y `srv-aviso-peligro`. Barra de progreso: `srv-barra` (y `srv-excede` si rebasa lo estimado).

## Calendario de la agenda
Eventos: `srv-evento` con `srv-evento-programada`, `srv-evento-empalme` o `srv-evento-terminada` (colores de los chips). Los botones del calendario conservan el estilo de la plantilla, que los define con `!important`.
- Textos de la revisión de tiempos (bloque 7, D44): pestaña y KPI "Tiempos por validar", enlace "Validar en la agenda", estado y motivo por omisión "Por validar". En código, API y base sigue llamándose "tramo por revisar" (`por_revisar`).

## Proveedores y tarifas (MVP4, bloque 4a)
- Catálogos: tipos de servicio, campos y reactivos con sus controles srv-tabs, srv-tipos y chips de estado. La administración de proveedores se realiza en el módulo de Proveedores.
- Tarifas: tarjetas de Técnicos elegibles y Periodos. Mostrar salario neto, periodo y tarifa por hora solo en esta pantalla, con chips Activo, Inactivo y Sin configurar (srv-chip-curso). Historial en modal con tabla de versiones.
- Aviso visible sobre la tarifa congelada al asignar. El formulario de horas muestra una vista previa del número de técnicos afectados en todas las plantas antes de confirmar el cambio.
- Reutilizar srv-card, srv-tabla, srv-btn y la escala D43. Acceso y acciones requieren los permisos del módulo correspondiente.

## Actividades técnicas y externas (MVP4, bloque 4b)
- Alcance y adicional: selector Técnico/Proveedor, técnico elegible y mano de obra calculada según tarifa vigente con permiso D62; proveedor muestra importe de cotización y lo registra con el archivo. Campos técnicos sin horas de proveedor. El buscador compartido de proveedores recibe la URL según la OT o almacén. Al enfocar vacío presenta frecuentes; desde dos caracteres busca con espera breve y descarta respuestas anteriores. Cada opción muestra razón social, nombre comercial y RFC con .text(), e ID como texto. Sin coincidencias, mostrar “Solicita el alta en el módulo de Proveedores”.
- Alcance original en inspeccionada admite “Proveedor pendiente”. Mientras esté pendiente, deshabilitar Cargar cotización con la ayuda “Elige el proveedor primero”. Antes de autorizar se muestra identidad actual; si no es elegible, aviso “El proveedor ya no es elegible; elige otro”. En adicionales externos la selección es obligatoria al solicitar. Los chips srv-chip-hecho y srv-chip-curso indican cotización cargada o faltante.
- En lectura, mostrar Ejecutor con nombre del técnico o razón social y RFC del proveedor, congelados al autorizar, sin buscador tras la autorización. En ejecución externa, inicio, fin, observaciones e importe real de factura; sin tramos ni captura de horas.
- Avisos alert-warning antes de autorizar sin cotización y cerrar sin factura o importe. La factura también puede adjuntarse y capturarse en Calidad y Liberada. En Evidencias mostrar documento y actividad.
- Costos: mano de obra, servicios externos, materiales y total en tarjeta lateral, KPI y cierre. Importe nulo como raya con ayuda "Restringido"; tarifa por hora solo si la API la incluye. Los adicionales usan los controles de autorización y rechazo existentes.

## Almacén de insumos (MVP6)

- Pantalla Almacén en el menú Servicios, visible con `SRV_ALMACEN r`. Usar `srv-tabs` para Existencias (pestaña inicial), Vales, Por surtir, Kárdex y Configuración. Las seis secciones de Configuración usan `srv-tabs-interna`: Almacenes, Insumos, Unidades, Centros de consumo, Motivos y % de variación. Las tablas y los modales reutilizan `srv-tabla`, `srv-tabla-marco`, `srv-card` y `srv-btn`; las acciones se habilitan según r/w/u/d.
- Configuración muestra clave, descripción o nombre, estado y unidad según el catálogo. Chips Activo/Inactivo y baja lógica mediante las acciones de estado. Responsable y receptor se presentan por nombre completo; el buscador consulta desde dos caracteres, muestra cantidad de resultados y conserva la selección al buscar. Planta del almacén y centro es de lectura al editar. Niveles y conversiones se administran desde el detalle correspondiente.
- Motivos: agrupar por Entradas (+) y Salidas (−), con badge verde para ajustes de entrada y rojo para salidas (incluidas devoluciones a proveedor). Mostrar nombre, estado y tipo de movimiento; detalle con Requiere comentario Sí/No. La clave interna aparece en el formulario de alta con su ayuda de identificador. Los vales muestran nombres de motivos y conservan el filtro por tipo.
- Existencias: selector de almacén, búsqueda por insumo, botón Actualizar e indicadores filtrables. La tabla incluye cantidad, valor total, costo promedio ponderado, mínimo, reorden, máximo y estado. Usar el chip con etiqueta de la siguiente tabla, de modo que el color acompañe el estado en texto.

| Semáforo | Clase |
| --- | --- |
| Sin existencia / Bajo mínimo | `srv-chip-cancelado` |
| Reorden / Sobre máximo | `srv-chip-curso` |
| Normal | `srv-chip-hecho` |
| Sin nivel | `srv-chip-info` |

- Vales: filtros por almacén, insumo, tipo y fechas, tabla con folio y detalle del vale, y botón Cargar más cuando hay cursor. Nuevo vale (`srv-btn-primario`) abre el formulario de los siete tipos sin OT, muestra campos del tipo seleccionado, unidades de captura, cantidades y costo cuando aplica, y vista previa de conversión. El aviso de variación presenta promedio anterior, promedio resultante y umbral, con confirmación explícita. El reverso se solicita mediante modal con motivo cuando lo permite el tipo y el permiso `SRV_ALMACEN u`. Compra y devolución a proveedor usan el buscador compartido en el contexto del almacén seleccionado; cambiar almacén limpia la selección. El detalle presenta la razón social congelada del vale.
- Detalle de vale: título con tipo y folio, badge Aplicado/Reversado, vínculo al original o reverso, datos en cuadrícula etiqueta/valor y registrador. Partidas alineadas a la derecha, importes y costos a dos decimales, cantidades compactas con unidad, captura/factor cuando hay conversión, saldos posteriores con ayuda y total firmado (neto para traspaso). Traspasos agrupan partidas por almacén. Confirmación de reverso muestra folio e importe.
- Fechas: sellos UTC de MySQL se presentan en America/Mexico_City con dd/mm/aaaa HH:mm; las marcas locales capturadas de agenda, tiempos y ejecución conservan hora y reciben el mismo formato. Fechas de compromiso sin hora se presentan dd/mm/aaaa.
- Kárdex: selector de almacén e insumo, acceso también desde Existencias, tabla con fecha, folio, tipo, afectaciones y saldos históricos. Cargar más según cursor. Los traspasos muestran origen y destino, y el detalle conserva la unidad de captura y su factor.
- Formato compartido en `Assets/js/modulos/servicios/inventario/utils.js` para Almacén y OT. Usar `es-MX`, signo `$` y dos decimales en importes y valores (`$1,234.50`), cuatro decimales en costos unitarios y promedios (`$12.3456`), y cantidades con la precisión de su unidad y su clave (`1.250 L`, `3 PZA`). Valores ausentes se muestran con raya. Los controles de captura conservan su valor original para enviar al API; el formato se aplica a la presentación. La búsqueda de usuarios y los UUID de los formularios se reutilizan desde la misma utilidad.

### Materiales de OT con almacén

- En `materiales_historicos=0`, Alcance y Solicitar adicional presentan autocompletado de insumos activos por clave o descripción desde dos caracteres con debounce y descarte de respuestas previas, unidad base de solo lectura, cantidad estimada, costo de planta y subtotal calculados. Cuando no hay existencia muestra "Sin costo en planta" y un aviso en el resumen sin impedir guardar. El alcance actualiza los totales y el panel Costos en vivo.
- Ejecución tiene un título, la asignación técnica de lectura durante `autorizada` y captura de inicio externo disponible desde ese estatus (D84). El técnico inicia desde Bandeja y las tarjetas de actividad técnica o externa agrupan las etiquetas y valores de lectura en dos columnas (`srv-ejecucion-lectura`). Materiales de almacén con `SRV_ORDENES r` presenta una tabla por insumo, con grupos Cantidad e Importe, columnas numéricas uniformes alineadas a la derecha y total de importes. Utiliza cantidades compactas con su unidad e importes de dos decimales del almacén. Con consumo neto cero en cantidad e importe, Real y Desviación muestran raya; con consumo real, la desviación positiva incluye signo + y es roja, la negativa verde y la igual a cero es neutra. La tabla de captura manual de material se oculta. Las actividades técnicas y externas mantienen sus controles de ejecución de MVP4.
- La tabla de consumo de la OT es de solo lectura; debajo aparece «Las salidas y devoluciones se registran en Almacén» y, con `SRV_ALMACEN r`, enlace a Por surtir filtrado por el folio y con el detalle de la OT.
- Por surtir (D85): filtro por folio, planta y modo (Por surtir, Adicional por autorizar, Por devolver), lista paginada de OT y detalle de estimado/entregado/devuelto/pendiente, tolerancia y máximo por insumo. Con `SRV_ALMACEN w`, botones Registrar salida y Registrar devolución según D74. Modal de salida ofrece almacenes activos de planta, existencias, receptor, insumos autorizados, unidad base o alterna y cantidad; el excedente dentro de la tolerancia requiere comentario. Devolución ofrece líneas de origen con saldo pendiente y almacén original. Cada formulario conserva UUID durante reintentos; al éxito refresca bandeja y detalle.
- En el modal de cierre de una OT nueva con consumo neto cero, mostrar la casilla obligatoria «Confirmo que esta OT no consumió materiales». Si hay consumo real, el modal conserva los controles de cierre habituales sin casilla adicional. En OT históricas, conservar la presentación de alcance, ejecución manual y cierre previa a MVP6.
