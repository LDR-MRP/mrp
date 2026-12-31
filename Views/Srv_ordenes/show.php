<?php headerAdmin($data); ?>
<link rel="stylesheet" href="<?= base_url(); ?>/Assets/css/modulos/servicios/servicios.css">
<div class="main-content srv-modulo"><div class="page-content"><div class="container-fluid">
<section id="srv-orden-detalle" data-idorden="<?= (int) $data['idorden']; ?>" aria-busy="true">
    <div class="srv-titulo d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h4>Detalle de la orden de servicio</h4>
        <nav aria-label="Ruta"><ol class="breadcrumb">
            <li class="breadcrumb-item">Servicios</li>
            <li class="breadcrumb-item"><a href="<?= base_url(); ?>/srv_ordenes">Órdenes de servicio</a></li>
            <li class="breadcrumb-item active" aria-current="page" id="ot-ruta">Detalle</li>
        </ol></nav>
    </div>
    <div class="srv-card"><div class="srv-card-body">
        <div class="d-flex flex-wrap justify-content-between gap-3">
            <div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <h2 class="srv-folio" id="ot-folio">Detalle de OT</h2>
                    <span id="ot-estatus" class="srv-chip"></span><span id="ot-tipo" class="srv-chip srv-chip-info"></span>
                </div>
                <div class="srv-meta">
                    <span>VIN <span id="ot-vin" class="srv-mono"></span></span><span id="ot-vehiculo"></span><span id="ot-ubicacion"></span>
                </div>
                <p id="ot-carga" class="srv-carga" role="status" aria-live="polite">Cargando detalle…</p>
            </div>
            <div id="ot-acciones" class="srv-acciones d-flex flex-wrap align-items-start gap-2"></div>
        </div>
        <p id="ot-aviso-documentos" class="alert alert-warning d-none mt-3 mb-0" role="status"></p>
        <ol id="ot-avance" class="srv-avance" aria-label="Avance del flujo"></ol>
    </div></div>
    <div class="srv-indicadores">
        <div class="srv-indicador">
            <p class="srv-indicador-etiqueta">Fecha compromiso</p>
            <p class="srv-indicador-valor" id="ot-compromiso">—</p>
            <p class="srv-indicador-nota" id="ot-compromiso-aviso"></p>
        </div>
        <div class="srv-indicador">
            <p class="srv-indicador-etiqueta">Costo estimado / real</p>
            <p class="srv-indicador-valor"><span id="ot-estimado">—</span> <small>/ <span id="ot-real">—</span></small></p>
            <table class="srv-costos"><tbody id="ot-costos-kpi"></tbody></table>
            <p class="srv-indicador-nota" id="ot-costo-nota"></p>
        </div>
        <div class="srv-indicador">
            <p class="srv-indicador-etiqueta">Horas hombre</p>
            <p class="srv-indicador-valor"><span id="ot-horas">—</span> <small id="ot-horas-estimadas"></small></p>
            <div class="srv-barra" id="ot-horas-barra" role="progressbar" aria-label="Horas hombre contra estimadas" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span style="width: 0"></span></div>
            <p class="srv-indicador-nota" id="ot-horas-nota"></p>
        </div>
        <div class="srv-indicador d-none" id="ot-ind-tramos">
            <p class="srv-indicador-etiqueta">Tiempos por validar</p>
            <p class="srv-indicador-valor" id="ot-tramos">—</p>
            <p class="srv-indicador-nota"><a href="<?= base_url(); ?>/srv_agenda">Validar en la agenda</a></p>
        </div>
    </div>
    <div class="row">
        <div class="col-xl-9 col-lg-8">
            <div class="srv-card">
                <ul class="nav srv-tabs" role="tablist">
                    <?php foreach (['inspeccion' => 'Inspección', 'alcance' => 'Alcance', 'ejecucion' => 'Ejecución', 'calidad' => 'Calidad', 'cierre' => 'Cierre y evidencias', 'historial' => 'Historial'] as $tab => $label): ?>
                    <li class="nav-item" role="presentation"><button class="nav-link <?= $tab === 'inspeccion' ? 'active' : ''; ?>" id="ot-tab-<?= $tab; ?>" data-bs-toggle="tab" data-bs-target="#ot-panel-<?= $tab; ?>" type="button" role="tab" aria-controls="ot-panel-<?= $tab; ?>" aria-selected="<?= $tab === 'inspeccion' ? 'true' : 'false'; ?>"><?= $label; ?></button></li>
                    <?php endforeach; ?>
                </ul>
                <div class="tab-content srv-panel">
                    <?php foreach (['inspeccion', 'alcance', 'ejecucion', 'calidad', 'cierre', 'historial'] as $tab): ?>
                    <div class="tab-pane fade <?= $tab === 'inspeccion' ? 'show active' : ''; ?>" id="ot-panel-<?= $tab; ?>" role="tabpanel" aria-labelledby="ot-tab-<?= $tab; ?>">
                        <?php require __DIR__ . '/partials/tab_' . $tab . '.php'; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <aside class="col-xl-3 col-lg-4" aria-label="Resumen de la OT">
            <div class="srv-card">
                <h3 class="srv-card-titulo">Datos generales</h3>
                <dl class="srv-datos">
                    <dt>Solicitante</dt><dd id="ot-solicitante">—</dd>
                    <dt>Responsable</dt><dd id="ot-responsable">—</dd>
                    <dt>Kilometraje</dt><dd id="ot-kilometraje">—</dd>
                    <dt>Creada</dt><dd id="ot-creada">—</dd>
                    <dt>Solicitud</dt><dd id="ot-solicitud">—</dd>
                </dl>
            </div>
            <div class="srv-card">
                <h3 class="srv-card-titulo">Costos</h3>
                <table class="srv-costos my-2">
                    <thead><tr><th scope="col" class="srv-tenue fw-semibold">Concepto</th><th scope="col" class="srv-tenue fw-semibold text-end">Estimado / real</th></tr></thead>
                    <tbody id="ot-costos-resumen"></tbody>
                </table>
                <p id="ot-sin-costo" class="srv-aviso-curso d-none px-3" role="status"></p>
            </div>
            <div class="srv-card">
                <h3 class="srv-card-titulo">Actividad reciente</h3>
                <ul class="srv-reciente" id="ot-reciente"></ul>
                <div class="srv-reciente-pie"><a href="#ot-panel-historial" id="ot-ver-historial">Ver historial completo</a></div>
            </div>
        </aside>
    </div>
    <?php require __DIR__ . '/partials/modales.php'; ?>
    <?php require __DIR__ . '/../Srv_agenda/partials/modal_motivo.php'; ?>
</section>
</div></div></div>
<script defer src="<?= media(); ?>/js/modulos/servicios/fechas.js?v=<?= time(); ?>"></script>
<script defer src="<?= media(); ?>/js/modulos/servicios/horas-extra.js?v=<?= time(); ?>"></script>
<script defer src="<?= media(); ?>/js/modulos/servicios/inventario/utils.js?v=<?= time(); ?>"></script>
<script defer src="<?= media(); ?>/js/modulos/servicios/proveedores.js?v=<?= time(); ?>"></script>
<script defer src="<?= media(); ?>/js/modulos/servicios/visor.js?v=<?= time(); ?>"></script>
<?php footerAdmin($data); ?>
