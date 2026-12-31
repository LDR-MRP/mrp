<?php headerAdmin($data); ?>
<link rel="stylesheet" href="<?= base_url(); ?>/Assets/css/modulos/servicios/servicios.css">
<div class="main-content srv-modulo"><div class="page-content"><div class="container-fluid">
    <div class="srv-titulo d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h4>Tarifas</h4>
        <nav aria-label="Ruta"><ol class="breadcrumb">
            <li class="breadcrumb-item">Servicios</li>
            <li class="breadcrumb-item active" aria-current="page">Tarifas</li>
        </ol></nav>
    </div>
    <div class="alert alert-info">La tarifa se congela al asignar. Cambiar el salario o las horas del periodo no afecta las actividades ya asignadas.</div>
    <div class="srv-card">
        <h2 class="srv-card-titulo">Factor de horas extra</h2>
        <div class="srv-card-body">
            <form id="tar-factor-form" class="d-flex flex-wrap gap-2 align-items-end">
                <div>
                    <label for="tar-factor" class="form-label">Multiplicador</label>
                    <input id="tar-factor" type="number" min="1.01" max="5.00" step="0.01" required class="form-control" disabled>
                </div>
                <button type="submit" class="btn srv-btn srv-btn-primario d-none" disabled>Guardar factor</button>
            </form>
            <p class="srv-tenue mt-2 mb-0" id="tar-factor-aviso" role="status">Cargando…</p>
        </div>
    </div>
    <?php foreach ([
        'tecnicos' => ['Técnicos elegibles', ['Técnico', 'Salario neto', 'Periodo', 'Tarifa por hora', 'Estado', 'Acciones']],
        'periodos' => ['Periodos', ['Periodo', 'Horas', 'Estado', 'Acciones']],
    ] as $seccion => [$titulo, $columnas]): ?>
    <div class="srv-card">
        <h2 class="srv-card-titulo"><?= $titulo; ?></h2>
        <div class="srv-card-body">
            <div class="table-responsive srv-tabla-marco"><table class="table srv-tabla">
                <thead><tr><?php foreach ($columnas as $columna): ?><th><?= $columna; ?></th><?php endforeach; ?></tr></thead>
                <tbody id="tar-<?= $seccion; ?>"><tr><td colspan="<?= count($columnas); ?>" class="srv-tenue">Cargando…</td></tr></tbody>
            </table></div>
        </div>
    </div>
    <?php endforeach; ?>

    <div class="modal fade" id="tar-modal" tabindex="-1" aria-labelledby="tar-titulo" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
        <form id="tar-form" autocomplete="off">
            <div class="modal-header"><h5 class="modal-title" id="tar-titulo">Tarifa</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <div class="modal-body">
                <p id="tar-tecnico" class="fw-semibold"></p>
                <label for="tar-salario" class="form-label">Salario neto *</label>
                <input id="tar-salario" type="number" min="0" max="999999999999.99" step="0.01" required class="form-control mb-3">
                <label for="tar-periodo" class="form-label">Periodo *</label>
                <select id="tar-periodo" class="form-select" required></select>
            </div>
            <div class="modal-footer"><button type="button" class="btn srv-btn" data-bs-dismiss="modal">Volver</button><button type="submit" class="btn srv-btn srv-btn-primario">Guardar</button></div>
        </form>
    </div></div></div>

    <div class="modal fade" id="tar-periodo-modal" tabindex="-1" aria-labelledby="tar-periodo-titulo" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
        <form id="tar-periodo-form" autocomplete="off">
            <div class="modal-header"><h5 class="modal-title" id="tar-periodo-titulo">Cambiar horas</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <div class="modal-body">
                <p id="tar-periodo-nombre" class="fw-semibold"></p>
                <label for="tar-horas" class="form-label">Horas por periodo *</label>
                <input id="tar-horas" type="number" min="0.01" max="999999.99" step="0.01" required class="form-control">
                <p class="srv-tenue mt-2">El cambio recalcula las tarifas activas del periodo en todas las plantas.</p>
            </div>
            <div class="modal-footer"><button type="button" class="btn srv-btn" data-bs-dismiss="modal">Volver</button><button type="submit" class="btn srv-btn srv-btn-primario">Vista previa</button></div>
        </form>
    </div></div></div>

    <div class="modal fade" id="tar-historial-modal" tabindex="-1" aria-labelledby="tar-historial-titulo" aria-hidden="true"><div class="modal-dialog modal-xl"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title" id="tar-historial-titulo">Historial de tarifa</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <p id="tar-historial-tecnico" class="fw-semibold"></p>
            <div class="table-responsive srv-tabla-marco"><table class="table srv-tabla">
                <thead><tr><th>Fecha</th><th>Acción</th><th>Periodo</th><th>Salario neto</th><th>Horas</th><th>Tarifa por hora</th><th>Estado</th><th>Motivo</th><th>Usuario (ID)</th></tr></thead>
                <tbody id="tar-historial"></tbody>
            </table></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn srv-btn" data-bs-dismiss="modal">Cerrar</button></div>
    </div></div></div>
</div></div></div>
<script defer src="<?= media(); ?>/js/modulos/servicios/fechas.js?v=<?= time(); ?>"></script>
<?php footerAdmin($data); ?>
