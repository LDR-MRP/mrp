# Estados, acciones y permisos de la OT

Fuente de verdad del flujo. `Srv_estatusEnum` y `Srv_accionEnum` deben reflejar exactamente estas tablas. Cualquier otra combinación responde **409** y no cambia nada.

## Estatus (`Srv_estatusEnum`, string)
| Valor | Etiqueta | ¿Final? |
| --- | --- | --- |
| `registrada` | Registrada | No |
| `inspeccionada` | Inspeccionada | No |
| `por_autorizar` | Por autorizar | No |
| `autorizada` | Autorizada | No |
| `en_proceso` | En proceso | No |
| `adicional_por_autorizar` | Adicional por autorizar | No |
| `en_calidad` | En calidad | No |
| `liberada` | Liberada | No |
| `finalizada` | Finalizada | Sí |
| `cancelada` | Cancelada | Sí |

Nombres provisionales hasta P-07: cambiar solo `label()`.

## Acciones que cambian el estatus (`Srv_accionEnum`, string)
| Acción | Desde | Hacia | Permiso | Condiciones (si no se cumplen: 422 o 409) | AuditAction |
| --- | --- | --- | --- | --- | --- |
| `abrir` | (nueva) | `registrada` | w | VIN de 17 caracteres que existe en el WMS; `tipo_servicio` disponible en el catálogo (con los dos checklists). Congela `config_servicio`, versión 2 con `checklist_inicial` | CREATED |
| `inspeccionar` | `registrada` | `inspeccionada` | w | Checklist de inspección inicial (versión 2: el congelado; versión 1: los 9 puntos) completo en los reactivos obligatorios; al menos 1 foto en total; de 1 a 3 fotos en cada reactivo `con_observacion` | UPDATED |
| `enviar_autorizacion` | `inspeccionada` | `por_autorizar` | w | Al menos 1 actividad original; `fecha_compromiso`; `total_estimado` > 0; actividades externas con proveedor elegible y cotización vigente | UPDATED |
| `autorizar` | `por_autorizar` | `autorizada` | u | Comentario opcional; cotización vigente y proveedor elegible para la planta de la OT en cada actividad externa. Congela razón social y RFC | APPROVED |
| `no_autorizar` | `por_autorizar` | `cancelada` | u | Comentario obligatorio (mínimo 10 caracteres) | REJECTED |
| `iniciar` (D84, automático) | `autorizada` | `en_proceso` | `SRV_BANDEJA u` para tramo técnico; `SRV_ORDENES w` para inicio externo | Primer inicio efectivo, con OT bloqueada; todas las actividades técnicas originales asignadas y respetando Agenda. Congelar tarifa histórica faltante sin cambiar estimado (409 si no hay vigente). Historial y auditoría indican actividad y usuario; siguientes inicios no repiten transición. | UPDATED |
| `solicitar_adicional` | `en_proceso` | `adicional_por_autorizar` | w | No hay otro adicional pendiente; campos técnicos obligatorios completos; proveedor elegible para la planta si es externo. Crea actividad `origen='adicional'`, `estatus_autorizacion='pendiente'` | UPDATED |
| `autorizar_adicional` | `adicional_por_autorizar` | `en_proceso` | u | Externo: cotización vigente y proveedor elegible para la planta de la OT, congela identidad. Marca la actividad `autorizada`, guarda `resuelto_por` y `fecha_resolucion`, recalcula `total_estimado` | APPROVED |
| `rechazar_adicional` | `adicional_por_autorizar` | `en_proceso` | u | Comentario obligatorio. Marca `no_autorizada`; no suma al presupuesto | REJECTED |
| `enviar_calidad` | `en_proceso` | `en_calidad` | w | Actividades autorizadas: técnicas con `fecha_fin` y `horas_reales`; externas con inicio y fin, sin exigir factura. Ningún adicional pendiente ni tramo abierto (409) | UPDATED |
| `aprobar_calidad` | `en_calidad` | `liberada` | u | Checklist congelado en la OT completo y **sin reactivos en `rechazado`**; **PDI cargado** en ese mismo dictamen | APPROVED |
| `rechazar_calidad` | `en_calidad` | `en_proceso` | u | Al menos un reactivo en `rechazado`, aunque sea opcional (si no, 422); de 1 a 3 fotos en cada reactivo `rechazado`, en cualquier versión. Observaciones opcionales, sin mínimo (D42). Queda el dictamen con su `intento` | REJECTED |
| `cerrar` | `liberada` | `finalizada` | u | Costos reales capturados en actividades, factura vigente por proveedor autorizado y consumos en materiales; al menos 1 foto de etapa `cierre`. Fija `total_real` | FINALIZED |
| `cancelar` | Cualquiera excepto `finalizada` y `cancelada` | `cancelada` | d | Motivo obligatorio (mínimo 10 caracteres). Cierra los tramos abiertos con el motivo "OT cancelada" | CANCELED |

