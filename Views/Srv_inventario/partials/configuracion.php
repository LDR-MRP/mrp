<ul class="nav srv-tabs srv-tabs-interna mb-3" role="tablist" id="inv-config-tabs">
    <?php foreach (['warehouses' => 'Almacenes', 'supplies' => 'Insumos', 'units' => 'Unidades', 'consumption-centers' => 'Centros de consumo', 'reasons' => 'Motivos', 'parameters' => '% de variación'] as $section => $label): ?>
        <li class="nav-item" role="presentation"><button type="button" role="tab" class="nav-link<?= $section === 'warehouses' ? ' active' : ''; ?>" id="inv-config-tab-<?= $section; ?>" data-section="<?= $section; ?>" aria-controls="inv-config-panel" aria-selected="<?= $section === 'warehouses' ? 'true' : 'false'; ?>" tabindex="<?= $section === 'warehouses' ? '0' : '-1'; ?>"><?= $label; ?></button></li>
    <?php endforeach; ?>
</ul>
<div id="inv-config-panel" role="tabpanel" aria-labelledby="inv-config-tab-warehouses">
    <p id="inv-config-status" class="srv-tenue" role="status" aria-live="polite">Cargando catálogos…</p>
    <div class="row">
        <div class="col-xl-4"><div class="srv-card">
            <div class="srv-card-titulo d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h2 class="srv-card-subtitulo" id="inv-config-list-title">Almacenes</h2>
                <button type="button" class="btn btn-sm srv-btn srv-btn-primario d-none" id="inv-config-new">Nuevo</button>
            </div>
            <div class="srv-card-body pb-2">
                <label for="inv-config-search" class="form-label">Buscar</label>
                <input id="inv-config-search" type="search" class="form-control" placeholder="Clave o nombre">
            </div>
            <div id="inv-config-list" class="list-group list-group-flush srv-tipos"></div>
        </div></div>
        <div class="col-xl-8">
            <div id="inv-config-empty" class="srv-card"><div class="srv-card-body srv-tenue">Selecciona un registro para ver su detalle.</div></div>
            <div id="inv-config-detail" class="srv-card d-none"><div class="srv-card-body">
                <div class="d-flex flex-wrap justify-content-between gap-3 mb-3">
                    <div><h3 id="inv-config-name" class="srv-catalogo-nombre"></h3><p id="inv-config-key" class="srv-tenue mb-1"></p></div>
                    <div id="inv-config-actions" class="srv-acciones d-flex flex-wrap align-items-start gap-2"></div>
                </div>
                <dl id="inv-config-data" class="srv-datos"></dl>
                <div id="inv-config-children" class="d-none">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <h3 id="inv-config-child-title" class="srv-captura-titulo mb-0"></h3>
                        <button type="button" id="inv-config-child-new" class="btn srv-btn d-none"></button>
                    </div>
                    <div class="mb-3"><label for="inv-config-child-search" class="form-label">Buscar</label><input id="inv-config-child-search" type="search" class="form-control"></div>
                    <div class="table-responsive srv-tabla-marco"><table class="table srv-tabla">
                        <thead id="inv-config-child-head"></thead><tbody id="inv-config-child-body"></tbody>
                    </table></div>
                </div>
            </div></div>
        </div>
    </div>
</div>
<div class="modal fade" id="inv-config-modal" tabindex="-1" aria-labelledby="inv-config-modal-title" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form id="inv-config-form" autocomplete="off">
        <div class="modal-header"><h5 id="inv-config-modal-title" class="modal-title"></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body" id="inv-config-fields"></div>
        <div class="modal-footer"><button type="button" class="btn srv-btn" data-bs-dismiss="modal">Volver</button><button type="submit" class="btn srv-btn srv-btn-primario">Guardar</button></div>
    </form>
</div></div></div>
