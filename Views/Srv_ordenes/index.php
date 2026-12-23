<?php headerAdmin($data); ?>
<link rel="stylesheet" href="<?= base_url(); ?>/Assets/css/modulos/servicios/servicios.css">
<div class="main-content srv-modulo"><div class="page-content"><div class="container-fluid">
<div class="srv-titulo d-flex flex-wrap align-items-center justify-content-between gap-2">
    <h4>Órdenes de servicio</h4>
    <nav aria-label="Ruta"><ol class="breadcrumb">
        <li class="breadcrumb-item">Servicios</li>
        <li class="breadcrumb-item active" aria-current="page">Órdenes de servicio</li>
    </ol></nav>
</div>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <p class="srv-tenue mb-0">Seguimiento de órdenes de servicio.</p>
    <a class="btn srv-btn srv-btn-primario" href="<?= base_url(); ?>/srv_ordenes/create" data-permiso="SRV_ORDENES|w"><i class="ri-add-line me-1" aria-hidden="true"></i>Nueva OT</a>
</div>
<div class="srv-indicadores">
    <div class="srv-indicador"><i class="ri-folder-open-line srv-indicador-icono" aria-hidden="true"></i><p class="srv-indicador-etiqueta">Abiertas</p><p class="srv-indicador-valor" id="kpi-abiertas">—</p></div>
    <div class="srv-indicador"><i class="ri-file-list-3-line srv-indicador-icono" aria-hidden="true"></i><p class="srv-indicador-etiqueta">Registradas</p><p class="srv-indicador-valor" id="kpi-registradas">—</p></div>
    <div class="srv-indicador"><i class="ri-tools-line srv-indicador-icono" aria-hidden="true"></i><p class="srv-indicador-etiqueta">En proceso</p><p class="srv-indicador-valor" id="kpi-en-proceso">—</p></div>
    <div class="srv-indicador"><i class="ri-check-line srv-indicador-icono" aria-hidden="true"></i><p class="srv-indicador-etiqueta">Finalizadas este mes</p><p class="srv-indicador-valor" id="kpi-finalizadas">—</p></div>
</div>
<div class="srv-card"><div class="srv-card-body">
    <form id="srv-filtros" class="row g-3 mb-4">
        <div class="col-md-4 col-xl-2"><label class="form-label" for="estatus">Estatus</label><select id="estatus" name="estatus" class="form-select"><option value="">Todos</option></select></div>
        <div class="col-md-4 col-xl-2"><label class="form-label" for="tipo_servicio">Tipo de servicio</label><select id="tipo_servicio" name="tipo_servicio" class="form-select"><option value="">Todos</option></select></div>
        <div class="col-md-4 col-xl-2"><label class="form-label" for="vin">VIN</label><input id="vin" name="vin" type="text" class="form-control"></div>
        <div class="col-md-4 col-xl-2"><label class="form-label" for="folio">Folio</label><input id="folio" name="folio" type="text" class="form-control"></div>
        <div class="col-md-4 col-xl-2"><label class="form-label" for="fecha_desde">Creada desde</label><input id="fecha_desde" name="fecha_desde" type="date" class="form-control"></div>
        <div class="col-md-4 col-xl-2"><label class="form-label" for="fecha_hasta">Creada hasta</label><input id="fecha_hasta" name="fecha_hasta" type="date" class="form-control"></div>
        <div class="col-12 d-flex flex-wrap gap-2"><button class="btn srv-btn srv-btn-primario" type="submit">Filtrar</button><button class="btn srv-btn" type="reset">Limpiar</button></div>
    </form>
    <div class="table-responsive"><table id="tblOrdenes" class="table srv-tabla align-middle w-100"><thead><tr><th>Folio</th><th>VIN</th><th>Modelo</th><th>Tipo</th><th>Estatus</th><th>Responsable</th><th>Compromiso</th><th>Estimado</th><th>Real</th><th>Acciones</th></tr></thead><tbody></tbody></table></div>
</div></div>
</div></div></div>
<script defer src="<?= media(); ?>/js/modulos/servicios/fechas.js?v=<?= time(); ?>"></script>
<?php footerAdmin($data); ?>
