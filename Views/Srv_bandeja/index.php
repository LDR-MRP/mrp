<?php headerAdmin($data); ?>
<div class="main-content"><div class="page-content"><div class="container-fluid" id="srv-bandeja" style="max-width: 720px">
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0">Mis actividades</h4><button type="button" id="bt-actualizar" class="btn btn-light">Actualizar</button>
</div>
<p id="bt-carga" role="status" aria-live="polite">Cargando actividades…</p>
<?php foreach (['hoy' => 'Hoy', 'proximas' => 'Próximas', 'sin_fecha' => 'Sin fecha'] as $grupo => $titulo): ?>
<section id="bt-seccion-<?= $grupo; ?>" class="d-none" aria-labelledby="bt-titulo-<?= $grupo; ?>"><h5 id="bt-titulo-<?= $grupo; ?>"><?= $titulo; ?></h5><div id="bt-<?= $grupo; ?>"></div></section>
<?php endforeach; ?>
<div class="modal" id="modal-avance" tabindex="-1" aria-labelledby="titulo-avance" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <form id="form-avance" autocomplete="off">
        <div class="modal-header"><h5 class="modal-title" id="titulo-avance"></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <p id="avance-datos"></p>
            <fieldset id="avance-espera" class="d-none" disabled>
                <label for="avance-motivo" class="form-label">¿Qué está esperando? *</label>
                <select id="avance-motivo" required class="form-select form-select-lg mb-3"><option value="">Seleccionar</option><option value="secado">Secado</option><option value="curado">Curado</option><option value="otro">Otro</option></select>
                <label for="avance-detalle" class="form-label">Detalle <span id="avance-detalle-obligatorio" class="d-none">*</span></label><input id="avance-detalle" maxlength="255" class="form-control form-control-lg mb-3">
            </fieldset>
            <label for="avance-observaciones" class="form-label">Observaciones</label><textarea id="avance-observaciones" maxlength="500" rows="3" class="form-control"></textarea>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-lg btn-light" data-bs-dismiss="modal">Volver</button><button type="submit" class="btn btn-lg btn-primary">Guardar</button></div>
    </form>
</div></div></div>
</div></div></div>
<?php footerAdmin($data); ?>
