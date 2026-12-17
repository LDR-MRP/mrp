# Contrato de API — Catálogos de servicio (v1)

Administración de tipos de servicio, campos técnicos y checklist de calidad. Complementa `contrato-api.md`: formato de respuesta, autenticación y códigos son los mismos.

- Base: `{base_url}/api/v1/service-catalogs`. Todas las rutas con `AuthMiddleware`.
- Permisos del módulo `SRV_CATALOGOS`, independientes de `SRV_ORDENES`.
- Los catálogos son globales: no tienen alcance por planta.
- Pantalla: `/srv_catalogos`.

## Reglas
1. **Los cambios aplican a las OT nuevas.** Al abrirse, la OT congela en `config_servicio` los campos y el checklist activos de su tipo, y trabaja con esa copia hasta el cierre.
2. Nada se borra: se inactiva y se puede reactivar.
3. `clave` la genera el servidor a partir del nombre y no cambia. `tipo_dato` tampoco cambia. Enviarlos en una edición es 422.
4. **Tipo disponible** = activo y con al menos un reactivo obligatorio activo. Solo los disponibles se pueden elegir al abrir una OT.
5. Un tipo que ya tiene reactivos obligatorios activos no puede quedarse sin ninguno (409).
6. Nombres y etiquetas son únicos dentro de su nivel, sin distinguir mayúsculas ni acentos. Si el repetido está inactivo, el 409 lo indica y sugiere reactivarlo.
7. Un registro inactivo no se edita hasta reactivarlo. Con el tipo inactivo, sus campos y reactivos quedan en solo lectura (409).
8. Máximo 9 reactivos activos con foto por tipo: caben en un dictamen junto con el PDI.
9. Cada cambio de tipo, campo, reactivo y opción queda en `log_audit` con su tabla.

## Objetos
**Tipo** (lista)
```json
{"idtipo_servicio":3,"clave":"herreria","nombre":"Herrería","descripcion":null,"orden":3,"activo":true,
 "campos_activos":2,"reactivos_activos":3,"disponible":true}
```

**Detalle del tipo**: Tipo, sin los conteos, más
```json
{"campos":[{"idcampo":6,"clave":"tipo_de_soldadura","etiqueta":"Tipo de soldadura","tipo_dato":"lista",
   "tipo_dato_label":"Lista de opciones","obligatorio":true,"orden":1,"activo":true,
   "opciones":[{"idopcion":11,"etiqueta":"MIG","activo":true}]}],
 "checklist":[{"idreactivo":10,"clave":"soldadura_uniforme","descripcion":"Soldadura uniforme",
   "obligatorio":true,"requiere_foto":true,"orden":1,"activo":true}]}
```
Incluye los registros inactivos. `opciones` va vacío si el campo no es lista.

## Endpoints (11)
Todas las escrituras devuelven el **Detalle del tipo** completo. Altas: 201.

| # | Método | Ruta | Permiso | Entrada |
| --- | --- | --- | --- | --- |
| 1 | GET | `/types` | r | — (devuelve `[Tipo]`) |
| 2 | GET | `/types/{id}` | r | — |
| 3 | POST | `/types` | w | `{"nombre","descripcion"?,"orden"?}` |
| 4 | PUT | `/types/{id}` | u | Igual que #3 |
| 5 | POST | `/types/{id}/status` | d | `{"activo":false}` |
| 6 | POST | `/types/{id}/fields` | w | `{"etiqueta","tipo_dato","obligatorio","orden"?,"opciones"?:[{"etiqueta"}]}` |
| 7 | PUT | `/fields/{id}` | u | `{"etiqueta","obligatorio","orden"?,"opciones"?:[{"idopcion"?,"etiqueta"}]}` |
| 8 | POST | `/fields/{id}/status` | d | `{"activo":false}` |
| 9 | POST | `/types/{id}/checklist` | w | `{"descripcion","obligatorio","requiere_foto","orden"?}` |
| 10 | PUT | `/checklist/{id}` | u | Igual que #9 |
| 11 | POST | `/checklist/{id}/status` | d | `{"activo":false}` |

