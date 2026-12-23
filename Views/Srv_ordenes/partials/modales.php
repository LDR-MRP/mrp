<?php foreach (['cancelar' => 'Cancelar OT', 'no-autorizar' => 'No autorizar', 'comentario' => 'Confirmar acción'] as $modal => $titulo): ?>
<div class="modal fade" id="modal-<?= $modal; ?>" tabindex="-1" aria-labelledby="titulo-<?= $modal; ?>" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form class="form-comentario">
        <div class="modal-header"><h5 class="modal-title" id="titulo-<?= $modal; ?>"><?= $titulo; ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body"><label class="form-label" for="texto-<?= $modal; ?>">Comentario</label><textarea class="form-control" id="texto-<?= $modal; ?>" name="comentario" rows="4" <?= $modal !== 'comentario' ? 'required minlength="10"' : ''; ?>></textarea></div>
        <div class="modal-footer"><button type="button" class="btn srv-btn" data-bs-dismiss="modal">Volver</button><button type="submit" class="btn srv-btn srv-btn-primario">Confirmar</button></div>
    </form>
</div></div></div>
<?php endforeach; ?>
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
            <p id="ot-almacen-estado" class="srv-tenue mt-2" role="status"></p>
        </div>
        <div class="modal-footer"><button type="button" class="btn srv-btn" data-bs-dismiss="modal">Volver</button><button type="submit" id="ot-almacen-guardar" class="btn srv-btn srv-btn-primario">Registrar</button></div>
    </form>
</div></div></div>
<div class="modal fade" id="modal-datos" tabindex="-1" aria-labelledby="titulo-datos" aria-hidden="true"><div class="modal-dialog modal-lg"><div class="modal-content">
    <form id="form-datos">
        <div class="modal-header"><h5 class="modal-title" id="titulo-datos">Editar datos generales</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <fieldset disabled class="modal-body">
            <legend class="visually-hidden">Datos editables de la OT</legend>
            <div class="row g-3">
                <div class="col-md-6"><label for="datos-responsable" class="form-label">Responsable</label><select id="datos-responsable" name="responsableid" class="form-select"></select></div>
                <div class="col-md-6"><label for="datos-ubicacion" class="form-label">Ubicación</label><input id="datos-ubicacion" name="ubicacion" class="form-control"></div>
                <div class="col-md-6"><label for="datos-kilometraje" class="form-label">Kilometraje</label><input id="datos-kilometraje" name="kilometraje" type="number" min="0" step="1" class="form-control"></div>
                <div class="col-md-6"><label for="datos-fecha" class="form-label">Fecha compromiso</label><input id="datos-fecha" name="fecha_compromiso" type="date" class="form-control"></div>
                <div class="col-12"><label for="datos-descripcion" class="form-label">Descripción de la solicitud</label><textarea id="datos-descripcion" name="descripcion_solicitud" required class="form-control"></textarea></div>
            </div>
        </fieldset>
        <div class="modal-footer"><button type="button" class="btn srv-btn" data-bs-dismiss="modal">Volver</button><button type="submit" id="guardar-datos" class="btn srv-btn srv-btn-primario d-none" data-permiso="SRV_ORDENES|w">Guardar datos</button></div>
    </form>
</div></div></div>
<div class="modal fade" id="modal-adicional" tabindex="-1" aria-labelledby="titulo-adicional" aria-hidden="true"><div class="modal-dialog modal-lg"><div class="modal-content">
    <form id="form-adicional">
        <div class="modal-header"><h5 class="modal-title" id="titulo-adicional">Solicitar adicional</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <label for="adicional-descripcion" class="form-label">Descripción</label><textarea id="adicional-descripcion" name="descripcion" class="form-control mb-3" required></textarea>
            <div id="adicional-ejecutor"></div>
            <label for="adicional-horas" class="form-label">Horas estimadas</label><input id="adicional-horas" name="horas_estimadas" type="number" min="0" step="0.01" required class="form-control mb-3">
            <div id="adicional-campos"></div>
            <h6>Materiales</h6><div id="adicional-materiales"></div><button type="button" id="agregar-material-adicional" class="btn srv-btn mb-3">Agregar material</button>
            <p id="adicional-total-materiales" class="srv-tenue"></p><p class="fw-semibold" id="adicional-total"></p><p id="adicional-sin-costo" class="srv-aviso-curso d-none" role="status"></p>
            <label for="adicional-comentario" class="form-label">Comentario</label><textarea id="adicional-comentario" name="comentario" class="form-control"></textarea>
        </div>
        <div class="modal-footer"><button type="button" class="btn srv-btn" data-bs-dismiss="modal">Volver</button><button type="submit" class="btn srv-btn srv-btn-primario" data-permiso="SRV_ORDENES|w">Solicitar</button></div>
    </form>
</div></div></div>
<div class="modal fade" id="modal-calidad" tabindex="-1" aria-labelledby="titulo-calidad" aria-hidden="true"><div class="modal-dialog modal-lg"><div class="modal-content">
    <form id="form-calidad" enctype="multipart/form-data">
        <div class="modal-header"><h5 class="modal-title" id="titulo-calidad">Dictamen de calidad</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <p>Resultado: <span id="calidad-resultado" class="srv-chip srv-chip-info">Pendiente</span></p><input type="hidden" name="resultado" id="calidad-valor">
            <div id="checklist-calidad"></div>
            <label for="calidad-observaciones" class="form-label">Observaciones</label><textarea id="calidad-observaciones" name="observaciones" class="form-control mb-3"></textarea>
            <div id="calidad-pdi-bloque" class="d-none"><label for="calidad-pdi" class="form-label">PDI</label><input id="calidad-pdi" type="file" name="pdi" class="form-control mb-3" disabled></div>
            <label for="calidad-fotos" class="form-label">Fotos generales</label><input id="calidad-fotos" type="file" name="fotos[]" accept="image/*" multiple class="form-control">
        </div>
        <div class="modal-footer"><button type="button" class="btn srv-btn" data-bs-dismiss="modal">Volver</button><button type="submit" id="calidad-guardar" class="btn srv-btn srv-btn-primario" data-permiso="SRV_ORDENES|u" disabled>Completa el checklist</button></div>
    </form>
</div></div></div>

<div class="modal fade" id="modal-documento-proveedor" tabindex="-1" aria-labelledby="titulo-documento-proveedor" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form id="form-documento-proveedor" enctype="multipart/form-data">
        <div class="modal-header"><h5 class="modal-title" id="titulo-documento-proveedor">Cargar documento</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <p id="documento-actividad" class="fw-semibold"></p>
            <div id="documento-importe-bloque" class="d-none mb-3">
                <label for="documento-importe" class="form-label">Importe de la cotización *</label>
                <input id="documento-importe" name="importe_cotizacion" type="number" min="0.01" step="0.01" max="999999999999.99" class="form-control" disabled>
            </div>
            <label for="documento-archivos" class="form-label">Archivos</label>
            <input id="documento-archivos" name="archivos[]" type="file" multiple required class="form-control">
        </div>
        <div class="modal-footer"><button type="button" class="btn srv-btn" data-bs-dismiss="modal">Volver</button><button type="submit" class="btn srv-btn srv-btn-primario" data-permiso="SRV_ORDENES|w">Cargar</button></div>
    </form>
</div></div></div>
