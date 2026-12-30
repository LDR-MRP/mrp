# Indicador de costo real (MVP8-01 y MVP8-02)

Especificación para implementar el primer indicador del módulo de Servicios.
Decisiones de origen: **D90**, **D91** y **D92** (29-dic-2026). Complementa a D46, D48,
D52-D67, D77 y D81 de `README.md`.

## 1. Objetivo

Mostrar **cuánto costó realmente cada servicio terminado** en un periodo, con la
opción de ver los rubros por separado o sumados, agrupar por OT, tipo de
servicio y modelo del vehículo, y exportar a Excel.

Es el primer indicador del módulo. El diseño debe permitir agregar otros
indicadores (costo de la no calidad, eficiencia, etc.) como piezas nuevas, sin
rehacer el endpoint ni la pantalla.

## 2. Definiciones

| Concepto | Definición |
|---|---|
| **Costo real de una OT** | Suma de los rubros elegidos por el usuario. |
| **Materiales** | Salidas a OT menos devoluciones de OT (`srv_tra_alm_lineas.importe`, signos según `Srv_alcanceModel::getConsumption()`). En OT históricas (`materiales_historicos = 1`, D77): `srv_tra_materiales.cantidad_consumida × costo_unitario_real`. |
| **Mano de obra interna** | Se suma el `costo_real` guardado en cada actividad técnica vigente (`estado != 0`), igual que en Costos de la OT. Con tramos, el importe registrado refleja el trabajo terminado y la tarifa congelada (D48). Sin tramos, la captura de horas o costo activa la marca `mano_obra_manual`. El indicador solo cuenta tramos para esa marca y conserva el importe registrado, incluso en reprocesos. |
| **Servicios externos** | `srv_tra_actividades.costo_real` de actividades con `tipo_ejecutor = 'proveedor'` (factura, D46). |
| **Fecha del periodo** | Fecha de cierre de la OT (`srv_tra_historial`, acción `cerrar`) o de cancelación (acción `cancelar`). Cada OT cuenta **una sola vez**, con su costo completo, en el periodo de esa fecha. |
| **Modelo** | Copia del modelo guardada en la OT al abrirse (`vin_modelo`). Si es `NULL`, se agrupa como **"Sin modelo"**. |

**Fuente única del cálculo:** reutilizar `Srv_costosService::calculate()` (la que
usan `Srv_ordenesService::costs()` e `inventoryConsumption()`), adaptada para
leer **por lote**. Prohibido duplicar la fórmula en otro lugar.

## 3. Qué OT entran

| OT | Regla |
|---|---|
| Finalizadas | Entran. |
| Canceladas | Entran **por defecto**, con marca "Cancelada". Filtro para excluirlas. Conservan sus costos (D4). |
| Históricas (D77) | Entran, con marca "Materiales de captura manual". |
| Abiertas (cualquier otro estatus) | **No entran**: su costo aún puede cambiar. |

## 4. Selección de rubros

- Tres casillas: **materiales**, **mano de obra interna** y **servicios externos**.
- El usuario elige **cualquier combinación** (1, 2 o los 3). Al menos uno.
- El **total** es la suma de los rubros elegidos. Tarjetas, tabla, resumen y
  Excel usan siempre la misma selección.

## 5. Permisos y alcance

| Regla | Detalle |
|---|---|
| Acceso de gerencia (D92) | La pantalla, la consulta, los filtros y el Excel requieren simultáneamente `SRV_ORDENES r` y `SRV_TARIFAS r`. Si falta cualquiera, el servidor responde 403 antes de validar los rubros. |
| Menú | El enlace usa `SRV_TARIFAS r` porque `data-permiso` interpreta una lista como alternativas. El servidor comprueba ambos permisos. |
| Rubros | Los usuarios autorizados reciben los tres rubros. La pantalla conserva la desactivación de mano de obra si el catálogo no la incluye. |
| Alcance por planta | D81: `scopeFilters()` en las consultas por lote; total = todas las plantas; planta = planta del usuario; propio = OT con `usuarioid` del usuario autenticado, como en el listado de OT. Filtrar **antes** de agrupar y exportar. |

## 6. Filtros

| Filtro | Regla |
|---|---|
| Rango de fechas | Obligatorio. Desde ≤ hasta. **Máximo 12 meses** (422 si se excede). |
| Planta | Solo las permitidas por el alcance. |
| Tipo de servicio | Opcional, del catálogo (D18). |
| Modelo | Opcional; incluye la opción "Sin modelo". |
| Incluir canceladas | Sí por defecto. |
| Rubros | Al menos uno (422 si no hay ninguno). |

