<div class="tab-pane" id="tabAsignacion" role="tabpanel">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="mb-1">Asignación de unidades (VIN)</h5>
            <p class="text-muted mb-0 fs-13">
                Consulta todos los VIN del modelo, sin importar su ubicación logística. Solo son asignables los disponibles comercialmente, con número de motor y color.
            </p>
        </div>
        <button type="button" class="btn btn-soft-primary btn-sm" id="btnRecargarAsignacionesVin">
            <i class="ri-refresh-line me-1"></i> Actualizar
        </button>
    </div>

    <div id="resumenAsignacionesPedido" class="mb-3"></div>
    <div id="contenidoAsignacionesPedido">
        <div class="text-center py-4 text-muted">Cargando partidas y asignaciones de VIN...</div>
    </div>
</div>

<!-- Modal de consulta y asignación de VIN -->
<div class="modal fade" id="modalAsignarVinPedido" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-light">
                <div>
                    <h5 class="modal-title mb-0"><i class="ri-truck-line me-1 text-primary"></i> Consultar y asignar VIN al pedido</h5>
                    <small class="text-muted" id="lblSubtituloModalVinPedido"></small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="asig_vin_idpedido_detalle" value="0">
                <div class="row g-2 mb-3">
                    <div class="col-lg-4 col-md-6">
                        <label for="inpBuscarVinPedido" class="form-label mb-1 fs-12">VIN, motor, origen, color o almacén</label>
                        <div class="input-group input-group-sm">
                            <input type="search" class="form-control" id="inpBuscarVinPedido" placeholder="Buscar...">
                            <button type="button" class="btn btn-outline-secondary" id="btnFiltrarVinPedido">Buscar</button>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <label for="filtroEstadoComercialVin" class="form-label mb-1 fs-12">Estado comercial</label>
                        <select class="form-select form-select-sm" id="filtroEstadoComercialVin"><option value="">Todos</option></select>
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <label for="filtroLogisticoVin" class="form-label mb-1 fs-12">Logística</label>
                        <select class="form-select form-select-sm" id="filtroLogisticoVin"><option value="">Todos</option></select>
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <label for="filtroColorVin" class="form-label mb-1 fs-12">Color</label>
                        <select class="form-select form-select-sm" id="filtroColorVin"><option value="">Todos</option></select>
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <label for="filtroAlmacenVin" class="form-label mb-1 fs-12">Almacén</label>
                        <select class="form-select form-select-sm" id="filtroAlmacenVin"><option value="">Todos</option></select>
                    </div>
                    <div class="col-12 d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="soloAsignablesVin">
                            <label class="form-check-label fs-12" for="soloAsignablesVin">Mostrar solo VIN asignables</label>
                        </div>
                        <small id="conteoVinsModal" class="text-muted"></small>
                    </div>
                </div>
                <div class="alert alert-info py-2 fs-12 mb-2" role="status">
                    Los VIN facturados, reservados, asignados, con orden de venta o bloqueados se muestran para consulta, pero no pueden seleccionarse.
                    El estado logístico no restringe la asignación.
                </div>
                <div class="table-responsive" style="max-height: 360px;">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>VIN / Motor / VIN origen</th>
                                <th>Color</th>
                                <th>Almacén</th>
                                <th>Estado comercial / Logística</th>
                                <th class="text-end">Acción</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyVinsDisponiblesPedido">
                            <tr><td colspan="5" class="text-center text-muted py-4">Cargando VINs del modelo...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
