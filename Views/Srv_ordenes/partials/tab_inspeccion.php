<h5>Datos generales</h5>
<form id="form-datos" class="mb-4"><fieldset disabled>
    <legend>Datos editables de la OT</legend>
    <div class="row g-3">
        <div class="col-md-6"><label for="datos-responsable" class="form-label">Responsable</label><select id="datos-responsable" name="responsableid" class="form-select"></select></div>
        <div class="col-md-6"><label for="datos-ubicacion" class="form-label">Ubicación</label><input id="datos-ubicacion" name="ubicacion" class="form-control"></div>
        <div class="col-md-6"><label for="datos-kilometraje" class="form-label">Kilometraje</label><input id="datos-kilometraje" name="kilometraje" type="number" min="0" step="1" class="form-control"></div>
        <div class="col-md-6"><label for="datos-fecha" class="form-label">Fecha compromiso</label><input id="datos-fecha" name="fecha_compromiso" type="date" class="form-control"></div>
        <div class="col-12"><label for="datos-descripcion" class="form-label">Descripción de la solicitud</label><textarea id="datos-descripcion" name="descripcion_solicitud" required class="form-control"></textarea></div>
    </div>
    <button type="submit" id="guardar-datos" class="btn srv-btn srv-btn-primario d-none mt-3" data-permiso="SRV_ORDENES|w">Guardar datos</button>
</fieldset></form>
<h5>Inspección inicial</h5>
<div id="ot-inspecciones"></div>
<form id="form-inspeccion" enctype="multipart/form-data">
    <fieldset disabled>
        <legend>Registrar inspección</legend>
        <div id="checklist-inspeccion"></div>
        <label class="form-label" for="inspeccion-observaciones">Observaciones</label>
        <textarea id="inspeccion-observaciones" name="observaciones" class="form-control mb-3" rows="3"></textarea>
        <label class="form-label" for="inspeccion-fotos">Fotos generales (mínimo una foto en total, contando las de cada reactivo)</label>
        <input id="inspeccion-fotos" name="fotos[]" type="file" accept="image/*" multiple required class="form-control mb-3">
        <div id="accion-inspeccionar"></div>
    </fieldset>
</form>
