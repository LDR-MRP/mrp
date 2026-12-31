# MVP8-03 · Horas extra

Especificación del manejo de horas extra en el módulo de Servicios. Es el contrato de trabajo: el código, las pruebas y la documentación se revisan contra este archivo.

- **Decisión:** D89, aprobada el 30-dic-2026. Reemplaza la versión reservada del 23-dic.
- **Actividad:** MVP8-03.
- **Estado:** aprobada para planear.

## 1. Objetivo

Reconocer en el costo real de mano de obra las horas extra de los técnicos:

1. El técnico las marca en la Bandeja.
2. El coordinador las aprueba.
3. Se cobran con un factor configurable.

## 2. Alcance

**Incluido**
- Marca de hora extra por tramo, que pone el técnico.
- Revisión del técnico antes de terminar la actividad.
- Aprobación, rechazo y corrección por el coordinador.
- Factor configurable.
- Efecto en la pestaña Costos de la OT, el indicador de costo real y su Excel.

**Fuera de alcance**
- Clasificación semanal.
- Horas dobles y triples por separado.
- Cálculo legal (LFT).
- Turnos y horarios.
- Detección automática.
- Pantalla de captura masiva.

## 3. Principios de trabajo

| Principio | Cómo se aplica aquí |
|---|---|
| **KISS** | Un factor, una marca por tramo y una regla de cálculo. Sin estados ni pantallas adicionales a las listadas |
| **YAGNI** | No construir turnos, detección por horario, dobles/triples ni captura masiva. Lo único que se deja preparado para el futuro es la columna `origen_extra` |
| **DRY** | El costo se calcula en un solo lugar: `Srv_tiemposService::activityCost()`/`refresh()`. La OT, el indicador y el Excel leen `costo_real`, nadie recalcula. Se reutilizan `srv_cat_parametros`, la corrección de tramos y `logAudit()` |
| **Lean** | Cambios mínimos sobre lo existente: columnas nuevas, sin tablas nuevas. Commits pequeños y verificables. Nada que no cubra un escenario HE |
| **SOLID** | Validación en Requests, reglas en Services y SQL solo en Models. Los permisos y el alcance se validan en el servidor con `RoleEnum`. El cálculo no conoce permisos ni presentación |

## 4. Modelo (DDD)

| Elemento | Tipo | Descripción |
|---|---|---|
| Tramo | Entidad (existe) | Lapso de trabajo del técnico. Se le agrega la marca de hora extra |
| Actividad | Agregado (existe) | Suma sus tramos y guarda `costo_real` |
| Factor de hora extra | Valor | Multiplicador `SRV_HE_FACTOR`. Se congela en el tramo al aprobar |
| Tarifa | Valor (existe) | Congelada en la actividad (D48) |

### Invariantes

- **I1.** Cada hora se cobra una sola vez:
  `mano de obra = tarifa × horas normales + tarifa × horas extra aprobadas × factor`.
- **I2.** Las horas extra pendientes o rechazadas se cobran como horas normales.
- **I3.** Solo un tramo de tipo `trabajo` puede ser extra.
- **I4.** Cualquier ajuste o corrección de un tramo extra lo deja `pendiente`.
- **I5.** La OT no se cierra con horas extra pendientes.
- **I6.** El factor queda congelado en el tramo al aprobarlo. Si después cambia el factor, lo aprobado no cambia.
- **I7.** El técnico solo puede mover el corte entre su tramo normal y su tramo extra contiguos. No cambia la entrada, la salida ni el tiempo total.

### Eventos (auditoría con `logAudit()`)

- Hora extra marcada, ajustada, aprobada, rechazada y corregida.
- Factor cambiado.

## 5. Contrato (SDD)

### 5.1 Permisos

| Acción | Quién | Permiso y alcance |
|---|---|---|
| Marcar extra y revisar antes de terminar | Técnico | Permiso actual de Bandeja. Solo sus propios tramos |
| Aprobar, rechazar o corregir | Coordinador | `SRV_AGENDA u`. Solo su planta (`RoleEnum`). Ve horas, no importes |
| Ver importes de horas extra | Gerencia | `SRV_TARIFAS r` |
| Configurar el factor | Gerencia | `SRV_TARIFAS u` |

### 5.2 Datos

Migración `srv_012` con su `srv_012_rollback_local.sql`. Debe funcionar en MySQL 8 y en MariaDB 12.

| Tabla | Cambio |
|---|---|
| `srv_tra_tramos` | `es_extra` TINYINT(1) default 0 · `estatus_extra` ENUM o VARCHAR (`pendiente`, `aprobada`, `rechazada`) NULL · `origen_extra` (`tecnico`, `coordinador`; a futuro `sistema`) NULL · `factor_extra` DECIMAL(6,2) NULL · `extra_resuelto_por` · `extra_resuelto_at` · índice para pendientes por planta |
| `srv_tra_tramo_correcciones` | Las columnas necesarias para corregir la marca |
| `srv_cat_parametros` | `SRV_HE_FACTOR` = `2.00`, si no existe |

