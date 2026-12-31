<?php headerAdmin($data); ?>
<link rel="stylesheet" href="<?= base_url(); ?>/Assets/css/modulos/servicios/servicios.css">
<div class="main-content srv-modulo"><div class="page-content"><div class="container-fluid" id="srv-agenda">
<div class="srv-titulo d-flex flex-wrap align-items-center justify-content-between gap-2">
    <h4>Agenda del taller</h4>
    <nav aria-label="Ruta"><ol class="breadcrumb">
        <li class="breadcrumb-item">Servicios</li>
        <li class="breadcrumb-item active" aria-current="page">Agenda del taller</li>
    </ol></nav>
</div>
<div class="srv-card">
<ul class="nav srv-tabs" role="tablist">
    <li class="nav-item" role="presentation"><button class="nav-link active" id="ag-tab-calendario" data-bs-toggle="tab" data-bs-target="#ag-panel-calendario" type="button" role="tab" aria-controls="ag-panel-calendario" aria-selected="true">Calendario</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link" id="ag-tab-tramos" data-bs-toggle="tab" data-bs-target="#ag-panel-tramos" type="button" role="tab" aria-controls="ag-panel-tramos" aria-selected="false">Tiempos por validar <span id="ag-tramos-total" class="srv-chip srv-chip-curso ms-1 d-none"></span></button></li>
    <li class="nav-item" role="presentation" data-permiso="SRV_CATALOGOS|r"><button class="nav-link" id="ag-tab-lugares" data-bs-toggle="tab" data-bs-target="#ag-panel-lugares" type="button" role="tab" aria-controls="ag-panel-lugares" aria-selected="false">Lugares</button></li>
</ul>
<div class="tab-content srv-panel">
    <div class="tab-pane fade show active" id="ag-panel-calendario" role="tabpanel" aria-labelledby="ag-tab-calendario"><div class="row g-4">
        <div class="col-xl-3">
            <h5>Sin programar</h5>
            <input type="search" id="ag-buscar" class="form-control mb-2" placeholder="Folio, VIN o actividad" aria-label="Buscar actividad sin programar">
            <p id="ag-pendientes-carga" class="srv-tenue mb-2" role="status" aria-live="polite">Cargando actividades…</p>
            <div id="ag-pendientes" class="overflow-auto srv-pendientes"></div>
        </div>
        <div class="col-xl-9">
            <div class="row g-2 mb-3">
                <div class="col-sm-6"><label for="ag-filtro-tecnico" class="form-label">Técnico</label><select id="ag-filtro-tecnico" class="form-select"><option value="">Todos</option></select></div>
                <div class="col-sm-6"><label for="ag-filtro-lugar" class="form-label">Lugar</label><select id="ag-filtro-lugar" class="form-select"><option value="">Todos</option></select></div>
            </div>
            <ul class="srv-leyenda" aria-label="Colores del calendario">
                <li><span class="srv-muestra srv-evento-programada" aria-hidden="true"></span>Programada</li>
                <li><span class="srv-muestra srv-evento-empalme" aria-hidden="true"></span>Con empalme aceptado</li>
                <li><span class="srv-muestra srv-evento-terminada" aria-hidden="true"></span>Terminada</li>
            </ul>
            <p id="ag-calendario-aviso" class="srv-aviso-peligro mb-2" role="status" aria-live="polite"></p>
            <div id="ag-calendario" class="srv-calendario"></div>
        </div>
    </div></div>
    <div class="tab-pane fade" id="ag-panel-tramos" role="tabpanel" aria-labelledby="ag-tab-tramos">
        <p class="srv-tenue">Trabajos que rebasaron el máximo de horas o que cerró otra persona. Siguen sumando horas hombre. La marca original siempre se conserva.</p>
        <p id="ag-tramos-carga" role="status" aria-live="polite">Cargando tramos…</p>
        <div class="table-responsive srv-tabla-marco"><table class="table srv-tabla"><thead><tr><th>OT</th><th>Actividad</th><th>Técnico</th><th>Inicio</th><th>Fin</th><th>Horas</th><th>Por qué</th><th>Observaciones</th><th>Acciones</th></tr></thead><tbody id="ag-tramos"></tbody></table></div>
    </div>
    <div class="tab-pane fade" id="ag-panel-lugares" role="tabpanel" aria-labelledby="ag-tab-lugares">
        <button type="button" class="btn srv-btn srv-btn-primario mb-3" id="ag-nuevo-lugar" data-permiso="SRV_CATALOGOS|w">Nuevo lugar</button>
        <p id="ag-lugares-carga" role="status" aria-live="polite">Cargando lugares…</p>
        <div class="table-responsive srv-tabla-marco"><table class="table srv-tabla"><thead><tr><th>Lugar</th><th>Estado</th><th>Acciones</th></tr></thead><tbody id="ag-lugares"></tbody></table></div>
    </div>
</div>
</div>
<?php require __DIR__ . '/partials/modales.php'; ?>
</div></div></div>
<script defer src="<?= media(); ?>/js/modulos/servicios/fechas.js?v=<?= time(); ?>"></script>
<script defer src="<?= media(); ?>/js/modulos/servicios/horas-extra.js?v=<?= time(); ?>"></script>
<?php footerAdmin($data); ?>
