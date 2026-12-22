<?php headerAdmin($data); ?>
<link rel="stylesheet" href="<?= base_url(); ?>/Assets/css/modulos/servicios/servicios.css">
<div class="main-content srv-modulo"><div class="page-content"><div class="container-fluid">
<div class="srv-titulo d-flex flex-wrap align-items-center justify-content-between gap-2">
    <h4>Catálogos de servicio</h4>
    <nav aria-label="Ruta"><ol class="breadcrumb">
        <li class="breadcrumb-item">Servicios</li>
        <li class="breadcrumb-item active" aria-current="page">Catálogos de servicio</li>
    </ol></nav>
</div>
<div id="srv-catalogos">
    <ul class="nav srv-tabs mb-3" id="cat-tabs-principales" role="tablist">
        <li class="nav-item" role="presentation"><button class="nav-link active" id="cat-tab-servicios" data-bs-toggle="tab" data-bs-target="#cat-panel-servicios" data-catalogo="servicios" type="button" role="tab" aria-controls="cat-panel-servicios" aria-selected="true">Tipos de servicio</button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" id="cat-tab-proveedores" data-bs-toggle="tab" data-bs-target="#cat-panel-proveedores" data-catalogo="proveedores" type="button" role="tab" aria-controls="cat-panel-proveedores" aria-selected="false">Proveedores externos</button></li>
    </ul>
    <div class="tab-content">
        <div class="tab-pane show active" id="cat-panel-servicios" role="tabpanel" aria-labelledby="cat-tab-servicios">
<p class="srv-tenue">Los cambios aplican a las OT nuevas. Las OT ya abiertas conservan su configuración.</p>
<p id="cat-carga" class="srv-tenue" role="status" aria-live="polite">Cargando catálogos…</p>
<div class="row">
    <div class="col-xl-4"><div class="srv-card">
        <div class="srv-card-titulo d-flex justify-content-between align-items-center gap-2">
            <h2 class="srv-card-subtitulo">Tipos de servicio</h2>
            <button type="button" class="btn btn-sm srv-btn srv-btn-primario" data-nuevo="tipo" data-permiso="SRV_CATALOGOS|w">Nuevo tipo</button>
        </div>
        <div id="cat-tipos" class="list-group list-group-flush srv-tipos"></div>
    </div></div>
    <div class="col-xl-8"><div id="cat-detalle" class="srv-card d-none"><div class="srv-card-body">
        <div class="d-flex flex-wrap justify-content-between gap-3">
            <div><h3 id="cat-nombre" class="srv-catalogo-nombre"></h3><p id="cat-datos" class="srv-tenue mb-1"></p><p id="cat-descripcion" class="mb-2"></p></div>
            <div id="cat-acciones" class="srv-acciones d-flex flex-wrap align-items-start gap-2"></div>
        </div>
        <div id="cat-aviso" class="alert alert-warning d-none" role="status"></div>
        <ul class="nav srv-tabs srv-tabs-interna mb-3" role="tablist">
            <li class="nav-item" role="presentation"><button class="nav-link active" id="cat-tab-campos" data-bs-toggle="tab" data-bs-target="#cat-panel-campos" type="button" role="tab" aria-controls="cat-panel-campos" aria-selected="true">Campos técnicos</button></li>
            <li class="nav-item" role="presentation"><button class="nav-link" id="cat-tab-checklist-inicial" data-bs-toggle="tab" data-bs-target="#cat-panel-checklist-inicial" type="button" role="tab" aria-controls="cat-panel-checklist-inicial" aria-selected="false">Checklist de inspección inicial</button></li>
            <li class="nav-item" role="presentation"><button class="nav-link" id="cat-tab-checklist" data-bs-toggle="tab" data-bs-target="#cat-panel-checklist" type="button" role="tab" aria-controls="cat-panel-checklist" aria-selected="false">Checklist de inspección final</button></li>
        </ul>
        <div class="tab-content">
            <div class="tab-pane fade show active" id="cat-panel-campos" role="tabpanel" aria-labelledby="cat-tab-campos">
                <button type="button" class="btn srv-btn mb-3 cat-nuevo-hijo" data-nuevo="campo" data-permiso="SRV_CATALOGOS|w">Nuevo campo</button>
                <div class="table-responsive srv-tabla-marco"><table class="table srv-tabla"><thead><tr><th>Orden</th><th>Etiqueta</th><th>Tipo de dato</th><th>Obligatorio</th><th>Opciones</th><th>Estado</th><th>Acciones</th></tr></thead><tbody id="cat-campos"></tbody></table></div>
            </div>
            <?php foreach (['reactivo_inicial' => ['checklist-inicial', 'checklist_inicial', 'Respuestas: OK o Con observación. Con observación exige de 1 a 3 fotos del reactivo.'],
                'reactivo' => ['checklist', 'checklist', 'Respuestas: Aprobado o Rechazado. Rechazado exige de 1 a 3 fotos del reactivo.']] as $seccion => [$panel, $lista, $ayuda]): ?>
            <div class="tab-pane fade" id="cat-panel-<?= $panel; ?>" role="tabpanel" aria-labelledby="cat-tab-<?= $panel; ?>">
                <p class="srv-tenue mb-2"><?= $ayuda; ?> Máximo 15 reactivos activos.</p>
                <button type="button" class="btn srv-btn mb-3 cat-nuevo-hijo" data-nuevo="<?= $seccion; ?>" data-permiso="SRV_CATALOGOS|w">Nuevo reactivo</button>
                <div class="table-responsive srv-tabla-marco"><table class="table srv-tabla"><thead><tr><th>Orden</th><th>Reactivo</th><th>Obligatorio</th><th>Estado</th><th>Acciones</th></tr></thead><tbody id="cat-<?= $lista; ?>"></tbody></table></div>
            </div>
            <?php endforeach; ?>
        </div>
    </div></div></div>
