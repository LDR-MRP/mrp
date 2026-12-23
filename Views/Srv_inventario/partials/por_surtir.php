<section class="srv-card">
    <h2 class="srv-card-titulo">OT por surtir</h2>
    <div class="srv-card-body">
        <form id="inv-supply-filters" class="row g-3 align-items-end mb-3">
            <div class="col-md-3"><label for="inv-supply-mode" class="form-label">Vista</label><select id="inv-supply-mode" class="form-select"><option value="surtir">Por surtir</option><option value="adicional">Adicional por autorizar</option><option value="devolver">Por devolver</option></select></div>
            <div class="col-md-3"><label for="inv-supply-plant" class="form-label">Planta</label><select id="inv-supply-plant" class="form-select"><option value="">Todas las plantas visibles</option></select></div>
            <div class="col-md-4"><label for="inv-supply-folio" class="form-label">Folio OT</label><input id="inv-supply-folio" type="search" class="form-control" maxlength="60"></div>
            <div class="col-md-2"><button class="btn srv-btn srv-btn-primario" type="submit">Consultar</button></div>
        </form>
        <p id="inv-supply-list-status" class="srv-tenue" role="status"></p>
        <div class="table-responsive srv-tabla-marco"><table class="table srv-tabla"><thead><tr><th>Folio OT</th><th>Planta</th><th>Estado</th><th>Acción</th></tr></thead><tbody id="inv-supply-orders"></tbody></table></div>
        <button type="button" class="btn srv-btn mt-3 d-none" id="inv-supply-more">Cargar más</button>
    </div>
</section>
<section id="inv-supply-detail" class="srv-card d-none" aria-labelledby="inv-supply-detail-title">
    <div class="srv-card-titulo d-flex align-items-center flex-wrap justify-content-between gap-2"><h2 id="inv-supply-detail-title" class="srv-card-subtitulo"></h2>
        <div class="d-flex gap-2"><button type="button" id="inv-supply-issue" class="btn srv-btn srv-btn-primario d-none">Registrar salida</button><button type="button" id="inv-supply-return" class="btn srv-btn d-none">Registrar devolución</button></div>
    </div>
    <div class="srv-card-body"><div class="table-responsive srv-tabla-marco"><table class="table srv-tabla"><thead><tr><th>Insumo</th><th class="text-end">Estimado</th><th class="text-end">Entregado</th><th class="text-end">Devuelto</th><th class="text-end">Pendiente</th><th class="text-end">Tolerancia</th><th class="text-end">Máximo a surtir</th></tr></thead><tbody id="inv-supply-detail-rows"></tbody></table></div></div>
</section>
<div class="modal fade" id="modal-ot-almacen" tabindex="-1" aria-labelledby="titulo-ot-almacen" aria-hidden="true"><div class="modal-dialog modal-lg"><div class="modal-content">
    <form id="form-ot-almacen">
        <div class="modal-header"><h5 class="modal-title" id="titulo-ot-almacen"></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <label for="ot-almacen-id" class="form-label">Almacén</label><select id="ot-almacen-id" class="form-select mb-3" required></select>
            <div id="ot-almacen-receptor">
                <label for="ot-almacen-buscar-tecnico" class="form-label">Buscar técnico receptor</label><input id="ot-almacen-buscar-tecnico" class="form-control mb-2" type="search" autocomplete="off">
                <label for="ot-almacen-tecnico" class="form-label">Técnico receptor</label><select id="ot-almacen-tecnico" class="form-select" required></select><p id="ot-almacen-busqueda" class="srv-tenue small" role="status"></p>
            </div>
            <div class="table-responsive srv-tabla-marco mb-2"><table class="table srv-tabla">
                <thead><tr><th id="ot-almacen-linea-titulo">Insumo</th><th>Unidad</th><th>Cantidad</th><th></th></tr></thead>
                <tbody id="ot-almacen-lineas"></tbody>
            </table></div>
            <button type="button" id="ot-almacen-agregar" class="btn srv-btn">Agregar línea</button>
            <label for="ot-almacen-comentario" class="form-label mt-3">Comentario</label><textarea id="ot-almacen-comentario" class="form-control" maxlength="500" rows="2"></textarea>
            <p class="srv-tenue small">Obligatorio si se surte más de lo pendiente.</p>
            <p id="ot-almacen-estado" class="srv-tenue mt-2" role="status"></p>
        </div>
        <div class="modal-footer"><button type="button" class="btn srv-btn" data-bs-dismiss="modal">Volver</button><button type="submit" id="ot-almacen-guardar" class="btn srv-btn srv-btn-primario">Registrar</button></div>
    </form>
</div></div></div>
