<?php headerAdmin($data); ?>
<link rel="stylesheet" href="<?= base_url(); ?>/Assets/css/modulos/servicios/servicios.css">
<div class="main-content srv-modulo"><div class="page-content"><div class="container-fluid">
    <div class="srv-titulo d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h4>Almacén</h4>
        <nav aria-label="Ruta"><ol class="breadcrumb">
            <li class="breadcrumb-item">Servicios</li>
            <li class="breadcrumb-item active" aria-current="page">Almacén</li>
        </ol></nav>
    </div>
    <ul class="nav srv-tabs mb-3" role="tablist" id="inv-tabs" data-planta-alcance="<?= isset($data['plant_scope']['plantaid']) ? (int)$data['plant_scope']['plantaid'] : ''; ?>">
        <?php foreach (['existencias' => 'Existencias', 'vales' => 'Vales', 'por_surtir' => 'Por surtir', 'kardex' => 'Kárdex', 'configuracion' => 'Configuración'] as $tab => $label): ?>
        <li class="nav-item" role="presentation"><button class="nav-link<?= $tab === 'existencias' ? ' active' : ''; ?>" id="inv-tab-<?= $tab; ?>" data-bs-toggle="tab" data-bs-target="#inv-<?= $tab; ?>" type="button" role="tab" aria-controls="inv-<?= $tab; ?>" aria-selected="<?= $tab === 'existencias' ? 'true' : 'false'; ?>"><?= $label; ?></button></li>
        <?php endforeach; ?>
    </ul>
    <div class="tab-content">
        <?php foreach (['existencias', 'vales', 'por_surtir', 'kardex', 'configuracion'] as $tab): ?>
        <div class="tab-pane<?= $tab === 'existencias' ? ' show active' : ''; ?>" id="inv-<?= $tab; ?>" role="tabpanel" aria-labelledby="inv-tab-<?= $tab; ?>">
            <?php require __DIR__ . '/partials/' . $tab . '.php'; ?>
        </div>
        <?php endforeach; ?>
    </div>
</div></div></div>
<script defer src="<?= media(); ?>/js/modulos/servicios/fechas.js?v=<?= time(); ?>"></script>
<script defer src="<?= media(); ?>/js/modulos/servicios/inventario/utils.js?v=<?= time(); ?>"></script>
<script defer src="<?= media(); ?>/js/modulos/servicios/proveedores.js?v=<?= time(); ?>"></script>
<script defer src="<?= media(); ?>/js/modulos/servicios/inventario/index.js?v=<?= time(); ?>"></script>
<script defer src="<?= media(); ?>/js/modulos/servicios/inventario/configuracion.js?v=<?= time(); ?>"></script>
<script defer src="<?= media(); ?>/js/modulos/servicios/inventario/existencias.js?v=<?= time(); ?>"></script>
<script defer src="<?= media(); ?>/js/modulos/servicios/inventario/vales.js?v=<?= time(); ?>"></script>
<script defer src="<?= media(); ?>/js/modulos/servicios/inventario/kardex.js?v=<?= time(); ?>"></script>
<script defer src="<?= media(); ?>/js/modulos/servicios/inventario/por_surtir.js?v=<?= time(); ?>"></script>
<?php footerAdmin($data); ?>
