<?php headerAdmin($data); ?>
<div class="main-content"><div class="page-content"><div class="container-fluid" id="srv-vin" data-vin="<?= htmlspecialchars($data['vin'], ENT_QUOTES, 'UTF-8'); ?>">
<div class="page-title-box d-sm-flex align-items-center justify-content-between shadow-sm rounded px-3 py-2 mb-4">
<h4 class="mb-0">Consulta por VIN</h4><a href="<?= base_url(); ?>/srv_ordenes">Órdenes de servicio</a></div>
<div class="card border-0 shadow-sm"><div class="card-body">
<form id="srv-buscar-vin" class="row g-3 align-items-end">
<div class="col-md-8 col-xl-5"><label class="form-label" for="vin">VIN</label><input id="vin" name="vin" type="text" class="form-control text-uppercase" required aria-describedby="vin-ayuda"><div id="vin-ayuda" class="form-text">17 caracteres alfanuméricos.</div></div>
<div class="col-md-4"><button id="buscar-vin" class="btn btn-primary" type="submit"><i class="ri-search-line me-1"></i>Buscar</button></div>
</form><p id="vin-resultado" class="text-muted mt-3 mb-0" role="status" aria-live="polite"></p>
</div></div>
<div class="card border-0 shadow-sm"><div class="card-body"><h5 class="card-title">Vehículo</h5><dl class="row mb-0">
<div class="col-md-3"><dt>Marca</dt><dd id="vehiculo-marca">—</dd></div>
<div class="col-md-3"><dt>Modelo</dt><dd id="vehiculo-modelo">—</dd></div>
<div class="col-md-3"><dt>Año</dt><dd id="vehiculo-anio">—</dd></div>
<div class="col-md-3"><dt>Color</dt><dd id="vehiculo-color">—</dd></div>
</dl></div></div>
<div class="card border-0 shadow-sm"><div class="card-body"><h5 class="card-title">Órdenes de servicio del VIN</h5>
<div class="table-responsive"><table id="tblOrdenesVin" class="table table-bordered table-striped align-middle w-100"><thead><tr><th>Folio</th><th>Tipo</th><th>Estatus</th><th>Responsable</th><th>Compromiso</th><th>Estimado</th><th>Real</th><th>Acciones</th></tr></thead><tbody></tbody></table></div>
</div></div>
</div></div></div>
<?php footerAdmin($data); ?>
