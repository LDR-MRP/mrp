<?php // Un solo modal de reactivo para los dos checklists: el JS pone el título y el checklist. ?>
<?php foreach (['tipo' => 'Tipo de servicio', 'campo' => 'Campo técnico', 'reactivo' => 'Reactivo', 'tipo_proveedor' => 'Tipo de proveedor', 'proveedor' => 'Proveedor'] as $seccion => $titulo): ?>
<div class="modal fade" id="modal-<?= $seccion; ?>" tabindex="-1" aria-labelledby="titulo-<?= $seccion; ?>" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form class="form-catalogo" data-seccion="<?= $seccion; ?>" autocomplete="off">
        <div class="modal-header"><h5 class="modal-title" id="titulo-<?= $seccion; ?>"><?= $titulo; ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <?php if (in_array($seccion, ['tipo', 'tipo_proveedor'], true)): ?>
            <label for="<?= $seccion; ?>-nombre" class="form-label">Nombre *</label><input id="<?= $seccion; ?>-nombre" name="nombre" maxlength="100" required class="form-control mb-3">
            <label for="<?= $seccion; ?>-descripcion" class="form-label">Descripción</label><textarea id="<?= $seccion; ?>-descripcion" name="descripcion" maxlength="255" rows="2" class="form-control mb-3"></textarea>
            <?php elseif ($seccion === 'proveedor'): ?>
            <label for="proveedor-tipo" class="form-label">Tipo *</label>
            <select id="proveedor-tipo" name="idtipo_proveedor" class="form-select mb-3" required></select>
            <?php foreach (['razon_social' => ['Razón social', 200, true], 'rfc' => ['RFC', 13, true], 'contacto' => ['Contacto', 150, false], 'telefono' => ['Teléfono', 30, false], 'correo' => ['Correo', 150, false]] as $campo => [$etiqueta, $maximo, $requerido]): ?>
            <label for="proveedor-<?= $campo; ?>" class="form-label"><?= $etiqueta; ?><?= $requerido ? ' *' : ''; ?></label>
            <input id="proveedor-<?= $campo; ?>" name="<?= $campo; ?>" maxlength="<?= $maximo; ?>" class="form-control mb-3" <?= $requerido ? 'required' : ''; ?> type="<?= $campo === 'correo' ? 'email' : ($campo === 'telefono' ? 'tel' : 'text'); ?>">
            <?php endforeach; ?>
            <?php elseif ($seccion === 'campo'): ?>
            <label for="campo-etiqueta" class="form-label">Etiqueta *</label><input id="campo-etiqueta" name="etiqueta" maxlength="150" required class="form-control mb-3">
            <label for="campo-tipo-dato" class="form-label">Tipo de dato *</label>
            <select id="campo-tipo-dato" name="tipo_dato" required class="form-select"><option value="">Seleccionar</option><?php foreach (Srv_tipoDatoEnum::cases() as $tipo): ?><option value="<?= $tipo->value; ?>"><?= $tipo->label(); ?></option><?php endforeach; ?></select>
            <div class="form-text mb-3">No se puede cambiar después de guardar.</div>
            <fieldset id="campo-opciones" class="srv-item mb-3 d-none" disabled>
                <legend class="srv-captura-titulo">Opciones de la lista</legend>
                <div id="opciones-activas"></div>
                <button type="button" id="agregar-opcion" class="btn btn-sm srv-btn">Agregar opción</button>
                <div id="opciones-inactivas-bloque" class="mt-3 d-none"><h6 class="srv-tenue">Inactivas</h6><div id="opciones-inactivas"></div></div>
            </fieldset>
            <?php else: ?>
            <label for="reactivo-descripcion" class="form-label">Descripción *</label><input id="reactivo-descripcion" name="descripcion" maxlength="150" required class="form-control mb-3">
            <?php endif; ?>
            <?php if (in_array($seccion, ['campo', 'reactivo'], true)): ?>
            <div class="form-check mb-3"><input type="checkbox" id="<?= $seccion; ?>-obligatorio" name="obligatorio" class="form-check-input"><label for="<?= $seccion; ?>-obligatorio" class="form-check-label">Obligatorio</label></div>
            <?php endif; ?>
            <?php if ($seccion !== 'proveedor'): ?>
            <label for="<?= $seccion; ?>-orden" class="form-label">Orden</label><input id="<?= $seccion; ?>-orden" name="orden" type="number" min="0" step="1" class="form-control">
            <div class="form-text">Vacío en un alta: queda al final.</div>
            <?php endif; ?>
        </div>
        <div class="modal-footer"><button type="button" class="btn srv-btn" data-bs-dismiss="modal">Volver</button><button type="submit" class="btn srv-btn srv-btn-primario">Guardar</button></div>
    </form>
</div></div></div>
<?php endforeach; ?>