- `tipo_dato`: `texto`, `numero` o `lista`. Una lista exige al menos una opción; los demás no las admiten.
- `orden` vacío: al final en un alta; sin cambio en una edición.
- Longitudes máximas: nombre 100; descripción del tipo 255; etiqueta, opción y reactivo 150.

**Opciones de una lista (#7).** El arreglo es el estado final, en el orden deseado: lo que trae `idopcion` se conserva, se renombra o se reactiva; lo que no lo trae se agrega; lo que falta se inactiva. Todo con permiso `u`.

## Configuración congelada en la OT (`config_servicio`)
```json
{"version":1,"clave":"herreria","nombre":"Herrería",
 "campos":[{"idcampo":6,"clave":"tipo_de_soldadura","etiqueta":"Tipo de soldadura","tipo_dato":"lista","obligatorio":true,
   "opciones":[{"idopcion":11,"etiqueta":"MIG"}]}],
 "checklist":[{"clave":"soldadura_uniforme","descripcion":"Soldadura uniforme","obligatorio":true,"requiere_foto":true}]}
```
Solo lleva lo activo al abrir. Las OT del MVP1 tienen su checklist original y `campos: []`. El uso en alcance, adicional y dictamen está en `contrato-api.md`.

## Escenarios
Automática = pruebas de `tests/servicios/`, con dobles y sin BD. Manual = en local, con la pantalla o la API y MySQL real.

| ID | Escenario | Resultado esperado | Verificación |
| --- | --- | --- | --- |
| CAT-01 | Un administrador crea Herrería con campos y reactivos | 201; aparece al abrir una OT | Automática y manual |
| CAT-02 | Tipo sin reactivos obligatorios | No se ofrece; abrir la OT por API da 422 | Automática y manual (no se ofrece) |
| CAT-03 | Usuario sin permiso de `SRV_CATALOGOS` llama la API | 403, sin cambios | Automática y manual |
| CAT-04 | Tipo, campo o reactivo inexistente | 404 | Automática |
| CAT-05 | Nombre repetido; editar un inactivo; repetir el mismo estado; quitar el último reactivo obligatorio | 409, sin cambios | Automática; manual el repetido y el último obligatorio |
| CAT-06 | Etiqueta vacía, tipo de dato inválido, lista sin opciones, cambiar `clave` o `tipo_dato` | 422 por campo | Automática |
| CAT-07 | OT abierta; después se inactivan su tipo, un campo o un reactivo | La OT los conserva y termina su flujo; una nueva no los ofrece | Automática y manual |
| CAT-08 | Se renombra un campo, opción o reactivo en uso | La OT muestra el texto original | Automática y manual |
| CAT-09 | Alcance o adicional sin un campo obligatorio, con texto en un número o con una opción ajena | 422; no se guarda nada | Automática; manual el obligatorio vacío |
| CAT-10 | Guardar el alcance fuera de `inspeccionada` | 409 | Automática |
| CAT-11 | Reactivo con foto sale `rechazado` sin foto / con foto | 422 / guarda la foto ligada al reactivo y al dictamen | Automática y manual |
| CAT-12 | OT del MVP1 | Se consulta y avanza con su checklist original, sin pedir campos | Automática; manual la consulta |
| CAT-13 | OT de otra planta | 404 | Automática |
| CAT-14 | Se edita el tipo mientras otro usuario abre la OT | La OT congela la configuración completa, anterior o nueva; nunca una parcial | **Sin prueba de concurrencia.** Por diseño: `FOR UPDATE` al editar y `FOR SHARE` al abrir |
| CAT-15 | Correr `srv_003` dos veces | Sin duplicados y sin pisar ediciones | Manual |
| CAT-16 | Aprobar un dictamen con cualquier reactivo en `rechazado` | 422 | Automática y manual |
| CAT-17 | Guardar el alcance dos veces | Cada campo una sola vez, con el último valor | Automática y manual |
