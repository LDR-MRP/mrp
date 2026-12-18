<?php foreach (['cancelar' => 'Cancelar OT', 'no-autorizar' => 'No autorizar', 'comentario' => 'Confirmar acción'] as $modal => $titulo): ?>
<div class="modal fade" id="modal-<?= $modal; ?>" tabindex="-1" aria-labelledby="titulo-<?= $modal; ?>" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form class="form-comentario">
        <div class="modal-header"><h5 class="modal-title" id="titulo-<?= $modal; ?>"><?= $titulo; ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body"><label class="form-label" for="texto-<?= $modal; ?>">Comentario</label><textarea class="form-control" id="texto-<?= $modal; ?>" name="comentario" rows="4" <?= $modal !== 'comentario' ? 'required minlength="10"' : ''; ?>></textarea></div>
        <div class="modal-footer"><button type="button" class="btn srv-btn" data-bs-dismiss="modal">Volver</button><button type="submit" class="btn srv-btn srv-btn-primario">Confirmar</button></div>
    </form>
</div></div></div>
<?php endforeach; ?>
<div class="modal fade" id="modal-adicional" tabindex="-1" aria-labelledby="titulo-adicional" aria-hidden="true"><div class="modal-dialog modal-lg"><div class="modal-content">
    <form id="form-adicional">
        <div class="modal-header"><h5 class="modal-title" id="titulo-adicional">Solicitar adicional</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <label for="adicional-descripcion" class="form-label">Descripción</label><textarea id="adicional-descripcion" name="descripcion" class="form-control mb-3" required></textarea>
            <label for="adicional-horas" class="form-label">Horas estimadas</label><input id="adicional-horas" name="horas_estimadas" type="number" min="0" step="0.01" required class="form-control mb-3">
            <label for="adicional-costo" class="form-label">Costo estimado de mano de obra</label><input id="adicional-costo" name="costo_estimado" type="number" min="0" step="0.01" required class="form-control mb-3">
            <div id="adicional-campos"></div>
            <h6>Materiales</h6><div id="adicional-materiales"></div><button type="button" id="agregar-material-adicional" class="btn srv-btn mb-3">Agregar material</button>
            <label for="adicional-comentario" class="form-label">Comentario</label><textarea id="adicional-comentario" name="comentario" class="form-control"></textarea>
        </div>
        <div class="modal-footer"><button type="button" class="btn srv-btn" data-bs-dismiss="modal">Volver</button><button type="submit" class="btn srv-btn srv-btn-primario" data-permiso="SRV_ORDENES|w">Solicitar</button></div>
    </form>
</div></div></div>
<div class="modal fade" id="modal-calidad" tabindex="-1" aria-labelledby="titulo-calidad" aria-hidden="true"><div class="modal-dialog modal-lg"><div class="modal-content">
    <form id="form-calidad" enctype="multipart/form-data">
        <div class="modal-header"><h5 class="modal-title" id="titulo-calidad">Dictamen de calidad</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <p id="calidad-resultado"></p><input type="hidden" name="resultado" id="calidad-valor">
            <div id="checklist-calidad"></div>
            <label for="calidad-observaciones" class="form-label">Observaciones (obligatorias si rechaza)</label><textarea id="calidad-observaciones" name="observaciones" class="form-control mb-3"></textarea>
            <label for="calidad-pdi" class="form-label">PDI (obligatorio si aprueba)</label><input id="calidad-pdi" type="file" name="pdi" class="form-control mb-3">
            <label for="calidad-fotos" class="form-label">Fotos generales</label><input id="calidad-fotos" type="file" name="fotos[]" accept="image/*" multiple class="form-control">
        </div>
        <div class="modal-footer"><button type="button" class="btn srv-btn" data-bs-dismiss="modal">Volver</button><button type="submit" class="btn srv-btn srv-btn-primario" data-permiso="SRV_ORDENES|u">Guardar dictamen</button></div>
    </form>
</div></div></div>
