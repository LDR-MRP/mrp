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
Barra de título: 15px, 600, mayúsculas. Folio: 22px, 600 (`srv-folio`). Valor de indicador: 20px, 600. Etiqueta de indicador: 11px, 600, mayúsculas. Cuerpo: 13px. VIN: monoespaciada (`srv-mono`).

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

## Barra de avance e indicadores
- Avance del flujo: `<ol class="srv-avance">` con un `<li>` por estatus; `srv-hecho` (`#0a8f7c`), `srv-actual` (`#f0a030`, con `aria-current="step"`) y pendiente (`#e9ebec`). La OT cancelada solo lleva su chip, sin barra.
- Indicadores: `srv-indicadores` con `srv-indicador`, `srv-indicador-icono` (opcional), `srv-indicador-etiqueta`, `srv-indicador-valor` y `srv-indicador-nota`. Avisos: `srv-aviso-curso` y `srv-aviso-peligro`. Barra de progreso: `srv-barra` (y `srv-excede` si rebasa lo estimado).

## Calendario de la agenda
Eventos: `srv-evento` con `srv-evento-programada`, `srv-evento-empalme` o `srv-evento-terminada` (colores de los chips). Los botones del calendario conservan el estilo de la plantilla, que los define con `!important`.
