<h5>Alcance y presupuesto</h5>
<p class="srv-tenue">El alcance original se puede editar durante la preparación del presupuesto.</p>
<p id="alcance-aviso-cotizacion" class="alert alert-warning d-none" role="status"></p>
<div id="alcance-lectura" class="d-none"></div>
<form id="form-alcance"><fieldset disabled>
    <legend>Actividades originales y materiales</legend>
    <label for="alcance-fecha" class="form-label">Fecha compromiso</label>
    <input id="alcance-fecha" name="fecha_compromiso" type="date" required class="form-control mb-3">
    <div id="alcance-actividades"></div>
    <button type="button" id="agregar-actividad" class="btn srv-btn mb-3" data-permiso="SRV_ORDENES|w">Agregar actividad</button>
    <div id="alcance-generales"></div>
    <p id="alcance-sin-costo" class="srv-aviso-curso d-none" role="status"></p>
    <p id="alcance-costo-restringido" class="srv-tenue d-none" role="status"></p>
    <p class="fw-semibold">Total estimado de la OT: <span id="alcance-total">—</span></p>
    <div><button type="submit" id="guardar-alcance" class="btn srv-btn srv-btn-primario d-none" data-permiso="SRV_ORDENES|w">Guardar alcance</button></div>
</fieldset></form>
<div id="alcance-adicionales-bloque" class="d-none"><h6 class="mt-4">Adicionales</h6><div id="alcance-adicionales"></div></div>