Revisar que los índices únicos actuales de tramos (`actividad_abierta` y `tecnico_ocupado`) sigan funcionando al cambiar de un tramo normal a uno extra.

### 5.3 Operaciones

Las rutas finales siguen el estilo de `Routes/api.php`.

| ID | Operación | Regla |
|---|---|---|
| O1 | Iniciar o cambiar tramo en Bandeja | Acepta `es_extra`. "Pasar a hora extra" cierra el tramo normal y abre uno extra en la misma actividad |
| O2 | Revisar antes de terminar | Al confirmar "Terminar actividad", el técnico ve sus tramos y puede cambiar `es_extra` o mover el corte (I7) |
| O3 | Aprobar o rechazar por actividad | Recibe `{decision: aprobar\|rechazar, comentario?}`. Aplica a todos los tramos extra pendientes de la actividad, con `FOR UPDATE`. Al aprobar congela el factor |
| O4 | Corregir tramo | Usa la corrección de tramos que ya existe. Puede cambiar horario o marca, y el extra queda pendiente (I4) |
| O5 | Consultar y cambiar el factor | Mayor que 1 y hasta 5, con dos decimales |

### 5.4 Cálculo

- Se hace en `Srv_tiemposService::activityCost()`/`refresh()`, el gancho D89. Hay que actualizar su comentario.
- `costo_real` ya incluye las horas extra aprobadas. `Srv_costosService::calculate()` no se modifica para sumarlas, así no se duplican.
- BCMath y redondeo halfUp a centavos por actividad, igual que hoy.

### 5.5 Salidas

- **Pestaña Costos:** muestra "incluye X h extra ($Y)" bajo la mano de obra real; el importe solo se ve con `SRV_TARIFAS r`. Tiene un bloque de pendientes con Aprobar y Rechazar para quien tenga `SRV_AGENDA u`.
- **Indicador:** sigue leyendo `costo_real`, sin rubro ni filtro nuevo.
- **Excel del indicador:** columnas "Horas extra" e "Importe horas extra" en la hoja Detalle.
- **Cierre de OT:** responde 409 si quedan horas extra pendientes.

### 5.6 Respuestas

| Código | Caso |
|---|---|
| 200 | Éxito |
| 403 | Sin permiso o fuera de alcance |
| 404 | No existe |
| 409 | OT cerrada o cancelada, actividad terminada, o cierre con pendientes |
| 422 | Datos inválidos: factor fuera de rango, tramo que no es de tipo trabajo, corte que cambia el total |

## 6. Escenarios (BDD)

| ID | Dado | Cuando | Entonces |
|---|---|---|---|
| HE-01 | Un técnico con un tramo normal abierto | Toca "Pasar a hora extra", trabaja 2 h y el coordinador aprueba | Queda un tramo extra aprobado de 2 h que se cobra 2 × tarifa × factor |
| HE-02 | Un tramo extra pendiente | Se consulta el costo | Se cobra como hora normal |
| HE-03 | Un tramo extra pendiente | El coordinador lo rechaza | Se cobra como normal y queda en auditoría |
| HE-04 | Una actividad con un tramo marcado por error | El técnico va a terminar la actividad | Puede quitar la marca antes de confirmar |
| HE-05 | Un tramo normal de 08:00 a 16:30 y uno extra de 16:30 a 18:00 | El técnico mueve el corte a 16:00 | Queda normal de 08:00 a 16:00 y extra de 16:00 a 18:00 pendiente, con el mismo total |
| HE-06 | Un coordinador de otra planta | Intenta aprobar | Recibe 403 y nada cambia |
| HE-07 | Una OT con horas extra pendientes | Se intenta cerrar | Recibe 409 |
| HE-08 | Un tramo extra aprobado | El coordinador corrige su horario | Vuelve a pendiente |
| HE-09 | Un tramo aprobado con factor 2 | Gerencia cambia el factor a 3 | Ese tramo se sigue cobrando con factor 2 |
| HE-10 | Un coordinador sin `SRV_TARIFAS r` | Abre la OT | Ve las horas extra, pero no los importes |
| HE-11 | Una OT con horas extra aprobadas | Se compara la mano de obra | Es igual en la pestaña Costos, el indicador y el Excel |

## 7. Terminado (Definition of Done)

- HE-01 a HE-11 cubiertos por pruebas en `tests/servicios`, y las pruebas existentes siguen en verde.
- `php -l` sin errores ni avisos en cada archivo cambiado.
- Migración y rollback probados en local (MySQL 8) y compatibles con MariaDB 12.
- Documentación actualizada: README (D89), `contrato-api.md`, `guion-pruebas.md`, `habilitacion.md` y `bitacora.md`.
- `Routes/api.php` y `nav_admin.php`, si se tocan, en commits propios.

## 8. Evolución prevista (no implementar)

Detección por horario: el sistema marcaría los tramos según el turno, con `origen_extra = sistema`. La aprobación, el factor y el cálculo no cambiarían.
