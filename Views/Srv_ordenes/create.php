<?php headerAdmin($data); ?>
<div class="main-content"><div class="page-content"><div class="container-fluid">
<div class="page-title-box d-sm-flex align-items-center justify-content-between shadow-sm rounded px-3 py-2 mb-4">
<h4 class="mb-0">Nueva OT</h4><a href="<?= base_url(); ?>/srv_ordenes">Órdenes de servicio</a></div>
<form id="formOrden" autocomplete="off"><div class="card border-0 shadow-lg mb-4"><div class="card-header bg-soft-warning"><h6 class="card-title mb-0">Vehículo</h6></div><div class="card-body p-4"><div class="row g-3">
<div class="col-md-8"><label for="vin" class="form-label">VIN *</label><div class="input-group"><input id="vin" name="vin" class="form-control" required><button id="buscar-vin" type="button" class="btn btn-primary">Buscar VIN</button></div></div>
<div class="col-12"><div id="vin-resultado" role="status" aria-live="polite" class="text-muted">Busca el VIN para consultar el vehículo.</div></div>
<div class="col-md-3"><label for="vehiculo-marca" class="form-label">Marca</label><input id="vehiculo-marca" class="form-control bg-light" readonly></div>
<div class="col-md-3"><label for="vehiculo-modelo" class="form-label">Modelo</label><input id="vehiculo-modelo" class="form-control bg-light" readonly></div>
<div class="col-md-3"><label for="vehiculo-anio" class="form-label">Año</label><input id="vehiculo-anio" class="form-control bg-light" readonly></div>
<div class="col-md-3"><label for="vehiculo-color" class="form-label">Color</label><input id="vehiculo-color" class="form-control bg-light" readonly></div>
</div><div id="ot-abiertas" class="mt-3"></div></div></div>
<div class="card border-0 shadow-lg"><div class="card-header bg-soft-warning"><h6 class="card-title mb-0">Datos de la orden</h6></div><div class="card-body p-4"><div class="row g-3">
<div class="col-md-6"><label for="tipo_servicio" class="form-label">Tipo de servicio *</label><select id="tipo_servicio" name="tipo_servicio" class="form-select" required><option value="">Seleccionar</option></select></div>
<div class="col-md-6"><label for="responsableid" class="form-label">Responsable</label><select id="responsableid" name="responsableid" class="form-select"><option value="">Seleccionar</option></select></div>
<div class="col-md-4"><label for="ubicacion" class="form-label">Ubicación</label><input id="ubicacion" name="ubicacion" type="text" class="form-control"></div>
<div class="col-md-4"><label for="kilometraje" class="form-label">Kilometraje</label><input id="kilometraje" name="kilometraje" type="number" class="form-control" min="0" step="1"></div>
<div class="col-md-4"><label for="fecha_compromiso" class="form-label">Fecha compromiso</label><input id="fecha_compromiso" name="fecha_compromiso" type="date" class="form-control"></div>
<div class="col-12"><label for="descripcion_solicitud" class="form-label">Descripción de la solicitud *</label><textarea id="descripcion_solicitud" name="descripcion_solicitud" class="form-control" rows="4" required></textarea></div>
</div><div class="d-flex gap-2 mt-4"><a class="btn btn-light" href="<?= base_url(); ?>/srv_ordenes">Cancelar</a><button id="guardar-orden" type="submit" class="btn btn-primary" data-permiso="SRV_ORDENES|w" disabled>Guardar OT</button></div></div></div></form>
</div></div></div>
<?php footerAdmin($data); ?>
