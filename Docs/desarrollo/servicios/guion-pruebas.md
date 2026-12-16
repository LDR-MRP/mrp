# Guion de pruebas (MVP1 y MVP2)

Entorno: `http://localhost:8080/mrp`, usuario de prueba local, base `db_mrp` local. Cada caso se puede probar en pantalla o por API.

## Preparación por API (sin pantallas)
```bash
BASE=http://localhost:8080/mrp/api/v1
read -p "Correo: " U; read -s -p "Contraseña: " P; echo
TOKEN=$(curl -s -X POST $BASE/login -d "txtEmail=$U" --data-urlencode "txtPassword=$P" | php -r 'echo json_decode(stream_get_contents(STDIN))->data->access_token ?? "";')
unset P; H="Authorization: Bearer $TOKEN"
# VIN de prueba: uno que exista en el WMS local (no lo pegues en chats)
VIN=$(docker exec mrp-db sh -c 'mysql -N -u root -p"$MYSQL_ROOT_PASSWORD" db_mrp -e "SELECT numero_serie FROM wms_numeros_series WHERE CHAR_LENGTH(numero_serie)=17 LIMIT 1"' 2>/dev/null)
mkdir -p /tmp/srv-pruebas && cd /tmp/srv-pruebas
# Imágenes y PDF de prueba
printf '\xff\xd8\xff\xe0' > foto.jpg; head -c 2000 /dev/urandom >> foto.jpg
printf '%%PDF-1.4\n%%EOF\n' > pdi.pdf
```
Si el comando de `VIN` no funciona con tu configuración de MySQL, búscalo en phpMyAdmin y asígnalo a mano: `VIN=...`.

## Casos
| # | Caso | Pasos | Resultado esperado |
| --- | --- | --- | --- |
| 1 | Flujo completo de pintura | Abrir → inspección con foto → alcance (1 actividad, 1 material) → enviar → autorizar → iniciar con técnico → registrar ejecución → enviar a calidad → dictamen aprobado con PDI → subir foto de cierre → cerrar | Estatus `finalizada`; `total_real` calculado; 9 o más filas en historial; `log_audit` con cada acción |
| 2 | Adicional autorizado | En `en_proceso`: solicitar adicional → autorizar adicional | Regresa a `en_proceso`; `total_estimado` sube; la actividad adicional queda `autorizada` y debe ejecutarse antes de enviar a calidad |
| 3 | Adicional no autorizado | Solicitar adicional → rechazar con comentario | Regresa a `en_proceso`; `total_estimado` no cambia; el adicional queda `no_autorizada` y no bloquea el envío a calidad |
| 4 | Rechazo de calidad con dos PDI | Dictamen `rechazada` con observaciones → corregir → enviar a calidad → dictamen `aprobada` con PDI | Dos inspecciones de calidad (intento 1 y 2), cada una con su evidencia; termina en `liberada` |
| 5 | Cancelación | Desde `autorizada`: cancelar sin motivo, y luego con motivo | Primero 422; después `cancelada`, con el motivo en el historial; ninguna acción posterior es posible (409) |
| 6 | Validaciones y seguridad | a) Abrir con un VIN inexistente. b) Aprobar calidad sin PDI. c) `start` desde `registrada`. d) Consultar una OT de otra planta. e) Subir un `.php` renombrado a `.jpg` | a) 422 o 404. b) 422. c) 409. d) 404. e) 422 (rechazado por `finfo`) |

## Casos del MVP2 (catálogos)
Requieren permisos de `SRV_CATALOGOS` y `SRV_ORDENES`. Los escenarios CAT están en `contrato-catalogos.md`.

