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
<div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
    <div>
        <h5 class="mb-1" id="titulo-inspeccion-inicial">Inspección inicial</h5>
        <p class="srv-tenue mb-0" id="inspeccion-ayuda">Revisa el vehículo y registra su estado antes de cualquier trabajo.</p>
    </div>
    <span class="srv-chip srv-chip-info" id="inspeccion-progreso" role="status" aria-live="polite">Cargando checklist…</span>
</div>
<div id="ot-inspecciones"></div>
<form id="form-inspeccion" enctype="multipart/form-data" aria-labelledby="titulo-inspeccion-inicial">
    <fieldset disabled>
        <div id="checklist-inspeccion" class="srv-item srv-checklist-inspeccion mb-3"></div>
        <label class="form-label fw-bold" for="inspeccion-observaciones">Observaciones</label>
        <textarea id="inspeccion-observaciones" name="observaciones" class="form-control mb-3" rows="3"></textarea>
        <label class="form-label fw-bold" for="inspeccion-fotos">Fotos generales <span id="inspeccion-fotos-obligatorias">*</span></label>
        <input id="inspeccion-fotos" name="fotos[]" type="file" accept="image/*" multiple required class="form-control" aria-describedby="inspeccion-fotos-ayuda">
        <p id="inspeccion-fotos-ayuda" class="srv-tenue mt-1 mb-2" role="status">Adjunta al menos una foto de la inspección.</p>
        <div id="inspeccion-fotos-prev" class="srv-miniaturas mb-3"></div>
        <div id="accion-inspeccionar" class="d-flex justify-content-end"></div>
    </fieldset>
</form>
