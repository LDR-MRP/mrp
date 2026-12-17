<?php headerAdmin($data); ?>
<div class="main-content"><div class="page-content"><div class="container-fluid">
<div class="page-title-box d-sm-flex align-items-center justify-content-between shadow-sm rounded px-3 py-2 mb-4">
<h4 class="mb-0">Catálogos de servicio</h4><span class="text-muted">Servicios</span></div>
<p class="text-muted">Los cambios aplican a las OT nuevas. Las OT ya abiertas conservan su configuración.</p>
<p id="cat-carga" role="status" aria-live="polite">Cargando catálogos…</p>
<div id="srv-catalogos" class="row">
    <div class="col-xl-4"><div class="card border-0 shadow-sm">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0">Tipos de servicio</h5>
            <button type="button" class="btn btn-sm btn-primary" data-nuevo="tipo" data-permiso="SRV_CATALOGOS|w">Nuevo tipo</button>
        </div>
        <div id="cat-tipos" class="list-group list-group-flush"></div>
    </div></div>
    <div class="col-xl-8"><div id="cat-detalle" class="card border-0 shadow-sm d-none"><div class="card-body">
        <div class="d-flex flex-wrap justify-content-between gap-2">
            <div><h5 id="cat-nombre" class="mb-1"></h5><p id="cat-datos" class="text-muted mb-1"></p><p id="cat-descripcion" class="mb-2"></p></div>
            <div id="cat-acciones"></div>
        </div>
        <div id="cat-aviso" class="alert alert-warning d-none" role="status"></div>
        <ul class="nav nav-tabs mb-3" role="tablist">
            <li class="nav-item" role="presentation"><button class="nav-link active" id="cat-tab-campos" data-bs-toggle="tab" data-bs-target="#cat-panel-campos" type="button" role="tab" aria-controls="cat-panel-campos" aria-selected="true">Campos técnicos</button></li>
            <li class="nav-item" role="presentation"><button class="nav-link" id="cat-tab-checklist" data-bs-toggle="tab" data-bs-target="#cat-panel-checklist" type="button" role="tab" aria-controls="cat-panel-checklist" aria-selected="false">Checklist de calidad</button></li>
        </ul>
        <div class="tab-content">
            <div class="tab-pane fade show active" id="cat-panel-campos" role="tabpanel" aria-labelledby="cat-tab-campos">
                <button type="button" class="btn btn-outline-primary mb-3 cat-nuevo-hijo" data-nuevo="campo" data-permiso="SRV_CATALOGOS|w">Nuevo campo</button>
                <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Orden</th><th>Etiqueta</th><th>Tipo de dato</th><th>Obligatorio</th><th>Opciones</th><th>Estado</th><th>Acciones</th></tr></thead><tbody id="cat-campos"></tbody></table></div>
            </div>
            <div class="tab-pane fade" id="cat-panel-checklist" role="tabpanel" aria-labelledby="cat-tab-checklist">
                <button type="button" class="btn btn-outline-primary mb-3 cat-nuevo-hijo" data-nuevo="reactivo" data-permiso="SRV_CATALOGOS|w">Nuevo reactivo</button>
                <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Orden</th><th>Reactivo</th><th>Obligatorio</th><th>Foto si se rechaza</th><th>Estado</th><th>Acciones</th></tr></thead><tbody id="cat-checklist"></tbody></table></div>
            </div>
        </div>
    </div></div></div>
</div>
<?php require __DIR__ . '/partials/modales.php'; ?>
</div></div></div>
<?php footerAdmin($data); ?>
