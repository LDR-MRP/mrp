<h5>Ejecución</h5>
<form id="form-asignaciones" class="d-none mb-4"><fieldset disabled>
    <legend>Asignación de técnicos para iniciar</legend>
    <div id="ejecucion-asignaciones"></div><div id="accion-iniciar"></div>
</fieldset></form>
<form id="form-ejecucion"><fieldset disabled>
    <legend>Actividades</legend>
    <div id="ejecucion-actividades"></div>
    <h6>Materiales</h6>
    <div class="table-responsive srv-tabla-marco mb-3"><table class="table srv-tabla">
        <thead><tr><th scope="col">Material</th><th scope="col">Unidad</th><th scope="col" class="text-end">Estimado</th><th scope="col" class="text-end">Consumido</th><th scope="col" class="text-end">Costo unit. real</th><th scope="col" class="text-end">Costo est.</th><th scope="col" class="text-end">Costo real</th></tr></thead>
        <tbody id="ejecucion-materiales"></tbody>
        <tfoot><tr><th scope="row" colspan="5">Total materiales</th><th class="text-end" id="ejecucion-total-estimado">—</th><th class="text-end" id="ejecucion-total-real">—</th></tr></tfoot>
    </table></div>
    <button type="submit" id="guardar-ejecucion" class="btn srv-btn srv-btn-primario d-none" data-permiso="SRV_ORDENES|w">Guardar ejecución</button>
</fieldset></form>