Ambos dictámenes responden 409 si la OT no tiene `config_servicio` (ver `habilitacion.md`, paso 5). Inspección y dictamen admiten máximo 20 archivos y 100 MB por envío (422).

Nombres visibles: el checklist de calidad se llama "Checklist de inspección final"; el estatus `en_calidad`, la pestaña y los botones siguen diciendo "Calidad" (D40). En pantalla, aprobar y rechazar salen de un solo botón "Dictamen de calidad"; el resultado se deriva del checklist (D42).

El inicio efectivo (D84), `enviar_calidad`, `cancelar` y Registrar ejecución responden **503** si falta la migración `srv_005`.

Acciones sin cambio de estatus (validan estatus actual; si no aplica: 409):
| Acción | Estatus permitidos | Permiso |
| --- | --- | --- |
| Editar datos generales | `registrada`, `inspeccionada` | w |
| Guardar alcance y presupuesto (exige los campos técnicos obligatorios) | `inspeccionada` | w |
| Registrar ejecución (horas internas, inicio/fin de proveedor, consumos, costos reales). Los tiempos medidos con tramos no se capturan a mano (422) | `en_proceso` | w |
| Capturar exclusivamente importe real de factura de actividad externa autorizada | `en_calidad`, `liberada` | w |
| Programar, reprogramar y quitar de la agenda | `por_autorizar`, `autorizada`, `en_proceso` | `SRV_AGENDA` w, u, d |
| Iniciar en la bandeja | `autorizada`, `en_proceso` | `SRV_BANDEJA` u |
| Reanudar en la bandeja | `en_proceso` | `SRV_BANDEJA` u |
| Primer inicio de actividad externa en Ejecución | `autorizada` | `SRV_ORDENES` w |
| Pausar, poner en proceso y terminar en la bandeja | `en_proceso`, `adicional_por_autorizar` | `SRV_BANDEJA` u |
| Corregir un tramo | Cualquiera excepto `finalizada` y `cancelada` | `SRV_AGENDA` u |
| Subir evidencias | Cualquiera excepto `finalizada` y `cancelada` | w |
| Consultar | Todos | r |
| Por surtir (vista inicial) | `autorizada`, `en_proceso` con pendiente | `SRV_ALMACEN` r |
| Por surtir (filtro adicional por autorizar) | `adicional_por_autorizar`, pendiente del alcance ya autorizado | `SRV_ALMACEN` r |
| Registrar salida OT desde Almacén | `autorizada`, `en_proceso`, `adicional_por_autorizar` | `SRV_ALMACEN` w |
| Por devolver / registrar devolución OT | `autorizada`, `en_proceso`, `adicional_por_autorizar`, `en_calidad`, `liberada`, `cancelada` con salida pendiente de devolver | `SRV_ALMACEN` r / w |

- En por_autorizar, la asignación técnica recalcula el estimado de actividad y OT. Autorizar conserva ese importe; la asignación posterior congela tarifa sin modificar el estimado.
- Cancelar o no autorizar libera todas las programaciones vigentes. Al reemplazar el alcance se liberan las reservas anteriores, con historial y auditoría.