## 7. Salidas

**Pantalla (MVP8-02), dentro del menú de Servicios:**
- Filtros y casillas de rubros.
- Tarjetas de totales: total de los rubros elegidos, número de OT y costo promedio por OT.
- Tabla agrupable por OT, tipo de servicio y modelo.
- Botón de exportar a Excel con los filtros vigentes.
- Aviso de que el costo de materiales es promedio ponderado (D50).

**Excel:**
- Hoja **Detalle**: una fila por OT con folio, VIN, tipo de servicio, modelo,
  fecha de cierre o cancelación, estatus, marcas (cancelada, histórica), cada
  rubro elegido y total.
- Hoja **Resumen**: totales por tipo de servicio y por modelo.
- Sin tramos, tarifas ni datos de técnicos.
- Generar XLSX con `Srv_xlsxWriter` y `ZipArchive`, siguiendo el enfoque de Backorders.

## 8. Requisitos no funcionales

- **SQL compatible con MariaDB 12.3 y MySQL 8** (H-24): sin `FOR SHARE`, sin
  sintaxis exclusiva de MySQL 8. Probar en la demo.
- **Rendimiento:** sin consultas por OT. Agregar cada fuente por OT (materiales,
  mano de obra, servicios externos) en subconsultas separadas y combinar
  después, para no multiplicar filas. Revisar `EXPLAIN` e índices por fecha.
  Exportar por lotes.
- Importes en `DECIMAL` y BCMath, como el resto del módulo.
- Respuestas con `ServiceResponse` y el patrón API v1 del módulo.

## 9. Preparado para horas extra (D89, futuro)

La mano de obra se calcula **separable por actividad** (horas ordinarias y, en el
futuro, horas extra con su factor). Cuando se implemente MVP8-04, el recargo se
suma al mismo subtotal de mano de obra sin cambiar la API ni la pantalla.

## 10. Escenarios de aceptación (BDD)

1. **Total con los tres rubros.** Dado un usuario con `SRV_ORDENES r` y
   `SRV_TARIFAS r`, cuando consulta un mes con los tres rubros, entonces cada OT
   cerrada en ese mes aparece una vez con materiales + mano de obra + servicios
   externos, y el total coincide con la suma de las OT.
2. **Combinación parcial.** Cuando elige solo materiales y servicios externos,
   entonces el total excluye la mano de obra.
3. **Acceso de gerencia (D92).** Con `SRV_ORDENES r` y sin `SRV_TARIFAS r`,
   la pantalla y las tres rutas responden 403 incluso al pedir solo materiales.
   Lo mismo ocurre si falta el permiso de Órdenes. Con ambos permisos, los filtros
   devuelven los tres rubros y se puede consultar y exportar cualquier combinación.
4. **OT abierta.** Una OT en proceso con consumos no aparece en ningún periodo.
5. **Periodo por cierre.** Una OT abierta en diciembre y cerrada en enero cuenta
   completa solo en enero.
6. **Canceladas.** Aparecen con marca por defecto y desaparecen al desmarcar el filtro.
7. **Históricas.** Usan la captura manual de materiales y llevan su marca.
8. **Modelo vacío.** Una OT sin modelo se agrupa como "Sin modelo".
9. **Tarifa congelada.** Si la tarifa del técnico cambia después del trabajo, el
   costo de esa OT no cambia.
10. **Alcance.** Un usuario con alcance de planta no ve OT de otras plantas ni en
    totales ni en Excel.
11. **Validaciones.** Rango mayor a 12 meses o sin rubros: 422.
12. **MariaDB.** El indicador responde igual en la demo (MariaDB) que en local (MySQL 8).

13. **Horas manuales.** Una OT con horas capturadas sin tramos muestra la marca
    `mano_obra_manual` y su costo coincide con la pestaña Costos de la OT.
14. **Alcance propio.** Si dos usuarios tienen OT en la misma planta, cada uno
    con alcance propio ve solo sus OT en filas, totales, agrupaciones y Excel.

## 11. Fuera de alcance

- Los otros 6 reportes del requerimiento (quedan en MVP8-05).
- Costo por periodo de gasto incurrido (vista contable).
- Gráficas.
- Horas extra (MVP8-04).
- Notificaciones (MVP8-03).
