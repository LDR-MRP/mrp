<div class="modal fade" id="modal-evento" tabindex="-1" aria-labelledby="titulo-evento" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="titulo-evento"></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
    <div class="modal-body"><dl class="row mb-0" id="evento-datos"></dl></div>
    <div class="modal-footer" id="evento-acciones"></div>
</div></div></div>

<div class="modal fade" id="modal-historial" tabindex="-1" aria-labelledby="titulo-historial" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="titulo-historial">Historial de programación</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
    <div class="modal-body" id="historial-lista"></div>
</div></div></div>

<div class="modal fade" id="modal-programar" tabindex="-1" aria-labelledby="titulo-programar" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form id="form-programar" autocomplete="off">
        <div class="modal-header"><h5 class="modal-title" id="titulo-programar"></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <p id="programar-datos" class="srv-tenue"></p>
            <label for="programar-tecnico" class="form-label">Técnico *</label><select id="programar-tecnico" required class="form-select mb-3"></select>
            <p id="programar-sin-tecnicos" class="alert alert-warning py-2 d-none">No hay técnicos en la planta de esta OT. En Roles, el técnico necesita Ver en "Bandeja del técnico".</p>
            <label for="programar-lugar" class="form-label">Lugar</label><select id="programar-lugar" class="form-select mb-3"></select>
            <div class="row">
                <div class="col-sm-6"><label for="programar-inicio" class="form-label">Inicio *</label><input type="datetime-local" id="programar-inicio" required class="form-control mb-3"></div>
                <div class="col-sm-6"><label for="programar-fin" class="form-label">Fin *</label><input type="datetime-local" id="programar-fin" required class="form-control mb-3"></div>
            </div>
            <fieldset id="programar-cambio" class="d-none" disabled><label for="programar-motivo" class="form-label">Motivo del cambio *</label><textarea id="programar-motivo" minlength="10" maxlength="500" rows="2" required class="form-control mb-3"></textarea></fieldset>
            <fieldset id="programar-empalme" class="alert alert-warning d-none" disabled>
                <p class="fw-bold mb-1">El técnico ya tiene otra actividad en ese horario:</p>
                <ul id="programar-empalmes" class="mb-2"></ul>
                <label for="programar-motivo-empalme" class="form-label">Para guardar de todos modos, escribe el motivo *</label><textarea id="programar-motivo-empalme" minlength="10" maxlength="500" rows="2" required class="form-control"></textarea>
            </fieldset>
        </div>
        <div class="modal-footer"><button type="button" class="btn srv-btn" data-bs-dismiss="modal">Volver</button><button type="submit" class="btn srv-btn srv-btn-primario">Guardar</button></div>
    </form>
</div></div></div>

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

<div class="modal fade" id="modal-lugar" tabindex="-1" aria-labelledby="titulo-lugar" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form id="form-lugar" autocomplete="off">
        <div class="modal-header"><h5 class="modal-title" id="titulo-lugar"></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body"><label for="lugar-nombre" class="form-label">Nombre *</label><input id="lugar-nombre" maxlength="100" required class="form-control"></div>
        <div class="modal-footer"><button type="button" class="btn srv-btn" data-bs-dismiss="modal">Volver</button><button type="submit" class="btn srv-btn srv-btn-primario">Guardar</button></div>
    </form>
</div></div></div>
