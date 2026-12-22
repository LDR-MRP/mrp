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
- Checklists: título del checklist en `srv-item-titulo` ("Checklist de inspección inicial" o "…final"); opciones con etiqueta (OK, Con observación, Aprobado, Rechazado). La respuesta negativa muestra debajo el campo "Fotos de {reactivo} (de 1 a 3)". Avisos de bloqueo (sin tipos disponibles en Nueva OT, checklist faltante en Catálogos): `alert alert-warning`, con `.text()`.
- Inspección y dictámenes guardados: tabla por reactivo (`srv-tabla`) con chip de resultado (OK y Aprobado en `srv-chip-hecho`, Con observación en `srv-chip-curso`, Rechazado en `srv-chip-cancelado`), comentario y miniaturas `srv-miniatura` dentro de `srv-miniaturas` que abren la evidencia; un archivo que no es imagen (PDI) va como enlace. Encabezado "Inspección inicial · fecha · usuario"; observaciones y fotos generales debajo.
- Datos generales de la OT en `srv-lectura`, con "Editar datos" que abre un modal. Alcance: cada actividad en `srv-item` con Actividad, Horas estimadas y Mano de obra (estimado) en una fila (apilados en móvil) y sus materiales en una `srv-tabla` con subtotales y total (`srv-actividad-total`); sin estatus o permiso para editar, solo tablas de lectura. Sin captura de materiales de uso general (D41): los generales que la OT ya tenga se ven en lectura con la nota "Materiales de uso general (registro anterior)" (en Ejecución conservan la captura de consumo) y los adicionales se muestran en su sección cuando existen. El botón "Solicitar adicional" se restablece según las acciones permitidas (D68). `srv-tabla-marco` lleva `position: relative` para contener el texto oculto de las columnas sin título.
- Dictamen de calidad (bloque 7, D42): un solo botón primario "Dictamen de calidad". En el modal, chip de resultado derivado del checklist: Pendiente (`srv-chip-info`), Aprobada (`srv-chip-hecho`) o Rechazada (`srv-chip-cancelado`). Guardar va deshabilitado con "Completa el checklist" mientras esté Pendiente; cambia a "Aprobar calidad" (`srv-btn-primario`) o a "Rechazar calidad" (`srv-btn-peligro`).

## Barra de avance e indicadores
- Avance del flujo: `<ol class="srv-avance">` con un `<li>` por estatus; `srv-hecho` (`#0a8f7c`), `srv-actual` (`#f0a030`, con `aria-current="step"`) y pendiente (`#e9ebec`). La OT cancelada solo lleva su chip, sin barra.
- Indicadores: `srv-indicadores` con `srv-indicador`, `srv-indicador-icono` (opcional), `srv-indicador-etiqueta`, `srv-indicador-valor` y `srv-indicador-nota`. Avisos: `srv-aviso-curso` y `srv-aviso-peligro`. Barra de progreso: `srv-barra` (y `srv-excede` si rebasa lo estimado).

## Calendario de la agenda
Eventos: `srv-evento` con `srv-evento-programada`, `srv-evento-empalme` o `srv-evento-terminada` (colores de los chips). Los botones del calendario conservan el estilo de la plantilla, que los define con `!important`.
- Textos de la revisión de tiempos (bloque 7, D44): pestaña y KPI "Tiempos por validar", enlace "Validar en la agenda", estado y motivo por omisión "Por validar". En código, API y base sigue llamándose "tramo por revisar" (`por_revisar`).

## Proveedores y tarifas (MVP4, bloque 4a)
- Catálogos: pestañas principales srv-tabs para Tipos de servicio (#servicios) y Proveedores externos (#proveedores). En Proveedores externos, lista lateral srv-tipos con chip de estado y conteo de proveedores activos; a la derecha, detalle del tipo, acciones según permisos y tabla de sus proveedores con búsqueda por razón social o RFC. El alta de proveedor preselecciona el tipo activo del detalle y el RFC se convierte a mayúsculas.
- Tarifas: tarjetas de Técnicos elegibles y Periodos. Mostrar salario neto, periodo y tarifa por hora solo en esta pantalla, con chips Activo, Inactivo y Sin configurar (srv-chip-curso). Historial en modal con tabla de versiones.
- Aviso visible sobre la tarifa congelada al asignar. El formulario de horas muestra una vista previa del número de técnicos afectados en todas las plantas antes de confirmar el cambio.
- Reutilizar srv-card, srv-tabla, srv-btn y la escala D43. Acceso y acciones requieren los permisos del módulo correspondiente.

## Actividades técnicas y externas (MVP4, bloque 4b)
- Alcance y adicional: selector de ejecutor Técnico/Proveedor; proveedor activo, importe "Cotización" y campos técnicos, sin horas de proveedor. La cotización se adjunta a la actividad guardada; chips srv-chip-hecho y srv-chip-curso indican documento cargado o faltante.
- En lectura, mostrar Ejecutor con nombre del técnico o razón social y RFC del proveedor, congelados al autorizar. En ejecución externa, inicio, fin, observaciones e importe real de factura; sin tramos ni captura de horas.
- Avisos alert-warning antes de autorizar sin cotización y cerrar sin factura o importe. La factura también puede adjuntarse y capturarse en Calidad y Liberada. En Evidencias mostrar documento y actividad.
- Costos: mano de obra, servicios externos, materiales y total en tarjeta lateral, KPI y cierre. Importe nulo como raya con ayuda "Restringido"; tarifa por hora solo si la API la incluye. Los adicionales usan los controles de autorización y rechazo existentes.
