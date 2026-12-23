<h5 class="mb-3" id="titulo-ejecucion">Ejecución</h5>
<section id="form-asignaciones" class="d-none mb-3" aria-labelledby="titulo-asignaciones">
    <h6 id="titulo-asignaciones">Asignación de técnicos</h6>
    <dl id="ejecucion-asignaciones" class="srv-lectura srv-ejecucion-lectura"></dl>
    <p class="srv-tenue">Las asignaciones se gestionan en Alcance y Agenda del taller.</p>
</section>
<form id="form-ejecucion" aria-labelledby="titulo-ejecucion"><fieldset disabled>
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
    <div class="table-responsive srv-tabla-marco"><table class="table srv-tabla srv-consumo-tabla" aria-labelledby="ot-almacen-titulo">
        <colgroup><col></colgroup>
        <colgroup><col span="3" class="srv-consumo-numero"></colgroup>
        <colgroup><col span="3" class="srv-consumo-numero"></colgroup>
        <thead>
            <tr><th scope="col" rowspan="2">Insumo</th><th scope="colgroup" colspan="3" class="text-center">Cantidad</th><th scope="colgroup" colspan="3" class="text-center">Importe</th></tr>
            <tr>
                <th scope="col" class="text-end">Estimado</th><th scope="col" class="text-end">Real</th><th scope="col" class="text-end">Desviación</th>
                <th scope="col" class="text-end">Estimado</th><th scope="col" class="text-end">Real</th><th scope="col" class="text-end">Desviación</th>
            </tr>
        </thead>
        <tbody id="ot-almacen-consumo"></tbody>
        <tfoot id="ot-almacen-totales" class="d-none"></tfoot>
    </table></div>
</section>
