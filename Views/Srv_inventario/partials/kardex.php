<div class="srv-card"><div class="srv-card-body">
    <form id="inv-kardex-filters" class="row align-items-end g-3">
        <div class="col-md-5"><label for="inv-kardex-warehouse" class="form-label">Almacén</label><select id="inv-kardex-warehouse" class="form-select" required></select></div>
        <div class="col-md-5"><label for="inv-kardex-supply" class="form-label">Insumo</label><select id="inv-kardex-supply" class="form-select" required></select></div>
        <div class="col-md-2"><button type="submit" class="btn srv-btn srv-btn-primario w-100">Consultar</button></div>
    </form>
</div></div>
<div class="srv-card">
    <h2 class="srv-card-titulo">Movimientos del insumo</h2>
    <div class="srv-card-body">
        <p id="inv-kardex-status" class="srv-tenue" role="status" aria-live="polite"></p>
        <div class="table-responsive srv-tabla-marco"><table class="table srv-tabla">
            <thead><tr><th>Fecha</th><th>Vale</th><th>Movimiento</th><th>Origen / destino</th><th>Cantidad capturada</th><th>Cantidad base</th><th>Costo unitario base</th><th>Importe</th><th>Existencia resultante</th><th>Valor resultante</th><th>Promedio resultante</th></tr></thead>
            <tbody id="inv-kardex-body"></tbody>
        </table></div>
        <button type="button" class="btn srv-btn d-none" id="inv-kardex-more">Cargar más</button>
    </div>
</div>