| # | Caso | Pasos | Resultado esperado |
| --- | --- | --- | --- |
| 7 | Tipo nuevo | En Catálogos, crear Herrería. Agregar "Tipo de soldadura" (lista MIG, TIG, Electrodo; obligatorio) y "Metros lineales" (número). Agregar los reactivos "Limpieza" (opcional), "Medidas correctas" (obligatorio) y "Soldadura uniforme" (obligatorio, con foto) | `Falta checklist` hasta el primer reactivo obligatorio; después `Disponible` y aparece en "Nueva OT" |
| 8 | Duplicados y último obligatorio | Crear "herreria"; repetir el nombre de un campo inactivo; inactivar los dos reactivos obligatorios | 409 en los tres; el segundo sugiere reactivar. Reactivar lo inactivado antes de seguir |
| 9 | Campos técnicos | Abrir una OT de Herrería, inspeccionarla y guardar el alcance sin "Tipo de soldadura"; completarlo y guardar dos veces con valores distintos | No deja guardar sin el obligatorio; después, cada campo aparece una vez con el último valor |
| 10 | Adicional con campos | Solicitar un adicional en la OT de Herrería | Pide los mismos campos; quien autoriza los ve |
| 11 | Foto por reactivo | Rechazar calidad con "Soldadura uniforme" en `rechazado`, sin foto y con foto | Sin foto no se envía; con foto regresa a `en_proceso` y la evidencia indica el reactivo |
| 12 | Configuración congelada | Con la OT abierta, renombrar "Soldadura uniforme", inactivar "Metros lineales" y quitar TIG | La OT conserva todo; una OT nueva usa lo nuevo |
| 13 | Aprobación | Aprobar con un reactivo en `rechazado`; después, todo en `aprobado`, con PDI y sin fotos | 422 que indica el reactivo; después `liberada`. Cerrar la OT |
| 14 | Permisos y tipo inactivo | Con un rol de prueba: solo Ver, Ver + Crear, Ver + Actualizar, Ver + Eliminar y ninguno. Luego inactivar Herrería | Cada rol ve solo sus botones; sin Ver, "Acceso restringido". Herrería sale de "Nueva OT", sigue en el filtro y su OT se consulta |
| 15 | OT sin configuración (**pendiente, solo staging**) | Entre migrar y publicar el código, abrir una OT con el código anterior y dejarla `en_proceso`. Publicar, enviarla a calidad e intentar el dictamen. Correr `srv_003` otra vez y continuar | La pantalla avisa que falta el checklist y bloquea el envío; por API, 409. Después de `srv_003` llega hasta el cierre |

**Pruebas automáticas**, sin base de datos:
```bash
for t in enums costos catalogos evidencias integracion; do docker exec mrp-app php tests/servicios/test_$t.php | tail -1; done
```

## Comandos de ejemplo
```bash
# 1. Abrir
curl -s -H "$H" -H 'Content-Type: application/json' -X POST $BASE/service-orders \
  -d "{\"vin\":\"$VIN\",\"tipo_servicio\":\"pintura\",\"descripcion_solicitud\":\"Prueba MVP\",\"fecha_compromiso\":\"2026-12-20\"}" | tee 01-abrir.json
ID=$(php -r 'echo json_decode(file_get_contents("01-abrir.json"))->data->idorden;')

# 2. Inspección inicial con foto
RESP='[{"clave":"carroceria","valor":"ok"},{"clave":"danos_visibles","valor":"ok"},{"clave":"pintura","valor":"con_observacion","comentario":"Rayón"},{"clave":"cristales_faros_espejos","valor":"ok"},{"clave":"accesorios","valor":"ok"},{"clave":"fluidos","valor":"ok"},{"clave":"llaves","valor":"ok"},{"clave":"interior","valor":"ok"},{"clave":"combustible","valor":"1/2"}]'
curl -s -H "$H" -X POST $BASE/service-orders/$ID/inspection -F "respuestas=$RESP" -F "observaciones=" -F "fotos[]=@foto.jpg" | tee 02-inspeccion.json

# Ver detalle y acciones permitidas
curl -s -H "$H" $BASE/service-orders/$ID | tee 03-detalle.json | head -c 600; echo
```
Los demás pasos siguen el mismo formato con los cuerpos de `contrato-api.md`. Guarda cada salida en `/tmp/srv-pruebas/` para revisarla.

## Verificación en base de datos
```bash
docker exec -it mrp-db mysql -u root -p db_mrp -e "SELECT accion, estatus_anterior, estatus_nuevo, created_at FROM srv_tra_historial WHERE idorden=$ID ORDER BY idhistorial; SELECT action, COUNT(*) FROM log_audit WHERE table_name='srv_tra_ordenes' AND resource_id=$ID GROUP BY action;" 2>&1 | tee /tmp/srv-pruebas/bd-$ID.txt
```
