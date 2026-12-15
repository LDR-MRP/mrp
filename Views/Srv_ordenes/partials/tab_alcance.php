<h5>Alcance y presupuesto</h5>
<p class="text-muted">El alcance original se puede editar durante la preparación del presupuesto.</p>
<form id="form-alcance"><fieldset disabled>
    <legend class="fs-6">Actividades originales y materiales</legend>
    <label for="alcance-fecha" class="form-label">Fecha compromiso</label>
    <input id="alcance-fecha" name="fecha_compromiso" type="date" required class="form-control mb-3">
    <div id="alcance-actividades"></div>
    <button type="button" id="agregar-actividad" class="btn btn-outline-primary mb-3" data-permiso="SRV_ORDENES|w">Agregar actividad</button>
    <h6>Materiales generales</h6><div id="alcance-materiales"></div>
    <button type="button" id="agregar-material-general" class="btn btn-outline-secondary mb-3" data-permiso="SRV_ORDENES|w">Agregar material general</button>
    <div><button type="submit" id="guardar-alcance" class="btn btn-primary d-none" data-permiso="SRV_ORDENES|w">Guardar alcance</button></div>
</fieldset></form>
<h6 class="mt-4">Adicionales</h6><div id="alcance-adicionales"></div>
