<div class="modal fade" id="modal-motivo" tabindex="-1" aria-labelledby="titulo-motivo" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form id="form-motivo" autocomplete="off">
        <div class="modal-header"><h5 class="modal-title" id="titulo-motivo"></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <p id="motivo-datos"></p>
            <fieldset id="motivo-horario" class="row d-none" disabled>
                <div class="col-sm-6"><label for="motivo-inicio" class="form-label">Inicio *</label><input type="datetime-local" step="1" id="motivo-inicio" required class="form-control mb-3"></div>
                <div class="col-sm-6"><label for="motivo-fin" class="form-label">Fin *</label><input type="datetime-local" step="1" id="motivo-fin" required class="form-control mb-3"></div>
            </fieldset>
            <div id="motivo-extra" class="srv-captura mb-3 d-none"></div>
            <label for="motivo-texto" class="form-label">Motivo *</label><textarea id="motivo-texto" minlength="10" maxlength="500" rows="3" required class="form-control"></textarea>
            <div class="form-text">Mínimo 10 caracteres. Queda en el historial.</div>
        </div>
        <div class="modal-footer"><button type="button" class="btn srv-btn" data-bs-dismiss="modal">Volver</button><button type="submit" class="btn srv-btn srv-btn-primario">Guardar</button></div>
    </form>
</div></div></div>
