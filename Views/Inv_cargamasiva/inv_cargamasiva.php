<?php headerAdmin($data);
$puedeAlta = !empty($_SESSION['permisosMod']['w']);
$puedeAct  = !empty($_SESSION['permisosMod']['u']);
?>
<style>
    /* ===== Carga masiva de inventario ===== */
    .cm-pasos { display: flex; gap: .75rem; flex-wrap: wrap; }
    .cm-paso { flex: 1 1 220px; display: flex; gap: .75rem; align-items: flex-start; padding: 1rem; border: 1px solid var(--vz-border-color, #e9ebec); border-radius: .6rem; background: var(--vz-card-bg, #fff); }
    .cm-paso-num { width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 600; flex-shrink: 0; background: var(--vz-primary-bg-subtle, #e2e5ed); color: var(--vz-primary, #405189); }
    .cm-paso h6 { margin-bottom: .2rem; }
    .cm-paso p { margin: 0; font-size: .8rem; color: var(--vz-secondary-color, #878a99); }

    .cm-opcion { cursor: pointer; border: 2px solid var(--vz-border-color, #e9ebec); border-radius: .6rem; padding: 1rem 1.1rem; height: 100%; transition: border-color .15s, background .15s; display: flex; gap: .85rem; align-items: flex-start; }
    .cm-opcion:hover { border-color: rgba(var(--vz-primary-rgb, 64, 81, 137), .45); }
    .cm-opcion.activa { border-color: var(--vz-primary, #405189); background: rgba(var(--vz-primary-rgb, 64, 81, 137), .05); }
    .cm-opcion .cm-opcion-icono { font-size: 1.6rem; line-height: 1; }
    .cm-opcion h6 { margin-bottom: .25rem; }
    .cm-opcion p { margin: 0; font-size: .8rem; color: var(--vz-secondary-color, #878a99); }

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
    .cm-log thead th { font-size: .75rem; text-transform: uppercase; letter-spacing: .03em; color: var(--vz-secondary-color, #878a99); font-weight: 600; }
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
                            <a href="<?= base_url() ?>/Inv_inventario" class="btn btn-light btn-sm">
                                <i class="ri-arrow-left-line align-bottom me-1"></i> Volver a Inventario
                            </a>
                            <ol class="breadcrumb m-0">
                                <li class="breadcrumb-item"><a href="<?= base_url() ?>/Inv_inventario">Inventario</a></li>
                                <li class="breadcrumb-item active"><?= $data['page_tag'] ?></li>
                            </ol>
                        </div>

                    </div>
                </div>
            </div>
            <!-- end page title -->

            <!-- ===== Cómo funciona ===== -->
            <div class="cm-pasos mb-4">
                <div class="cm-paso">
                    <span class="cm-paso-num">1</span>
                    <div>
                        <h6>Descarga la plantilla</h6>
                        <p>Trae los encabezados correctos, listas desplegables y una hoja de instrucciones.</p>
                        <button type="button" id="btnDescargarPlantilla" class="btn btn-sm btn-success mt-2">
                            <i class="ri-download-2-line align-bottom me-1"></i> Descargar plantilla
                        </button>
                    </div>
                </div>
                <div class="cm-paso">
                    <span class="cm-paso-num">2</span>
                    <div>
                        <h6>Llénala en Excel</h6>
                        <p>Una fila por artículo. No cambies los nombres de los encabezados. Borra la fila de ejemplo.</p>
                    </div>
                </div>
                <div class="cm-paso">
                    <span class="cm-paso-num">3</span>
                    <div>
                        <h6>Elige qué hacer y súbela</h6>
                        <p>Al terminar verás cuántas filas se procesaron y el motivo de las que no.</p>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-body p-4">

                    <!-- ===== Paso 3a: qué quieres hacer ===== -->
                    <h6 class="text-uppercase text-muted fs-12 mb-3">¿Qué quieres hacer?</h6>
                    <!-- Las pestañas se conservan (ocultas) para no cambiar la estructura; las tarjetas las activan -->
                    <ul class="nav d-none" id="nav-tab-carga" role="tablist">
                        <?php if ($puedeAlta) { ?>
                            <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#tabAltas" role="tab">Alta</a></li>
                        <?php } ?>
                        <?php if ($puedeAct) { ?>
                            <li class="nav-item"><a class="nav-link <?= !$puedeAlta ? 'active' : '' ?>" data-bs-toggle="tab" href="#tabActualizacion" role="tab">Actualización</a></li>
                        <?php } ?>
                    </ul>

                    <div class="row g-3 mb-4">
                        <?php if ($puedeAlta) { ?>
                            <div class="col-md-6">
                                <div class="cm-opcion activa" data-tab="#tabAltas" role="button" tabindex="0">
                                    <i class="ri-add-box-line cm-opcion-icono text-success"></i>
                                    <div>
                                        <h6>Dar de alta artículos nuevos</h6>
                                        <p>Inserta solo los artículos que <strong>no existen</strong>. Si la clave ya existe con el mismo tipo, la fila se omite.</p>
                                    </div>
                                </div>
                            </div>
                        <?php } ?>
                        <?php if ($puedeAct) { ?>
                            <div class="col-md-6">
                                <div class="cm-opcion <?= !$puedeAlta ? 'activa' : '' ?>" data-tab="#tabActualizacion" role="button" tabindex="0">
                                    <i class="ri-refresh-line cm-opcion-icono text-warning"></i>
                                    <div>
                                        <h6>Actualizar artículos existentes</h6>
                                        <p>Busca cada clave y cambia solo lo que llenes. Las celdas vacías <strong>conservan</strong> el valor actual.</p>
                                    </div>
                                </div>
                            </div>
                        <?php } ?>
                    </div>

                    <div class="tab-content">

                        <?php if ($puedeAlta) { ?>
                        <div class="tab-pane active" id="tabAltas" role="tabpanel">
                            <form id="formAltasMasivas" autocomplete="off">
                                <label class="cm-drop d-block mb-3" for="archivoAltas">
                                    <input type="file" class="d-none cm-input" id="archivoAltas" name="archivo" accept=".xlsx" required>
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
                                    <button type="submit" class="btn btn-success px-4" id="btnSubirAltas" disabled>
                                        <i class="ri-upload-2-line align-bottom me-1"></i> <span class="cm-btn-txt">Subir y dar de alta</span>
                                    </button>
                                </div>
                            </form>

                            <div id="resultadoAltas" class="mt-4" style="display:none;">
                                <div class="alert mb-3" id="alertResultadoAltas" role="alert"></div>
                                <div class="cm-resumen"></div>
                                <div class="d-flex justify-content-between align-items-center mt-3 mb-2 cm-log-encabezado" style="display:none !important;">
                                    <h6 class="mb-0">Filas no procesadas</h6>
                                    <button type="button" class="btn btn-soft-danger btn-sm" id="btnLogAltas" style="display:none;">
                                        <i class="ri-file-download-line align-bottom me-1"></i> Descargar log completo (Excel)
                                    </button>
                                </div>
                                <div class="cm-log-tabla"></div>
                            </div>
                        </div>
                        <?php } ?>
                        <!-- end tab altas -->

                        <?php if ($puedeAct) { ?>
                        <div class="tab-pane <?= !$puedeAlta ? 'active' : '' ?>" id="tabActualizacion" role="tabpanel">
                            <form id="formActualizacionMasiva" autocomplete="off">
                                <label class="cm-drop d-block mb-3" for="archivoActualizacion">
                                    <input type="file" class="d-none cm-input" id="archivoActualizacion" name="archivo" accept=".xlsx" required>
                                    <div class="cm-drop-vacio">
                                        <i class="ri-upload-cloud-2-line cm-drop-icono d-block mb-2"></i>
                                        <div class="fw-medium">Arrastra aquí tu archivo o <span class="text-primary">haz clic para elegirlo</span></div>
                                        <div class="text-muted fs-12 mt-1">Excel (.xlsx) · máximo 15 MB · si una clave existe como Componente y Refacción, llena TIPO_ELEMENTO</div>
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
                                    <button type="submit" class="btn btn-warning px-4" id="btnSubirActualizacion" disabled>
                                        <i class="ri-refresh-line align-bottom me-1"></i> <span class="cm-btn-txt">Subir y actualizar</span>
                                    </button>
                                </div>
                            </form>

                            <div id="resultadoActualizacion" class="mt-4" style="display:none;">
                                <div class="alert mb-3" id="alertResultadoActualizacion" role="alert"></div>
                                <div class="cm-resumen"></div>
                                <div class="d-flex justify-content-between align-items-center mt-3 mb-2 cm-log-encabezado" style="display:none !important;">
                                    <h6 class="mb-0">Filas no procesadas</h6>
                                    <button type="button" class="btn btn-soft-danger btn-sm" id="btnLogActualizacion" style="display:none;">
                                        <i class="ri-file-download-line align-bottom me-1"></i> Descargar log completo (Excel)
                                    </button>
                                </div>
                                <div class="cm-log-tabla"></div>
                            </div>
                        </div>
                        <?php } ?>
                        <!-- end tab actualizacion -->

                    </div>
                    <!-- end tab content -->
                </div>
                <!-- end card body -->
            </div>
            <!-- end card -->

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
