<?php headerAdmin($data); ?>
<link rel="stylesheet" href="<?= base_url(); ?>/Assets/css/modulos/servicios/servicios.css">
<div class="main-content srv-modulo"><div class="page-content"><div class="container-fluid">
<div class="srv-titulo d-flex flex-wrap align-items-center justify-content-between gap-2">
    <h4>Nueva OT</h4>
    <nav aria-label="Ruta"><ol class="breadcrumb">
        <li class="breadcrumb-item">Servicios</li>
        <li class="breadcrumb-item"><a href="<?= base_url(); ?>/srv_ordenes">Órdenes de servicio</a></li>
        <li class="breadcrumb-item active" aria-current="page">Nueva OT</li>
    </ol></nav>
</div>
<form id="formOrden" autocomplete="off">
<div class="srv-card">
    <h2 class="srv-card-titulo">Vehículo</h2>
    <div class="srv-card-body"><div class="row g-3">
        <div class="col-md-8"><label for="vin" class="form-label">VIN *</label><div class="input-group"><input id="vin" name="vin" class="form-control srv-mono" required><button id="buscar-vin" type="button" class="btn srv-btn srv-btn-primario">Buscar VIN</button></div></div>
        <div class="col-12"><div id="vin-resultado" role="status" aria-live="polite" class="srv-tenue">Busca el VIN para consultar el vehículo.</div></div>
        <div class="col-md-3 col-6"><label for="vehiculo-marca" class="form-label">Marca</label><input id="vehiculo-marca" class="form-control srv-lectura-campo" readonly></div>
        <div class="col-md-3 col-6"><label for="vehiculo-modelo" class="form-label">Modelo</label><input id="vehiculo-modelo" class="form-control srv-lectura-campo" readonly></div>
        <div class="col-md-3 col-6"><label for="vehiculo-anio" class="form-label">Año</label><input id="vehiculo-anio" class="form-control srv-lectura-campo" readonly></div>
        <div class="col-md-3 col-6"><label for="vehiculo-color" class="form-label">Color</label><input id="vehiculo-color" class="form-control srv-lectura-campo" readonly></div>
    </div><div id="ot-abiertas" class="mt-3"></div></div>
</div>
<div class="srv-card">
    <h2 class="srv-card-titulo">Datos de la orden</h2>
    <div class="srv-card-body"><div class="row g-3">
        <div class="col-md-6"><label for="tipo_servicio" class="form-label">Tipo de servicio *</label><select id="tipo_servicio" name="tipo_servicio" class="form-select" required aria-describedby="tipos-aviso"><option value="">Seleccionar</option></select><div id="tipos-aviso" class="alert alert-warning d-none mt-2 mb-0" role="status"></div></div>
        <div class="col-md-6"><label for="responsableid" class="form-label">Responsable</label><select id="responsableid" name="responsableid" class="form-select"><option value="">Seleccionar</option></select></div>
        <div class="col-md-4"><label for="ubicacion" class="form-label">Ubicación</label><input id="ubicacion" name="ubicacion" type="text" class="form-control"></div>
        <div class="col-md-4"><label for="kilometraje" class="form-label">Kilometraje</label><input id="kilometraje" name="kilometraje" type="number" class="form-control" min="0" step="1"></div>
        <div class="col-md-4"><label for="fecha_compromiso" class="form-label">Fecha compromiso</label><input id="fecha_compromiso" name="fecha_compromiso" type="date" class="form-control"></div>
        <div class="col-12"><label for="descripcion_solicitud" class="form-label">Descripción de la solicitud *</label><textarea id="descripcion_solicitud" name="descripcion_solicitud" class="form-control" rows="4" required></textarea></div>
    </div>
    <div class="d-flex flex-wrap gap-2 mt-4"><a class="btn srv-btn" href="<?= base_url(); ?>/srv_ordenes">Cancelar</a><button id="guardar-orden" type="submit" class="btn srv-btn srv-btn-primario" data-permiso="SRV_ORDENES|w" disabled>Guardar OT</button></div></div>
</div>
</form>
</div></div></div>
<script defer src="<?= media(); ?>/js/modulos/servicios/fechas.js?v=<?= time(); ?>"></script>
<?php footerAdmin($data); ?>
