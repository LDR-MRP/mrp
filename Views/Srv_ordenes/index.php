<?php headerAdmin($data); ?>
<div class="main-content"><div class="page-content"><div class="container-fluid">
<div class="page-title-box d-sm-flex align-items-center justify-content-between shadow-sm rounded px-3 py-2 mb-4">
<h4 class="mb-0">Órdenes de servicio</h4><a href="<?= base_url(); ?>/srv_ordenes">Órdenes de servicio</a></div>
<div class="d-flex justify-content-between align-items-center mb-4">
<p class="text-muted mb-0">Seguimiento de órdenes de servicio.</p>
<a class="btn btn-primary btn-lg shadow-sm" href="<?= base_url(); ?>/srv_ordenes/create" data-permiso="SRV_ORDENES|w"><i class="ri-add-line me-1"></i>Nueva OT</a></div>
<div class="row">
<div class="col-xl-3 col-md-6"><div class="card card-animate border-0 shadow-sm rounded-3"><div class="card-body"><i class="ri-folder-open-line float-end fs-3 text-primary"></i><p class="text-uppercase fw-bold text-muted fs-11">Abiertas</p><h4 id="kpi-abiertas">—</h4></div></div></div>
<div class="col-xl-3 col-md-6"><div class="card card-animate border-0 shadow-sm rounded-3"><div class="card-body"><i class="ri-file-list-3-line float-end fs-3 text-primary"></i><p class="text-uppercase fw-bold text-muted fs-11">Registradas</p><h4 id="kpi-registradas">—</h4></div></div></div>
<div class="col-xl-3 col-md-6"><div class="card card-animate border-0 shadow-sm rounded-3"><div class="card-body"><i class="ri-tools-line float-end fs-3 text-primary"></i><p class="text-uppercase fw-bold text-muted fs-11">En proceso</p><h4 id="kpi-en-proceso">—</h4></div></div></div>
<div class="col-xl-3 col-md-6"><div class="card card-animate border-0 shadow-sm rounded-3"><div class="card-body"><i class="ri-check-line float-end fs-3 text-primary"></i><p class="text-uppercase fw-bold text-muted fs-11">Finalizadas este mes</p><h4 id="kpi-finalizadas">—</h4></div></div></div>
</div><div class="card border-0 shadow-sm"><div class="card-body"><form id="srv-filtros" class="row g-3 mb-4">
<div class="col-md-4 col-xl-2"><label class="form-label" for="estatus">Estatus</label><select id="estatus" name="estatus" class="form-select"><option value="">Todos</option></select></div>
<div class="col-md-4 col-xl-2"><label class="form-label" for="tipo_servicio">Tipo de servicio</label><select id="tipo_servicio" name="tipo_servicio" class="form-select"><option value="">Todos</option></select></div>
<div class="col-md-4 col-xl-2"><label class="form-label" for="vin">VIN</label><input id="vin" name="vin" type="text" class="form-control"></div>
<div class="col-md-4 col-xl-2"><label class="form-label" for="folio">Folio</label><input id="folio" name="folio" type="text" class="form-control"></div>
<div class="col-md-4 col-xl-2"><label class="form-label" for="fecha_desde">Creada desde</label><input id="fecha_desde" name="fecha_desde" type="date" class="form-control"></div>
<div class="col-md-4 col-xl-2"><label class="form-label" for="fecha_hasta">Creada hasta</label><input id="fecha_hasta" name="fecha_hasta" type="date" class="form-control"></div>
<div class="col-12"><button class="btn btn-primary" type="submit">Filtrar</button> <button class="btn btn-light" type="reset">Limpiar</button></div></form>
<div class="table-responsive"><table id="tblOrdenes" class="table table-bordered table-striped align-middle w-100"><thead><tr><th>Folio</th><th>VIN</th><th>Modelo</th><th>Tipo</th><th>Estatus</th><th>Responsable</th><th>Compromiso</th><th>Estimado</th><th>Real</th><th>Acciones</th></tr></thead><tbody></tbody></table></div></div></div>
</div></div></div>
<?php footerAdmin($data); ?>
