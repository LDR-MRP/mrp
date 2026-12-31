# MVP8-03 · Horas extra

Especificación del manejo de horas extra en el módulo de Servicios. Es el contrato de trabajo: el código, las pruebas y la documentación se revisan contra este archivo.

- **Decisión:** D89, aprobada el 30-dic-2026. Reemplaza la versión reservada del 23-dic.
- **Actividad:** MVP8-03.
- **Estado:** aprobada e implementada en MVP8-03.

## 1. Objetivo

Reconocer en el costo real de mano de obra las horas extra de los técnicos:

1. El técnico las marca en la Bandeja.
2. El coordinador resuelve las marcas del técnico o registra directamente las horas extra al corregir o agregar un tramo.
3. Se cobran con un factor configurable.

## 2. Alcance

**Incluido**
- Marca de hora extra por tramo, que pone el técnico.
- Revisión del técnico antes de terminar la actividad.
- Aprobación, rechazo, corrección y captura de tramos cerrados por el coordinador.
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
- **I4.** Solo el ajuste del técnico deja la hora extra `pendiente`. Si retira la marca, vuelve a ser normal. La hora extra que define el coordinador queda `aprobada` con `origen_extra = coordinador`.
- **I5.** La OT no se cierra con horas extra pendientes.
- **I6.** El factor queda congelado en el tramo al aprobarlo. Si después cambia el factor, lo aprobado no cambia.
- **I7.** El técnico solo puede mover el corte entre su tramo normal y su tramo extra contiguos. Conserva entrada, salida y tiempo total. Los tramos de origen `coordinador` son de solo lectura para el técnico, incluida la marca y el corte.

### Eventos (auditoría con `logAudit()`)

- Hora extra marcada, ajustada, aprobada, rechazada y corregida.
- Factor cambiado.

## 5. Contrato (SDD)

### 5.1 Permisos

| Acción | Quién | Permiso y alcance |
|---|---|---|
| Marcar extra y revisar antes de terminar | Técnico | `SRV_BANDEJA r` para consultar y `u` para operar. Solo sus tramos del ciclo actual |
| Aprobar, rechazar, corregir o agregar un tramo cerrado | Coordinador | `SRV_AGENDA u`. Solo su planta según `RoleEnum` y siempre sobre tramos ajenos |
| Ver importes de horas extra | Gerencia | `SRV_TARIFAS r` |
| Configurar el factor | Gerencia | `SRV_TARIFAS u` |

### 5.2 Datos

Migración `srv_012` con su `srv_012_rollback_local.sql`. Debe funcionar en MySQL 8 y en MariaDB 12.

| Tabla | Cambio |
|---|---|
| `srv_tra_tramos` | `es_extra` TINYINT(1) default 0 · `estatus_extra` VARCHAR(10) (`pendiente`, `aprobada`, `rechazada`) NULL · `origen_extra` (`tecnico`, `coordinador`; a futuro `sistema`) NULL · `factor_extra` DECIMAL(6,2) NULL · `extra_resuelto_por` · `extra_resuelto_at` · índice `ix_srv_tramos_pendientes` por `idorden, estatus_extra, idactividad`. La planta se obtiene de la OT |
| `srv_tra_tramo_correcciones` | `es_extra_anterior` y `es_extra_nuevo` admiten NULL. La marca vigente es `COALESCE(c.es_extra_nuevo, t.es_extra)` con la última corrección |
| `srv_cat_parametros` | `SRV_HE_FACTOR` = `2.00`, si no existe |

Revisar que los índices únicos actuales de tramos (`actividad_abierta` y `tecnico_ocupado`) sigan funcionando al cambiar de un tramo normal a uno extra.

### 5.3 Operaciones

Las rutas finales siguen el estilo de `Routes/api.php`.

| ID | Operación | Regla |
|---|---|---|
| O1 | Iniciar o cambiar tramo en Bandeja | Acepta `es_extra`. "Pasar a hora extra" cierra el tramo normal y abre uno extra en la misma actividad |
| O2 | Revisar antes de terminar | El técnico ve sus tramos y puede cambiar `es_extra` o mover el corte (I7). Los tramos definidos por el coordinador se muestran bloqueados |
| O3 | Aprobar o rechazar por actividad | Recibe `{decision: aprobar\|rechazar, comentario?}`. Aplica a todos los tramos extra pendientes de la actividad, con `FOR UPDATE`. Al aprobar congela el factor. Si algún pendiente sigue abierto, responde 409 sin cambios |
| O4 | Corregir tramo | En una operación atómica el coordinador corrige inicio y fin y puede indicar `es_extra` para todo el tramo o `extra_desde` para dividirlo. El tramo original queda normal hasta el corte y se crea un extra hasta el fin. Si el tramo ya estaba aprobado y sigue siendo extra, conserva su factor congelado |
| O5 | Consultar y cambiar el factor | Mayor que 1 y hasta 5, con dos decimales |
| O6 | Agregar tramo cerrado | La captura manual de Ejecución admite `es_extra` o `extra_desde` con las reglas de O4. Permite agregar a una actividad terminada mientras la OT siga abierta. La hora extra queda aprobada con el factor vigente |

