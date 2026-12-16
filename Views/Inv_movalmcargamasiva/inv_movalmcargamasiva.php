<?php headerAdmin($data);
?>
<style>
    /* ===== Carga masiva de traspasos ===== */
    .cm-pasos { display: flex; gap: .75rem; flex-wrap: wrap; }
    .cm-paso { flex: 1 1 220px; display: flex; gap: .75rem; align-items: flex-start; padding: 1rem; border: 1px solid var(--vz-border-color, #e9ebec); border-radius: .6rem; background: var(--vz-card-bg, #fff); }
    .cm-paso-num { width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 600; flex-shrink: 0; background: var(--vz-primary-bg-subtle, #e2e5ed); color: var(--vz-primary, #405189); }
    .cm-paso h6 { margin-bottom: .2rem; }
    .cm-paso p, .cm-paso li { margin: 0; font-size: .8rem; color: var(--vz-secondary-color, #878a99); }
    .cm-paso ul { padding-left: 1rem; margin: 0; }
    .cm-drop { border: 2px dashed var(--vz-border-color, #ced4da); border-radius: .6rem; padding: 2rem 1rem; text-align: center; cursor: pointer; transition: border-color .15s, background .15s; background: var(--vz-light, #f8f9fa); }
    .cm-drop:hover, .cm-drop.arrastrando { border-color: var(--vz-primary, #405189); background: rgba(var(--vz-primary-rgb, 64, 81, 137), .05); }
    .cm-drop i.cm-drop-icono { font-size: 2.4rem; color: var(--vz-primary, #405189); opacity: .8; }
    .cm-drop.con-archivo { border-style: solid; border-color: var(--vz-success, #0ab39c); background: rgba(var(--vz-success-rgb, 10, 179, 156), .05); }
    .cm-archivo { display: none; align-items: center; justify-content: center; gap: .6rem; }
    .cm-drop.con-archivo .cm-archivo { display: flex; }
    .cm-drop.con-archivo .cm-drop-vacio { display: none; }
    .cm-res-kpi { border: 1px solid var(--vz-border-color, #e9ebec); border-radius: .5rem; padding: .75rem 1rem; height: 100%; }
    .cm-res-kpi .cm-res-label { font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; color: var(--vz-secondary-color, #878a99); }
    .cm-res-kpi .cm-res-valor { font-size: 1.4rem; font-weight: 600; }
    .cm-tabla thead th { font-size: .75rem; text-transform: uppercase; letter-spacing: .03em; color: var(--vz-secondary-color, #878a99); font-weight: 600; }
</style>
<div class="main-content">

    <div class="page-content">
        <div class="container-fluid">

            <!-- start page title -->
            <div class="row">
                <div class="col-12">
                    <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                        <h4 class="mb-sm-0"><?= $data['page_title'] ?></h4>

                        <div class="page-title-right d-flex align-items-center gap-2">
                            <a href="<?= base_url() ?>/Inv_movimientosalmacenes" class="btn btn-light btn-sm">
                                <i class="ri-arrow-left-line align-bottom me-1"></i> Volver a Traspasos
                            </a>
                            <ol class="breadcrumb m-0">
                                <li class="breadcrumb-item"><a href="<?= base_url() ?>/Inv_movimientosalmacenes">Traspaso entre almacenes</a></li>
                                <li class="breadcrumb-item active"><?= $data['page_tag'] ?></li>
                            </ol>
                        </div>

                    </div>
                </div>
            </div>
            <!-- end page title -->

            <?php if ($_SESSION['permisosMod']['w']) { ?>

            <!-- ===== Cómo funciona ===== -->
            <div class="cm-pasos mb-4">
                <div class="cm-paso">
                    <span class="cm-paso-num">1</span>
                    <div>
                        <h6>Descarga la plantilla</h6>
                        <p>Trae la lista desplegable de almacenes y una hoja de instrucciones.</p>
                        <button type="button" id="btnDescargarPlantillaMovAlm" class="btn btn-sm btn-success mt-2">
                            <i class="ri-download-2-line align-bottom me-1"></i> Descargar plantilla
                        </button>
                    </div>
                </div>
                <div class="cm-paso">
                    <span class="cm-paso-num">2</span>
                    <div>
                        <h6>Llénala en Excel</h6>
                        <ul>
                            <li>Una fila por artículo. Origen y destino deben ser <strong>distintos</strong> y el origen debe tener existencia.</li>
                            <li>Si la clave existe como Componente y Refacción, llena <strong>TIPO_ELEMENTO</strong>.</li>
                        </ul>
                    </div>
                </div>
                <div class="cm-paso">
                    <span class="cm-paso-num">3</span>
                    <div>
                        <h6>Súbela y revisa el resultado</h6>
                        <p>Las filas con el mismo <strong>almacén origen y destino</strong> se juntan en un solo traspaso (un folio TRF-). Las filas con error se omiten sin afectar a las demás.</p>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-body p-4">
                    <form id="formCargaTraspasos" autocomplete="off">
                        <label class="cm-drop d-block mb-3" for="archivoTraspasos">
                            <input type="file" class="d-none cm-input" id="archivoTraspasos" name="archivo" accept=".xlsx" required>
                            <div class="cm-drop-vacio">
                                <i class="ri-upload-cloud-2-line cm-drop-icono d-block mb-2"></i>
                                <div class="fw-medium">Arrastra aquí tu archivo o <span class="text-primary">haz clic para elegirlo</span></div>
                                <div class="text-muted fs-12 mt-1">Excel (.xlsx) · máximo 15 MB</div>
                            </div>
                            <div class="cm-archivo">
                                <i class="ri-file-excel-2-fill fs-2 text-success"></i>
                                <div class="text-start">
                                    <div class="fw-semibold cm-archivo-nombre"></div>
                                    <div class="text-muted fs-12 cm-archivo-tam"></div>
                                </div>
                                <button type="button" class="btn btn-sm btn-light ms-2 cm-quitar" title="Quitar archivo"><i class="ri-close-line"></i></button>
                            </div>
                        </label>
                        <div class="d-flex justify-content-end">
                            <button type="submit" class="btn btn-success px-4" id="btnSubirTraspasos" disabled>
                                <i class="ri-upload-2-line align-bottom me-1"></i> <span class="cm-btn-txt">Subir y registrar traspasos</span>
                            </button>
                        </div>
                    </form>

                    <div id="resultadoCargaTraspasos" class="mt-4" style="display:none;">
                        <div class="alert mb-3" id="alertResultadoCargaTraspasos" role="alert"></div>
                        <div class="cm-resumen"></div>

                        <div class="cm-docs mt-4" style="display:none;">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <h6 class="mb-0">Traspasos creados</h6>
                                <a href="<?= base_url() ?>/Inv_movimientosalmacenes" class="btn btn-soft-primary btn-sm">
                                    <i class="ri-external-link-line align-bottom me-1"></i> Ver en Traspasos
                                </a>
                            </div>
                            <div class="cm-docs-tabla"></div>
                        </div>

                        <div class="cm-log mt-4" style="display:none;">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <h6 class="mb-0">Filas no procesadas</h6>
                                <button type="button" class="btn btn-soft-danger btn-sm" id="btnLogCargaTraspasos" style="display:none;">
                                    <i class="ri-file-download-line align-bottom me-1"></i> Descargar log completo (Excel)
                                </button>
                            </div>
                            <div class="cm-log-tabla"></div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- end card -->

            <?php } else { ?>
            <div class="card">
                <div class="card-body text-center text-muted py-5">
                    <i class="ri-lock-line fs-1 d-block mb-2"></i>
                    No tienes permisos para registrar traspasos mediante carga masiva.
                </div>
            </div>
            <?php } ?>

        </div>
        <!-- container-fluid -->
    </div>
    <!-- End Page-content -->

    <footer class="footer">
        <div class="container-fluid">
            <div class="row">
                <div class="col-sm-6">
                    <script>
                        document.write(new Date().getFullYear())
                    </script> © LDR.
                </div>
                <div class="col-sm-6">
                    <div class="text-sm-end d-none d-sm-block">
                        LDR Solutions · MRP
                    </div>
                </div>
            </div>
        </div>
    </footer>
</div>

<!-- end main content-->
<?php footerAdmin($data); ?>
