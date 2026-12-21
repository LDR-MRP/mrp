<h5>Ejecución</h5>
<form id="form-asignaciones" class="d-none mb-4"><fieldset disabled>
    <legend>Asignación de técnicos para iniciar</legend>
    <div id="ejecucion-asignaciones"></div><div id="accion-iniciar"></div>
</fieldset></form>
<form id="form-ejecucion"><fieldset disabled>
    <legend>Actividades</legend>
    <div id="ejecucion-actividades"></div>
    <div id="ot-materiales-manuales"><h6>Materiales</h6>
    <div class="table-responsive srv-tabla-marco mb-3"><table class="table srv-tabla">
        <thead><tr><th scope="col">Material</th><th scope="col">Unidad</th><th scope="col" class="text-end">Estimado</th><th scope="col" class="text-end">Consumido</th><th scope="col" class="text-end">Costo unit. real</th><th scope="col" class="text-end">Costo est.</th><th scope="col" class="text-end">Costo real</th></tr></thead>
        <tbody id="ejecucion-materiales"></tbody>
        <tfoot><tr><th scope="row" colspan="5">Total materiales</th><th class="text-end" id="ejecucion-total-estimado">—</th><th class="text-end" id="ejecucion-total-real">—</th></tr></tfoot>
    </table></div></div>
    <button type="submit" id="guardar-ejecucion" class="btn srv-btn srv-btn-primario d-none" data-permiso="SRV_ORDENES|w">Guardar ejecución</button>
</fieldset></form>
<section id="ot-almacen" class="d-none mt-3" aria-labelledby="ot-almacen-titulo">
    <h6 id="ot-almacen-titulo">Materiales de almacén</h6>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <button type="button" id="ot-almacen-salida" class="btn srv-btn srv-btn-primario d-none">Registrar salida</button>
        <button type="button" id="ot-almacen-devolucion" class="btn srv-btn d-none">Registrar devolución</button>
    </div>
    <div class="table-responsive srv-tabla-marco"><table class="table srv-tabla">
        <thead><tr><th>Insumo</th><th>Estimado</th><th>Real</th><th>Desviación</th><th>Importe estimado</th><th>Importe real</th><th>Desviación de importe</th></tr></thead>
        <tbody id="ot-almacen-consumo"></tbody>
    </table></div>
</section>
