<?php headerAdmin($data); ?>
<link rel="stylesheet" href="<?= base_url(); ?>/Assets/css/modulos/servicios/servicios.css">
<div class="main-content srv-modulo"><div class="page-content"><div class="container-fluid" id="srv-vin" data-vin="<?= htmlspecialchars($data['vin'], ENT_QUOTES, 'UTF-8'); ?>">
<div class="srv-titulo d-flex flex-wrap align-items-center justify-content-between gap-2">
    <h4>Consulta por VIN</h4>
    <nav aria-label="Ruta"><ol class="breadcrumb">
        <li class="breadcrumb-item">Servicios</li>
        <li class="breadcrumb-item"><a href="<?= base_url(); ?>/srv_ordenes">Órdenes de servicio</a></li>
        <li class="breadcrumb-item active" aria-current="page">Consulta por VIN</li>
    </ol></nav>
</div>
<div class="srv-card"><div class="srv-card-body">
    <form id="srv-buscar-vin" class="row g-3 align-items-end">
        <div class="col-md-8 col-xl-5"><label class="form-label" for="vin">VIN</label><input id="vin" name="vin" type="text" class="form-control text-uppercase srv-mono" required aria-describedby="vin-ayuda"><div id="vin-ayuda" class="form-text srv-tenue">17 caracteres alfanuméricos.</div></div>
        <div class="col-md-4 align-self-start srv-buscar"><button id="buscar-vin" class="btn srv-btn srv-btn-primario" type="submit"><i class="ri-search-line me-1" aria-hidden="true"></i>Buscar</button></div>
    </form>
    <p id="vin-resultado" class="srv-tenue mt-3 mb-0" role="status" aria-live="polite"></p>
</div></div>
<div class="srv-card">
    <h2 class="srv-card-titulo">Vehículo</h2>
    <dl class="srv-vehiculo">
        <div><dt>Marca</dt><dd id="vehiculo-marca">—</dd></div>
        <div><dt>Modelo</dt><dd id="vehiculo-modelo">—</dd></div>
        <div><dt>Año</dt><dd id="vehiculo-anio">—</dd></div>
        <div><dt>Color</dt><dd id="vehiculo-color">—</dd></div>
    </dl>
</div>
<div class="srv-card">
    <h2 class="srv-card-titulo">Órdenes de servicio del VIN</h2>
    <div class="srv-card-body"><div class="table-responsive"><table id="tblOrdenesVin" class="table srv-tabla align-middle w-100"><thead><tr><th>Folio</th><th>Tipo</th><th>Estatus</th><th>Responsable</th><th>Compromiso</th><th>Estimado</th><th>Real</th><th>Acciones</th></tr></thead><tbody></tbody></table></div></div>
</div>
</div></div></div>
<script defer src="<?= media(); ?>/js/modulos/servicios/fechas.js?v=<?= time(); ?>"></script>
<?php footerAdmin($data); ?>
