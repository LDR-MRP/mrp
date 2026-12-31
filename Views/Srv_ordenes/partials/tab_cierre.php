<h5>Costos y cierre</h5>
<div class="table-responsive srv-tabla-marco mb-3"><table class="table srv-tabla"><thead><tr><th>Concepto</th><th>Estimado</th><th>Real</th></tr></thead><tbody id="ot-costos"></tbody></table></div>
<section id="ot-extra-pendientes" class="d-none mb-3" aria-label="Horas extra pendientes"></section>
<div id="cierre-proveedores-bloque" class="d-none mb-3">
    <h6>Facturas de proveedores</h6>
    <p id="cierre-aviso-facturas" class="alert alert-warning d-none" role="status"></p>
    <div class="table-responsive srv-tabla-marco"><table class="table srv-tabla">
        <thead><tr><th>Actividad</th><th>Ejecutor</th><th>Factura</th><th>Importe real</th></tr></thead>
        <tbody id="cierre-proveedores"></tbody>
    </table></div>
</div>
<h6>Evidencias</h6><div id="ot-evidencias" class="mb-3"></div>
<form id="form-evidencias" enctype="multipart/form-data"><fieldset disabled>
    <legend>Subir evidencias</legend>
    <label class="form-label" for="evidencias-etapa">Etapa</label>
    <select id="evidencias-etapa" name="etapa" class="form-select mb-3" required>
        <option value="inspeccion">Inspección</option><option value="avance">Avance</option><option value="calidad">Calidad</option><option value="cierre">Cierre</option>
    </select>
    <label class="form-label" for="evidencias-archivos">Archivos</label>
    <input id="evidencias-archivos" name="archivos[]" type="file" multiple required class="form-control mb-3">
    <button type="submit" id="subir-evidencias" class="btn srv-btn srv-btn-primario d-none" data-permiso="SRV_ORDENES|w">Subir evidencias</button>
</fieldset></form>
