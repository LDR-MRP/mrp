<div class="srv-card">
    <div class="srv-card-titulo d-flex flex-wrap justify-content-between align-items-center gap-2"><h2 class="srv-card-subtitulo">Vales de almacén</h2><button type="button" class="btn srv-btn srv-btn-primario d-none" id="inv-vale-new">Nuevo vale</button></div>
    <div class="srv-card-body">
        <form id="inv-vale-filters" class="row align-items-end g-3 mb-3">
            <div class="col-md-4 col-xl-3"><label for="inv-vale-filter-warehouse" class="form-label">Almacén</label><select id="inv-vale-filter-warehouse" name="idalmacen" class="form-select"></select></div>
            <div class="col-md-4 col-xl-3"><label for="inv-vale-filter-supply" class="form-label">Insumo</label><select id="inv-vale-filter-supply" name="idinsumo" class="form-select"></select></div>
            <div class="col-md-4 col-xl-3"><label for="inv-vale-filter-type" class="form-label">Tipo</label><select id="inv-vale-filter-type" name="tipo" class="form-select"></select></div>
            <div class="col-md-4 col-xl-3"><label for="inv-vale-filter-from" class="form-label">Desde</label><input id="inv-vale-filter-from" name="fecha_desde" type="date" class="form-control"></div>
            <div class="col-md-4 col-xl-3"><label for="inv-vale-filter-to" class="form-label">Hasta</label><input id="inv-vale-filter-to" name="fecha_hasta" type="date" class="form-control"></div>
            <div class="col-md-4 col-xl-3"><button type="submit" class="btn srv-btn srv-btn-primario">Consultar</button></div>
        </form>
        <p id="inv-vale-status" role="status" aria-live="polite" class="srv-tenue"></p>
        <div class="table-responsive srv-tabla-marco"><table class="table srv-tabla">
            <thead><tr><th>Folio</th><th>Fecha</th><th>Tipo</th><th>Almacén</th><th>Destino</th><th>Detalle</th></tr></thead><tbody id="inv-vale-body"></tbody>
        </table></div>
        <button type="button" id="inv-vale-more" class="btn srv-btn d-none">Cargar más</button>
    </div>
</div>
<div class="srv-card d-none" id="inv-vale-detail">
    <div class="srv-card-titulo d-flex flex-wrap justify-content-between align-items-center gap-2"><h2 class="srv-card-subtitulo" id="inv-vale-detail-title">Detalle del vale</h2><button type="button" id="inv-vale-reverse" class="btn srv-btn srv-btn-peligro d-none">Reversar vale</button></div>
    <div class="srv-card-body">
        <p id="inv-vale-detail-status" class="srv-tenue" role="status" aria-live="polite"></p>
        <dl id="inv-vale-detail-data" class="srv-datos"></dl>
        <div class="table-responsive srv-tabla-marco"><table class="table srv-tabla">
            <thead><tr><th>Insumo</th><th>Almacén</th><th>Movimiento</th><th>Captura</th><th>Factor</th><th>Cantidad base</th><th>Costo unitario base</th><th>Importe</th><th>Existencia</th><th>Valor</th><th>Promedio</th></tr></thead><tbody id="inv-vale-detail-lines"></tbody>
        </table></div>
    </div>
</div>
<div class="modal fade" id="inv-vale-modal" tabindex="-1" aria-labelledby="inv-vale-modal-title" aria-hidden="true"><div class="modal-dialog modal-xl"><div class="modal-content">
    <form id="inv-vale-form" autocomplete="off">
        <div class="modal-header"><h5 class="modal-title" id="inv-vale-modal-title">Nuevo vale</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <div class="row g-3 mb-3">
                <div class="col-md-6"><label for="inv-vale-type" class="form-label">Tipo de vale *</label><select name="tipo" id="inv-vale-type" class="form-select" required></select></div>
                <div class="col-md-6"><label for="inv-vale-warehouse" class="form-label">Almacén *</label><select name="idalmacen" id="inv-vale-warehouse" class="form-select" required></select></div>
                <div class="col-md-6 d-none" id="inv-vale-dest-group"><label for="inv-vale-dest" class="form-label">Almacén destino *</label><select name="idalmacen_destino" id="inv-vale-dest" class="form-select"></select></div>
                <div class="col-md-6 d-none" id="inv-vale-center-group"><label for="inv-vale-center" class="form-label">Centro de consumo *</label><select name="idcentro" id="inv-vale-center" class="form-select"></select></div>
                <div class="col-md-6 d-none" id="inv-vale-receiver-group">
                    <label for="inv-vale-receiver-search" class="form-label">Buscar técnico por nombre</label><input type="search" id="inv-vale-receiver-search" class="form-control mb-2" placeholder="Al menos dos caracteres">
                    <label for="inv-vale-receiver" class="form-label">Técnico que recibe *</label><select id="inv-vale-receiver" name="idtecnico" class="form-select"></select><p id="inv-vale-receiver-status" class="srv-tenue mb-0" role="status"></p>
                </div>
                <div class="col-md-6 d-none" id="inv-vale-provider-group"><label for="inv-vale-provider" class="form-label">Proveedor *</label><input id="inv-vale-provider" name="proveedor" class="form-control" maxlength="255"></div>
                <div class="col-md-6"><label for="inv-vale-reference" class="form-label">Referencia</label><input id="inv-vale-reference" name="referencia" class="form-control" maxlength="255"></div>
                <div class="col-md-6 d-none" id="inv-vale-reason-group"><label for="inv-vale-reason" class="form-label">Motivo *</label><select id="inv-vale-reason" name="idmotivo" class="form-select"></select></div>
                <div class="col-12 d-none" id="inv-vale-motive-group"><label for="inv-vale-motive" class="form-label">Descripción del motivo</label><textarea id="inv-vale-motive" name="motivo_texto" class="form-control" maxlength="500" rows="2"></textarea></div>
            </div>
            <div class="d-flex justify-content-between align-items-center gap-2 mb-2"><h3 class="srv-captura-titulo mb-0">Insumos</h3><button type="button" id="inv-vale-add-line" class="btn srv-btn">Agregar insumo</button></div>
            <p class="srv-tenue" id="inv-vale-cost-hint"></p>
            <div class="table-responsive srv-tabla-marco"><table class="table srv-tabla">
                <thead><tr><th>Insumo</th><th>Unidad de captura</th><th>Cantidad</th><th>Cantidad en unidad base</th><th>Costo por unidad capturada</th><th>Acciones</th></tr></thead>
                <tbody id="inv-vale-lines"></tbody>
            </table></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn srv-btn" data-bs-dismiss="modal">Volver</button><button type="submit" class="btn srv-btn srv-btn-primario">Registrar vale</button></div>
    </form>
</div></div></div>
<div class="modal fade" id="inv-reverse-modal" tabindex="-1" aria-labelledby="inv-reverse-title" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form id="inv-reverse-form" autocomplete="off">
        <div class="modal-header"><h5 class="modal-title" id="inv-reverse-title">Reversar vale</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <p id="inv-reverse-folio" class="fw-semibold"></p>
            <label for="inv-reverse-reason" class="form-label">Motivo del reverso *</label><textarea name="motivo_texto" id="inv-reverse-reason" class="form-control" rows="3" maxlength="500" required></textarea>
        </div>
        <div class="modal-footer"><button type="button" class="btn srv-btn" data-bs-dismiss="modal">Volver</button><button type="submit" class="btn srv-btn srv-btn-peligro">Reversar vale</button></div>
    </form>
</div></div></div>
