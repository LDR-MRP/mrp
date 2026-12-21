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
    <ul class="nav srv-tabs mb-3" role="tablist" id="inv-tabs">
        <li class="nav-item" role="presentation"><button class="nav-link active" id="inv-tab-configuracion" data-bs-toggle="tab" data-bs-target="#inv-configuracion" type="button" role="tab" aria-controls="inv-configuracion" aria-selected="true">Configuración</button></li>
    </ul>
    <div class="tab-content">
        <div class="tab-pane show active" id="inv-configuracion" role="tabpanel" aria-labelledby="inv-tab-configuracion">
            <?php require __DIR__ . '/partials/configuracion.php'; ?>
        </div>
    </div>
</div></div></div>
<script defer src="<?= media(); ?>/js/modulos/servicios/inventario/index.js?v=<?= time(); ?>"></script>
<script defer src="<?= media(); ?>/js/modulos/servicios/inventario/configuracion.js?v=<?= time(); ?>"></script>
<?php footerAdmin($data); ?>