O4 y O6 validan el intervalo completo contra los demás tramos de trabajo del técnico antes de escribir. El corte debe quedar entre inicio y fin. La corrección o captura, el dictamen, el recálculo y la auditoría se guardan en la misma transacción. Un traslape devuelve 422.

### 5.4 Cálculo

- `Srv_tiemposService::activityCost()` y `refresh()` calculan el costo con la tarifa congelada. Sin extras aprobadas se conserva el cálculo histórico que redondea primero las horas a dos decimales.
- `costo_real` ya incluye las horas extra aprobadas. `Srv_costosService::calculate()` no se modifica para sumarlas, así no se duplican.
- Con extras aprobadas se suman los segundos normales, incluidos pendientes y rechazados, y los segundos extra por factor congelado. Se multiplica cada grupo extra por su factor, se suma el tiempo normal y se aplica la tarifa. BCMath redondea halfUp a centavos una vez por actividad. El desglose de extras usa la misma función.

### 5.5 Salidas

- **Pestaña Costos:** muestra "incluye X h extra ($Y)" bajo la mano de obra real. El importe completo es `horas extra aprobadas × tarifa × factor` y solo se muestra con `SRV_TARIFAS r`. El bloque de pendientes ofrece Aprobar y Rechazar cuando `puede_dictaminar = true`.
- **Indicador:** sigue leyendo `costo_real`, sin rubro ni filtro nuevo.
- **Excel del indicador:** al elegir mano de obra, la hoja Detalle incluye "Horas extra" e "Importe horas extra" con el mismo importe completo de Costos. El total ya lo incluye.
- **Cierre de OT:** responde 409 si quedan horas extra pendientes.

### 5.6 Respuestas

| Código | Caso |
|---|---|
| 200 | Éxito |
| 403 | Sin permiso o fuera de alcance |
| 404 | No existe |
| 409 | OT cerrada o cancelada, cierre con pendientes o dictamen con un extra abierto. La actividad terminada bloquea solo las acciones del técnico. El coordinador puede dictaminar, corregir o agregar tramos cerrados mientras la OT siga abierta |
| 422 | Factor fuera de rango, tramo distinto de trabajo, corte inválido, traslape en O4 u O6 o intento del técnico de modificar una marca o corte del coordinador |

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
| HE-08 | Un tramo de 08:00 a 17:30 | El coordinador corrige el fin a 18:00 e indica extra desde 16:00 | Normal de 08:00 a 16:00 y extra aprobado de 16:00 a 18:00 con factor congelado |
| HE-09 | Un tramo aprobado con factor 2 | Gerencia cambia el factor a 3 | Ese tramo se sigue cobrando con factor 2 |
| HE-10 | Un coordinador sin `SRV_TARIFAS r` | Abre la OT | Ve las horas extra, pero no los importes |
| HE-11 | Una OT con horas extra aprobadas | Se compara la mano de obra | Es igual en la pestaña Costos, el indicador y el Excel |
| HE-12 | Una actividad con trabajo normal hasta las 16:00 | El coordinador agrega un tramo extra de 16:00 a 18:00 y repite la captura | Queda un tramo extra aprobado de 2 h. El traslape devuelve 422 y conserva el primero |
| HE-13 | Un coordinador que también es el técnico del tramo | Intenta dictaminar, corregir o agregar horas extra propias | Recibe 403 y nada cambia |

## 7. Terminado (Definition of Done)

- HE-01 a HE-13 cubiertos por pruebas en `tests/servicios`, y las pruebas existentes siguen en verde.
- `php -l` sin errores ni avisos en cada archivo cambiado.
- Migración y rollback probados en local (MySQL 8) y compatibles con MariaDB 12.
- Documentación actualizada: README (D89), `contrato-api.md`, `guion-pruebas.md`, `habilitacion.md` y `bitacora.md`.
- `Routes/api.php` y `nav_admin.php`, si se tocan, en commits propios.

## 8. Evolución prevista (no implementar)

Detección por horario: el sistema marcaría los tramos según el turno, con `origen_extra = sistema`. La aprobación, el factor y el cálculo no cambiarían.
