<?php foreach (['tipo' => 'Tipo de servicio', 'campo' => 'Campo técnico', 'reactivo' => 'Reactivo de calidad'] as $seccion => $titulo): ?>
<div class="modal fade" id="modal-<?= $seccion; ?>" tabindex="-1" aria-labelledby="titulo-<?= $seccion; ?>" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form class="form-catalogo" data-seccion="<?= $seccion; ?>" autocomplete="off">
        <div class="modal-header"><h5 class="modal-title" id="titulo-<?= $seccion; ?>"><?= $titulo; ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <?php if ($seccion === 'tipo'): ?>
            <label for="tipo-nombre" class="form-label">Nombre *</label><input id="tipo-nombre" name="nombre" maxlength="100" required class="form-control mb-3">
            <label for="tipo-descripcion" class="form-label">Descripción</label><textarea id="tipo-descripcion" name="descripcion" maxlength="255" rows="2" class="form-control mb-3"></textarea>
            <?php elseif ($seccion === 'campo'): ?>
            <label for="campo-etiqueta" class="form-label">Etiqueta *</label><input id="campo-etiqueta" name="etiqueta" maxlength="150" required class="form-control mb-3">
            <label for="campo-tipo-dato" class="form-label">Tipo de dato *</label>
            <select id="campo-tipo-dato" name="tipo_dato" required class="form-select"><option value="">Seleccionar</option><?php foreach (Srv_tipoDatoEnum::cases() as $tipo): ?><option value="<?= $tipo->value; ?>"><?= $tipo->label(); ?></option><?php endforeach; ?></select>
            <div class="form-text mb-3">No se puede cambiar después de guardar.</div>
            <fieldset id="campo-opciones" class="border rounded p-3 mb-3 d-none" disabled>
                <legend class="fs-6">Opciones de la lista</legend>
                <div id="opciones-activas"></div>
                <button type="button" id="agregar-opcion" class="btn btn-sm btn-outline-secondary">Agregar opción</button>
                <div id="opciones-inactivas-bloque" class="mt-3 d-none"><h6 class="text-muted">Inactivas</h6><div id="opciones-inactivas"></div></div>
            </fieldset>
            <?php else: ?>
            <label for="reactivo-descripcion" class="form-label">Descripción *</label><input id="reactivo-descripcion" name="descripcion" maxlength="150" required class="form-control mb-3">
            <div class="form-check mb-2"><input type="checkbox" id="reactivo-foto" name="requiere_foto" class="form-check-input"><label for="reactivo-foto" class="form-check-label">Pedir foto si se rechaza</label></div>
            <?php endif; ?>
            <?php if ($seccion !== 'tipo'): ?>
            <div class="form-check mb-3"><input type="checkbox" id="<?= $seccion; ?>-obligatorio" name="obligatorio" class="form-check-input"><label for="<?= $seccion; ?>-obligatorio" class="form-check-label">Obligatorio</label></div>
            <?php endif; ?>
            <label for="<?= $seccion; ?>-orden" class="form-label">Orden</label><input id="<?= $seccion; ?>-orden" name="orden" type="number" min="0" step="1" class="form-control">
            <div class="form-text">Vacío en un alta: queda al final.</div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Volver</button><button type="submit" class="btn btn-primary">Guardar</button></div>
    </form>
</div></div></div>
<?php endforeach; ?>
