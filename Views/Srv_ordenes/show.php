<?php headerAdmin($data); ?>
<div class="main-content bg-light"><div class="page-content"><div class="container-fluid">
<section id="srv-orden-detalle" data-idorden="<?= (int) $data['idorden']; ?>" aria-busy="true">
    <div class="card border-0 shadow-sm mb-4"><div class="card-body">
        <div class="d-flex flex-wrap justify-content-between gap-3">
            <h4 id="ot-folio">Detalle de OT</h4><a href="<?= base_url(); ?>/srv_ordenes">Órdenes de servicio</a>
        </div>
        <p id="ot-carga" role="status" aria-live="polite">Cargando detalle…</p>
        <dl class="row mb-0">
            <dt class="col-sm-2">VIN</dt><dd class="col-sm-4" id="ot-vin"></dd>
            <dt class="col-sm-2">Estatus</dt><dd class="col-sm-4" id="ot-estatus"></dd>
            <dt class="col-sm-2">Tipo</dt><dd class="col-sm-4" id="ot-tipo"></dd>
            <dt class="col-sm-2">Vehículo</dt><dd class="col-sm-4" id="ot-vehiculo"></dd>
            <dt class="col-sm-2">Solicitante</dt><dd class="col-sm-4" id="ot-solicitante"></dd>
            <dt class="col-sm-2">Responsable</dt><dd class="col-sm-4" id="ot-responsable"></dd>
            <dt class="col-sm-2">Ubicación</dt><dd class="col-sm-4" id="ot-ubicacion"></dd>
            <dt class="col-sm-2">Kilometraje</dt><dd class="col-sm-4" id="ot-kilometraje"></dd>
            <dt class="col-sm-2">Compromiso</dt><dd class="col-sm-4" id="ot-compromiso"></dd>
            <dt class="col-sm-2">Creada</dt><dd class="col-sm-4" id="ot-creada"></dd>
            <dt class="col-sm-2">Solicitud</dt><dd class="col-sm-10" id="ot-solicitud"></dd>
            <dt class="col-sm-2">Total estimado</dt><dd class="col-sm-4" id="ot-estimado"></dd>
            <dt class="col-sm-2">Total real</dt><dd class="col-sm-4" id="ot-real"></dd>
        </dl>
        <div id="ot-acciones" class="d-flex flex-wrap gap-2 mt-3"></div>
    </div></div>
    <ul class="nav nav-tabs mb-3" role="tablist">
        <?php foreach (['inspeccion' => 'Inspección', 'alcance' => 'Alcance', 'ejecucion' => 'Ejecución', 'calidad' => 'Calidad', 'cierre' => 'Cierre y evidencias', 'historial' => 'Historial'] as $tab => $label): ?>
        <li class="nav-item" role="presentation"><button class="nav-link <?= $tab === 'inspeccion' ? 'active' : ''; ?>" id="ot-tab-<?= $tab; ?>" data-bs-toggle="tab" data-bs-target="#ot-panel-<?= $tab; ?>" type="button" role="tab" aria-controls="ot-panel-<?= $tab; ?>" aria-selected="<?= $tab === 'inspeccion' ? 'true' : 'false'; ?>"><?= $label; ?></button></li>
        <?php endforeach; ?>
    </ul>
    <div class="tab-content card card-body shadow-sm">
        <?php foreach (['inspeccion', 'alcance', 'ejecucion', 'calidad', 'cierre', 'historial'] as $tab): ?>
        <div class="tab-pane fade <?= $tab === 'inspeccion' ? 'show active' : ''; ?>" id="ot-panel-<?= $tab; ?>" role="tabpanel" aria-labelledby="ot-tab-<?= $tab; ?>">
            <?php require __DIR__ . '/partials/tab_' . $tab . '.php'; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php require __DIR__ . '/partials/modales.php'; ?>
</section>
</div></div></div>
<?php footerAdmin($data); ?>
