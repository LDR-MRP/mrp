<?php headerAdmin($data); ?>
<link rel="stylesheet" href="<?= base_url(); ?>/Assets/css/modulos/servicios/servicios.css">
<div class="main-content srv-modulo"><div class="page-content"><div class="container-fluid srv-bandeja" id="srv-bandeja">
<div class="srv-titulo d-flex flex-wrap align-items-center justify-content-between gap-2">
    <h4>Mis actividades</h4><button type="button" id="bt-actualizar" class="btn srv-btn"><i class="ri-refresh-line me-1" aria-hidden="true"></i>Actualizar</button>
</div>
<p id="bt-carga" class="srv-tenue" role="status" aria-live="polite">Cargando actividades…</p>
<?php foreach (['hoy' => 'Hoy', 'proximas' => 'Próximas', 'sin_fecha' => 'Sin fecha'] as $grupo => $titulo): ?>
<section id="bt-seccion-<?= $grupo; ?>" class="d-none" aria-labelledby="bt-titulo-<?= $grupo; ?>"><h5 id="bt-titulo-<?= $grupo; ?>" class="srv-seccion-titulo"><?= $titulo; ?></h5><div id="bt-<?= $grupo; ?>"></div></section>
<?php endforeach; ?>
<div class="modal" id="modal-avance" tabindex="-1" aria-labelledby="titulo-avance" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <form id="form-avance" autocomplete="off">
        <div class="modal-header"><h5 class="modal-title" id="titulo-avance"></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <p id="avance-datos"></p>
            <section id="avance-tramos" class="d-none mb-3" aria-label="Revisión de tramos"></section>
            <fieldset id="avance-espera" class="d-none" disabled>
                <label for="avance-motivo" class="form-label">¿Qué está esperando? *</label>
                <select id="avance-motivo" required class="form-select form-select-lg mb-3"><option value="">Seleccionar</option><option value="secado">Secado</option><option value="curado">Curado</option><option value="otro">Otro</option></select>
                <label for="avance-detalle" class="form-label">Detalle <span id="avance-detalle-obligatorio" class="d-none">*</span></label><input id="avance-detalle" maxlength="255" class="form-control form-control-lg mb-3">
            </fieldset>
            <label for="avance-observaciones" class="form-label">Observaciones</label><textarea id="avance-observaciones" maxlength="500" rows="3" class="form-control"></textarea>
        </div>
        <div class="modal-footer"><button type="button" class="btn srv-btn" data-bs-dismiss="modal">Volver</button><button type="submit" class="btn srv-btn srv-btn-primario">Guardar</button></div>
    </form>
</div></div></div>
</div></div></div>
<script defer src="<?= media(); ?>/js/modulos/servicios/fechas.js?v=<?= time(); ?>"></script>
<script defer src="<?= media(); ?>/js/modulos/servicios/visor.js?v=<?= time(); ?>"></script>
<?php footerAdmin($data); ?>
