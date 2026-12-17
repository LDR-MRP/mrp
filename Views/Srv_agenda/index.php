<?php headerAdmin($data); ?>
<div class="main-content"><div class="page-content"><div class="container-fluid" id="srv-agenda">
<div class="page-title-box d-sm-flex align-items-center justify-content-between shadow-sm rounded px-3 py-2 mb-4">
<h4 class="mb-0">Agenda del taller</h4><span class="text-muted">Servicios</span></div>
<ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item" role="presentation"><button class="nav-link active" id="ag-tab-calendario" data-bs-toggle="tab" data-bs-target="#ag-panel-calendario" type="button" role="tab" aria-controls="ag-panel-calendario" aria-selected="true">Calendario</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link" id="ag-tab-tramos" data-bs-toggle="tab" data-bs-target="#ag-panel-tramos" type="button" role="tab" aria-controls="ag-panel-tramos" aria-selected="false">Tramos por revisar <span id="ag-tramos-total" class="badge bg-warning d-none"></span></button></li>
    <li class="nav-item" role="presentation" data-permiso="SRV_CATALOGOS|r"><button class="nav-link" id="ag-tab-lugares" data-bs-toggle="tab" data-bs-target="#ag-panel-lugares" type="button" role="tab" aria-controls="ag-panel-lugares" aria-selected="false">Lugares</button></li>
</ul>
<div class="tab-content">
    <div class="tab-pane fade show active" id="ag-panel-calendario" role="tabpanel" aria-labelledby="ag-tab-calendario"><div class="row">
        <div class="col-xl-3"><div class="card border-0 shadow-sm">
            <div class="card-header"><h5 class="card-title mb-0">Sin programar</h5></div>
            <div class="card-body">
                <input type="search" id="ag-buscar" class="form-control mb-2" placeholder="Folio, VIN o actividad" aria-label="Buscar actividad sin programar">
                <p id="ag-pendientes-carga" class="text-muted mb-2" role="status" aria-live="polite">Cargando actividades…</p>
                <div id="ag-pendientes" class="overflow-auto" style="max-height: 65vh"></div>
            </div>
        </div></div>
        <div class="col-xl-9"><div class="card border-0 shadow-sm"><div class="card-body">
            <div class="row g-2 mb-3">
                <div class="col-sm-6"><label for="ag-filtro-tecnico" class="form-label">Técnico</label><select id="ag-filtro-tecnico" class="form-select"><option value="">Todos</option></select></div>
                <div class="col-sm-6"><label for="ag-filtro-lugar" class="form-label">Lugar</label><select id="ag-filtro-lugar" class="form-select"><option value="">Todos</option></select></div>
            </div>
            <p class="mb-2"><span class="badge bg-primary">Programada</span> <span class="badge bg-warning">Con empalme aceptado</span> <span class="badge bg-success">Terminada</span></p>
            <p id="ag-calendario-aviso" class="text-danger mb-2" role="status" aria-live="polite"></p>
            <div id="ag-calendario"></div>
        </div></div></div>
    </div></div>
    <div class="tab-pane fade" id="ag-panel-tramos" role="tabpanel" aria-labelledby="ag-tab-tramos"><div class="card border-0 shadow-sm"><div class="card-body">
        <p class="text-muted">Trabajos que rebasaron el máximo de horas o que cerró otra persona. Siguen sumando horas hombre. La marca original siempre se conserva.</p>
        <p id="ag-tramos-carga" role="status" aria-live="polite">Cargando tramos…</p>
        <div class="table-responsive"><table class="table align-middle"><thead><tr><th>OT</th><th>Actividad</th><th>Técnico</th><th>Inicio</th><th>Fin</th><th>Horas</th><th>Por qué</th><th>Observaciones</th><th>Acciones</th></tr></thead><tbody id="ag-tramos"></tbody></table></div>
    </div></div></div>
    <div class="tab-pane fade" id="ag-panel-lugares" role="tabpanel" aria-labelledby="ag-tab-lugares"><div class="card border-0 shadow-sm"><div class="card-body">
        <button type="button" class="btn btn-primary mb-3" id="ag-nuevo-lugar" data-permiso="SRV_CATALOGOS|w">Nuevo lugar</button>
        <p id="ag-lugares-carga" role="status" aria-live="polite">Cargando lugares…</p>
        <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Lugar</th><th>Estado</th><th>Acciones</th></tr></thead><tbody id="ag-lugares"></tbody></table></div>
    </div></div></div>
</div>
<?php require __DIR__ . '/partials/modales.php'; ?>
</div></div></div>
<?php footerAdmin($data); ?>
