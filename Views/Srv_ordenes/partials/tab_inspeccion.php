<div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
    <h5 class="mb-0">Datos generales</h5>
    <button type="button" id="editar-datos" class="btn srv-btn d-none" data-permiso="SRV_ORDENES|w">Editar datos</button>
</div>
<dl class="srv-lectura mb-4" id="ot-datos-lectura">
    <dt>Responsable</dt><dd id="lectura-responsable">—</dd>
    <dt>Ubicación</dt><dd id="lectura-ubicacion">—</dd>
    <dt>Kilometraje</dt><dd id="lectura-kilometraje">—</dd>
    <dt>Fecha compromiso</dt><dd id="lectura-fecha">—</dd>
    <dt>Descripción de la solicitud</dt><dd id="lectura-descripcion">—</dd>
</dl>
<h5>Inspección inicial</h5>
<div id="ot-inspecciones"></div>
<form id="form-inspeccion" enctype="multipart/form-data">
    <fieldset disabled>
        <legend>Registrar inspección</legend>
        <div id="checklist-inspeccion"></div>
        <label class="form-label" for="inspeccion-observaciones">Observaciones</label>
        <textarea id="inspeccion-observaciones" name="observaciones" class="form-control mb-3" rows="3"></textarea>
        <label class="form-label" for="inspeccion-fotos">Fotos generales</label>
        <input id="inspeccion-fotos" name="fotos[]" type="file" accept="image/*" multiple required class="form-control mb-3">
        <div id="accion-inspeccionar"></div>
    </fieldset>
</form>
