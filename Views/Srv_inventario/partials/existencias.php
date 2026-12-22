<div class="srv-card"><div class="srv-card-body">
    <div class="row align-items-end g-3">
        <div class="col-md-5"><label for="inv-stock-warehouse" class="form-label">Almacén</label><select id="inv-stock-warehouse" class="form-select"></select></div>
        <div class="col-md-5"><label for="inv-stock-search" class="form-label">Buscar insumo</label><input type="search" id="inv-stock-search" class="form-control" placeholder="Clave o descripción"></div>
        <div class="col-md-2"><button type="button" class="btn srv-btn w-100" id="inv-stock-refresh">Actualizar</button></div>
    </div>
</div></div>
<div class="srv-indicadores" id="inv-stock-indicators">
    <?php foreach (['bajo_minimo' => 'Bajo mínimo', 'reorden' => 'Reorden', 'sobre_maximo' => 'Sobre máximo', 'sin_existencia' => 'Sin existencia'] as $status => $label): ?>
    <button type="button" class="srv-indicador text-start" data-stock-status="<?= $status; ?>" aria-pressed="false">
        <span class="srv-indicador-etiqueta d-block"><?= $label; ?></span>
        <span class="srv-indicador-valor" data-stock-count>—</span>
    </button>
    <?php endforeach; ?>
</div>
<div class="srv-card">
    <div class="srv-card-titulo d-flex justify-content-between align-items-center gap-2"><h2 class="srv-card-subtitulo">Existencias por insumo</h2><button type="button" class="btn srv-btn btn-sm" id="inv-stock-all">Mostrar todas</button></div>
    <div class="srv-card-body">
        <p class="srv-tenue" id="inv-stock-status" role="status" aria-live="polite"></p>
        <div class="table-responsive srv-tabla-marco"><table class="table srv-tabla">
            <thead><tr><th>Clave</th><th>Descripción</th><th>Unidad</th><th>Existencia</th><th>Mínimo</th><th>Reorden</th><th>Máximo</th><th>Costo promedio ponderado <span tabindex="0" class="ri-information-line" title="Valor total de las existencias dividido entre la cantidad disponible en el almacén." aria-label="Valor total de las existencias dividido entre la cantidad disponible en el almacén."></span></th><th>Valor total</th><th>Estado</th><th>Kárdex</th></tr></thead>
            <tbody id="inv-stock-body"></tbody>
        </table></div>
    </div>
</div>