- D82 permite proveedor pendiente solo al guardar alcance original en inspeccionada. El envío exige proveedor elegible para la planta y cotización vigente en cada actividad externa; la autorización revalida ambos. La carga de cotización o factura con proveedor pendiente devuelve 422 antes de guardar el archivo. Al solicitar un adicional externo se exige proveedor elegible; en adicional_por_autorizar se carga su cotización y al autorizar se revalidan ambos y se congela la razón social y RFC. La ejecución autorizada continúa aunque el proveedor pierda elegibilidad. Un reproceso externo con cobro adicional se registra mediante un adicional sujeto a autorización.
- Enviar a Calidad exige inicio/fin del proveedor, sin factura ni horas hombre. Cerrar exige documento de factura e importe real para cada proveedor autorizado, además de los requisitos vigentes de cierre. La factura puede registrarse en Calidad y Liberada con w y auditoría, sin transición de estatus.

## Permisos (provisional hasta P-01)
Mientras no se definan los roles, **las acciones se autorizan con los permisos del módulo `SRV_ORDENES`** en la tabla `permisos` (los mismos que configura la pantalla de Roles):
- `r` consultar · `w` operar (abrir, inspeccionar, presupuestar, ejecutar, solicitar adicional, enviar a calidad, subir evidencias) · `u` autorizar, dictaminar calidad y cerrar · `d` cancelar.
- Se leen por `rolid` con `PermisosModel::permisosModulo()`; no se confía en el cliente.
- Los catálogos usan su propio módulo, `SRV_CATALOGOS`: `r` consultar · `w` altas · `u` ediciones · `d` inactivar y reactivar. No da acceso a las OT, ni al revés.
- La agenda usa `SRV_AGENDA`: `r` ver · `w` programar · `u` reprogramar y revisar tiempos · `d` quitar. Los lugares usan `SRV_CATALOGOS`.
- La bandeja usa `SRV_BANDEJA`: `r` ver lo propio y poder ser asignado en la agenda · `u` registrar avance.
- **No se modifica `RoleEnum` en el MVP.** Al resolver P-01 se agregan los casos y `getTransitionConfig('service_order')`.

## Alcance de datos (IDOR)
- Si `RoleEnum::tryFrom(rolid)` existe: `getSQLFilters()` y `canView()`.
- Si no existe (roles fuera de Compras): alcance **planta** (`plantaid` del usuario).
- Una OT fuera del alcance responde **404** (no 403), para no revelar que existe.

## Reglas transversales del Workflow
1. Validar el Request antes de abrir la transacción (422).
2. `BEGIN` → `SELECT ... FOR UPDATE` de la OT → validar alcance (404) → validar permiso (403) → validar transición (409) → condiciones (422 o 409) → escribir → `srv_tra_historial` → `log_audit` → `COMMIT`.
3. Excepciones según `SERVICE_CONTRACTS.md`: 422 sin log; 400-409 log WARNING; 500 log CRITICAL y `rollBack`.
4. Si la acción guarda archivos y la transacción falla, borrar los archivos ya escritos.
5. `acciones_permitidas` del detalle = acciones cuyo "Desde" incluye el estatus actual y que el usuario tiene permiso de ejecutar.

D84: `POST /{id}/start` queda retirado del flujo del coordinador (409). La asignación se consulta en Ejecución y se gestiona en Alcance o Agenda. Una actividad ajena devuelve 404 y un inicio duplicado 409. Antes de autorizar, intentar iniciar una actividad propia devuelve 409 «La OT aún no está autorizada».

D85: surtir y devolver requieren OT no histórica y alcance D81. Un adicional pendiente no modifica el saldo autorizado. Los vales no cambian el estatus de la OT (D84); la tabla de Ejecución es de consulta. Al finalizar no se admiten nuevos movimientos de OT.