</div>
        </div>
        <div class="tab-pane" id="cat-panel-proveedores" role="tabpanel" aria-labelledby="cat-tab-proveedores">
            <p id="cat-carga-proveedores" class="srv-tenue" role="status" aria-live="polite">Cargando proveedores…</p>
            <div class="row">
                <div class="col-xl-4"><div class="srv-card">
                    <div class="srv-card-titulo d-flex justify-content-between align-items-center gap-2">
                        <h2 class="srv-card-subtitulo">Tipos de proveedor</h2>
                        <button type="button" class="btn btn-sm srv-btn srv-btn-primario" data-nuevo="tipo_proveedor" data-permiso="SRV_CATALOGOS|w">Nuevo tipo</button>
                    </div>
                    <div id="cat-tipos-proveedor" class="list-group list-group-flush srv-tipos"></div>
                </div></div>
                <div class="col-xl-8"><div id="cat-detalle-proveedor" class="srv-card d-none"><div class="srv-card-body">
                    <div class="d-flex flex-wrap justify-content-between gap-3">
                        <div><h3 id="cat-nombre-proveedor" class="srv-catalogo-nombre"></h3><p id="cat-datos-proveedor" class="srv-tenue mb-1"></p><p id="cat-descripcion-proveedor" class="mb-2"></p></div>
                        <div id="cat-acciones-proveedor" class="srv-acciones d-flex flex-wrap align-items-start gap-2"></div>
                    </div>
                    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
                        <div>
                            <label for="cat-buscar-proveedor" class="form-label">Buscar por razón social o RFC</label>
                            <input id="cat-buscar-proveedor" type="search" class="form-control">
                        </div>
                        <button type="button" class="btn srv-btn" id="cat-nuevo-proveedor" data-nuevo="proveedor" data-permiso="SRV_CATALOGOS|w">Nuevo proveedor</button>
                    </div>
                    <div class="table-responsive srv-tabla-marco"><table class="table srv-tabla">
                        <thead><tr><th>Razón social</th><th>RFC</th><th>Contacto</th><th>Teléfono</th><th>Correo</th><th>Estado</th><th>Acciones</th></tr></thead>
                        <tbody id="cat-proveedor"></tbody>
                    </table></div>
                </div></div></div>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/partials/modales.php'; ?>
</div></div></div>
<?php footerAdmin($data); ?>
