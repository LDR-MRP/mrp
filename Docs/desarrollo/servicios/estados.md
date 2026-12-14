# Estados, acciones y permisos de la OT

Fuente de verdad del flujo. `ServiceOrderStatusEnum` y `ServiceOrderActionEnum` deben reflejar exactamente estas tablas. Cualquier otra combinación responde **409** y no cambia nada.

## Estatus (`ServiceOrderStatusEnum`, string)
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

## Acciones que cambian el estatus (`ServiceOrderActionEnum`, string)
| Acción | Desde | Hacia | Permiso | Condiciones (si no se cumplen: 422 o 409) | AuditAction |
| --- | --- | --- | --- | --- | --- |
| `abrir` | (nueva) | `registrada` | w | VIN de 17 caracteres que existe en el WMS; `tipo_servicio` válido | CREATED |
| `inspeccionar` | `registrada` | `inspeccionada` | w | Checklist `inspeccion_inicial` completo en los reactivos obligatorios; al menos 1 foto | UPDATED |
| `enviar_autorizacion` | `inspeccionada` | `por_autorizar` | w | Al menos 1 actividad original; `fecha_compromiso`; `total_estimado` > 0 | UPDATED |
| `autorizar` | `por_autorizar` | `autorizada` | u | Comentario opcional | APPROVED |
| `no_autorizar` | `por_autorizar` | `cancelada` | u | Comentario obligatorio (mínimo 10 caracteres) | REJECTED |
| `iniciar` | `autorizada` | `en_proceso` | w | Cada actividad original con técnico asignado | UPDATED |
| `solicitar_adicional` | `en_proceso` | `adicional_por_autorizar` | w | No hay otro adicional pendiente. Crea actividad `origen='adicional'`, `estatus_autorizacion='pendiente'` | UPDATED |
| `autorizar_adicional` | `adicional_por_autorizar` | `en_proceso` | u | Marca la actividad `autorizada`, guarda `resuelto_por` y `fecha_resolucion`, recalcula `total_estimado` | APPROVED |
| `rechazar_adicional` | `adicional_por_autorizar` | `en_proceso` | u | Comentario obligatorio. Marca `no_autorizada`; no suma al presupuesto | REJECTED |
| `enviar_calidad` | `en_proceso` | `en_calidad` | w | Toda actividad original o adicional autorizada tiene `fecha_fin` y `horas_reales`; ningún adicional pendiente | UPDATED |
| `aprobar_calidad` | `en_calidad` | `liberada` | u | Checklist de calidad del tipo de servicio completo; **PDI cargado** en ese mismo dictamen | APPROVED |
| `rechazar_calidad` | `en_calidad` | `en_proceso` | u | Observaciones obligatorias. Queda el dictamen con su `intento` | REJECTED |
| `cerrar` | `liberada` | `finalizada` | u | Costos reales capturados en actividades y consumos en materiales; al menos 1 foto de etapa `cierre`. Fija `total_real` | FINALIZED |
| `cancelar` | Cualquiera excepto `finalizada` y `cancelada` | `cancelada` | d | Motivo obligatorio (mínimo 10 caracteres) | CANCELED |

Acciones sin cambio de estatus (validan estatus actual; si no aplica: 409):
| Acción | Estatus permitidos | Permiso |
| --- | --- | --- |
| Editar datos generales | `registrada`, `inspeccionada` | w |
| Guardar alcance y presupuesto | `inspeccionada` | w |
| Registrar ejecución (horas, consumos, costos reales) | `en_proceso` | w |
| Subir evidencias | Cualquiera excepto `finalizada` y `cancelada` | w |
| Consultar | Todos | r |

## Permisos (provisional hasta P-01)
Mientras no se definan los roles, **las acciones se autorizan con los permisos del módulo `SRV_ORDENES`** en la tabla `permisos` (los mismos que configura la pantalla de Roles):
- `r` consultar · `w` operar (abrir, inspeccionar, presupuestar, ejecutar, solicitar adicional, enviar a calidad, subir evidencias) · `u` autorizar, dictaminar calidad y cerrar · `d` cancelar.
- Se leen por `rolid` con `PermisosModel::permisosModulo()`; no se confía en el cliente.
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
