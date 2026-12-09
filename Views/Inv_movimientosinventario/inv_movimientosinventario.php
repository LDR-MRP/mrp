<?php headerAdmin($data);
?>
<div id="contentAjax"></div>
<div class="main-content">

    <div class="page-content">
        <div class="container-fluid">

            <!-- start page title -->
            <div class="row">
                <div class="col-12">
                    <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                        <h4 class="mb-sm-0"><?= $data['page_title'] ?></h4>

                        <div class="page-title-right d-flex align-items-center gap-2">
                            <?php if ($_SESSION['permisosMod']['w']) { ?>
                                <a href="<?= base_url() ?>/Inv_movcargamasiva" class="btn btn-success btn-sm">
                                    <i class="ri-file-excel-2-line align-bottom me-1"></i> Cargas Masivas
                                </a>
                                <a href="<?= base_url() ?>/Inv_movventasmasiva" class="btn btn-primary btn-sm">
                                    <i class="ri-file-excel-2-line align-bottom me-1"></i> Carga masiva de ventas (VINs)
                                </a>
                            <?php } ?>
                            <ol class="breadcrumb m-0">
                                <li class="breadcrumb-item"><a href="javascript: void(0);">MRP</a></li>
                                <li class="breadcrumb-item active"><?= $data['page_tag'] ?></li>
                            </ol>
                        </div>

                    </div>
                </div>
            </div>
            <!-- end page title -->


            <style>
                /* ===== Movimientos de inventario ===== */
                .mv-kpi .mv-kpi-label { font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; color: var(--vz-secondary-color, #878a99); }
                .mv-kpi .mv-kpi-valor { font-size: 1.3rem; font-weight: 600; margin: 0; line-height: 1.2; }
                .mv-tabs .nav-link { display: flex; align-items: center; gap: .35rem; font-weight: 500; }
                .mv-tabs .nav-link i { font-size: 1.05rem; }
                #tableMovimientos thead th, #tablaPartidas thead th { font-size: .75rem; text-transform: uppercase; letter-spacing: .03em; color: var(--vz-secondary-color, #878a99); font-weight: 600; }
                #tableMovimientos td { vertical-align: middle; }
                #tableMovimientos .mv-num, #tablaPartidas .mv-num { text-align: right; white-space: nowrap; }
                .mv-seccion { font-size: .75rem; text-transform: uppercase; letter-spacing: .05em; font-weight: 600; color: var(--vz-secondary-color, #878a99); margin-bottom: .75rem; display: flex; align-items: center; gap: .4rem; }
                .mv-seccion i { font-size: 1rem; color: var(--vz-primary, #405189); }
                #tablaPartidas td { vertical-align: top; }
                #tablaPartidas .autocomplete-items { z-index: 1050; max-height: 320px; overflow-y: auto; box-shadow: 0 8px 24px rgba(30, 32, 37, .12); border-radius: .4rem; top: 100%; margin-top: 2px; }
                #tablaPartidas .autocomplete-items .list-group-item { cursor: pointer; }
                .mv-total-box { background: var(--vz-light, #f3f6f9); border-radius: .5rem; padding: .85rem 1.1rem; }
                .mv-total-box .mv-total-label { font-size: .75rem; text-transform: uppercase; letter-spacing: .04em; color: var(--vz-secondary-color, #878a99); }
                .mv-total-box #granTotal { border: 0; background: transparent; font-size: 1.5rem; font-weight: 600; padding: 0; text-align: right; box-shadow: none; width: 11ch; }
                /* Solo se marcan en rojo los campos con error; los correctos se quedan neutros */
                #formMovimiento.was-validated .form-control:valid { border-color: var(--vz-input-border-custom, #ced4da); background-image: none; padding-right: .9rem; }
                #formMovimiento.was-validated .form-select:valid { border-color: var(--vz-input-border-custom, #ced4da); --vz-form-select-bg-icon: none; padding-right: 2.7rem; }
            </style>

            <!-- Indicadores retirados por ahora: pendiente definir cuáles mostrar.
                 actualizarIndicadoresMov() no hace nada si #mvKpiDocs no existe. -->

            <div class="card">
                <div class="card-header">
                    <ul class="nav nav-tabs-custom card-header-tabs border-bottom-0 mv-tabs" role="tablist" id="nav-tab">
                        <li class="nav-item">
                            <a class="nav-link active" data-bs-toggle="tab" href="#listmovimiento" role="tab">
                                <i class="ri-history-line"></i> Movimientos
                            </a>
                        </li>
                        <?php if ($_SESSION['permisosMod']['w']) { ?>
                            <li class="nav-item">
                                <a class="nav-link" data-bs-toggle="tab" href="#agregarMovimiento" role="tab">
                                    <i class="ri-add-circle-line"></i> Nuevo movimiento
                                </a>
                            </li>
                        <?php } ?>
                    </ul>
                </div>
                <!-- end card header -->
                <div class="card-body">
                    <div class="tab-content">
                        <div class="tab-pane active" id="listmovimiento" role="tabpanel">

                            <!-- FILTROS (se aplican al cambiarlos) -->
                            <div class="row g-2 align-items-end mb-3">
                                <div class="col-sm-6 col-xl-3">
                                    <label class="form-label mb-1 fs-12 text-muted">Almacén</label>
                                    <select id="filtroAlmacen" class="form-select form-select-sm">
                                        <option value="">Todos</option>
                                    </select>
                                </div>
                                <div class="col-sm-6 col-xl-3">
                                    <label class="form-label mb-1 fs-12 text-muted">Concepto</label>
                                    <select id="filtroConcepto" class="form-select form-select-sm">
                                        <option value="">Todos</option>
                                    </select>
                                </div>
                                <div class="col-6 col-xl-2">
                                    <label class="form-label mb-1 fs-12 text-muted">Desde</label>
                                    <input type="date" id="filtroFechaInicio" class="form-control form-control-sm">
                                </div>
                                <div class="col-6 col-xl-2">
                                    <label class="form-label mb-1 fs-12 text-muted">Hasta</label>
                                    <input type="date" id="filtroFechaFin" class="form-control form-control-sm">
                                </div>
                                <div class="col-xl-2 d-flex gap-2">
                                    <button id="btnFiltrar" class="btn btn-sm btn-primary flex-grow-1">
                                        <i class="ri-filter-3-line align-middle me-1"></i> Filtrar
                                    </button>
                                    <button id="btnLimpiar" class="btn btn-sm btn-light flex-grow-1">
                                        <i class="ri-close-line align-middle me-1"></i> Limpiar
                                    </button>
                                </div>
                            </div>

                            <table id="tableMovimientos"
                                class="table table-hover dt-responsive nowrap align-middle mb-0"
                                style="width:100%">
                                <thead class="table-light">
                                    <tr>
                                        <th>#</th>
                                        <th>Fecha</th>
                                        <th>Documento</th>
                                        <th>Clave</th>
                                        <th>Producto</th>
                                        <th>Almacén</th>
                                        <th>Concepto</th>
                                        <th>Referencia</th>
                                        <th>Lote</th>
                                        <th class="mv-num">Cantidad</th>
                                        <th class="text-center">Reporte</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>

                        </div>
                        <!-- end tab-pane -->



                        <div class="tab-pane" id="agregarMovimiento" role="tabpanel">
                            <form id="formMovimiento" autocomplete="off" novalidate>

                                <input type="hidden" name="idmovinventario" value="0">

                                <!-- Datos generales -->
                                <div class="mv-seccion"><i class="ri-information-line"></i> Datos del movimiento</div>
                                <div class="row g-3 mb-4">

                                    <div class="col-md-4">
                                        <label class="form-label">Concepto de movimiento <span class="text-danger">*</span></label>
                                        <select class="form-select" id="concepmovid" name="concepmovid" required></select>
                                        <div class="invalid-feedback">Elige el concepto.</div>
                                    </div>

                                    <div class="col-md-4" id="bloqueCPN" style="display:none;">
                                        <label class="form-label" id="labelCPN">Tipo</label>
                                        <input
                                            type="text"
                                            class="form-control"
                                            id="cpnValor"
                                            disabled
                                            readonly>
                                        <select
                                            class="form-select"
                                            id="id_proveedor"
                                            name="id_proveedor"
                                            style="display:none;">
                                            <option value="">-- Seleccione proveedor --</option>
                                        </select>
                                        <select
                                            class="form-select"
                                            id="id_cliente"
                                            name="id_cliente"
                                            style="display:none;"
                                            disabled>
                                            <option value="">-- Seleccione cliente --</option>
                                        </select>
                                    </div>

                                    <div class="col-md-4">
                                        <label class="form-label">Almacén <span class="text-danger">*</span></label>
                                        <select class="form-select" id="almacenid" name="almacenid" required></select>
                                        <div class="invalid-feedback">Elige el almacén.</div>
                                    </div>

                                    <div class="col-md-4">
                                        <label class="form-label">Referencia <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" id="referencia" name="referencia" required placeholder="Factura, remisión, orden...">
                                        <div class="invalid-feedback">Escribe la referencia.</div>
                                    </div>

                                    <div class="col-md-4">
                                        <label class="form-label">Lote</label>
                                        <input type="text" class="form-control" id="lote" name="lote" placeholder="Opcional">
                                    </div>

                                </div>

                                <!-- Partidas -->
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <div class="mv-seccion mb-0"><i class="ri-list-check-2"></i> Partidas</div>
                                    <button type="button" class="btn btn-sm btn-soft-primary" id="btnAddRow">
                                        <i class="ri-add-line align-middle me-1"></i> Agregar partida
                                    </button>
                                </div>

                                <div class="table-responsive border rounded" style="overflow: visible;">
                                    <table class="table table-hover align-middle mb-0" id="tablaPartidas">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width:120px">Cantidad</th>
                                                <th>Producto</th>
                                                <th style="width:150px" class="mv-num">Costo unitario</th>
                                                <th style="width:150px" class="mv-num">Total</th>
                                                <th style="width:56px"></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr>
                                                <td><input name="cantidad[]" type="number" min="0" step="any" class="form-control cantidad" placeholder="0"></td>
                                                <td>
                                                    <div class="position-relative">
                                                        <input type="text" class="form-control invSearch" placeholder="Buscar por clave o descripción...">
                                                    </div>
                                                    <input type="hidden" name="inventarioid[]">
                                                    <input type="hidden" name="series_json[]" class="seriesJson" value="[]">
                                                    <div class="vinBox mt-1" style="display:none;">
                                                        <button type="button" class="btn btn-sm btn-soft-primary btnVines">
                                                            <i class="ri-barcode-line"></i> Seleccionar VINs
                                                        </button>
                                                        <span class="vinResumen small ms-2"></span>
                                                    </div>
                                                </td>
                                                <td><input name="costo_cantidad[]" type="number" min="0" step="any" class="form-control text-end costo" placeholder="0.00"></td>
                                                <td><input name="total[]" type="number" class="form-control text-end total bg-light" readonly placeholder="0.00"></td>
                                                <td class="text-center"><button type="button" class="btn btn-sm btn-icon btn-soft-danger btnDel" title="Quitar partida"><i class="ri-delete-bin-line"></i></button></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>

                                <!-- Total y acciones -->
                                <div class="row mt-3 g-3 align-items-center">
                                    <div class="col-md-6 text-muted fs-12">
                                        <i class="ri-information-line align-middle"></i>
                                        Los campos con <span class="text-danger">*</span> son obligatorios. Agrega al menos una partida con cantidad y producto.
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mv-total-box d-flex justify-content-between align-items-center">
                                            <span class="mv-total-label">Total del movimiento</span>
                                            <div class="d-flex align-items-center"><span class="fs-4 fw-semibold me-1">$</span><input type="text" class="form-control" id="granTotal" readonly value="0.00"></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="d-flex justify-content-end gap-2 mt-4">
                                    <button class="btn btn-light" type="button" id="btnLimpiarMovimiento">
                                        <i class="ri-eraser-line align-middle me-1"></i> Limpiar
                                    </button>
                                    <button class="btn btn-success px-4" type="submit">
                                        <i class="ri-save-3-line align-middle me-1"></i> Registrar movimiento
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- end tab pane -->
                    </div>
                    <!-- end tab content -->
                </div>
                <!-- end card body -->
            </div>
            <!-- end card -->


            <!--end row-->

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



<!-- Modal: selección de VINs para salidas de unidades (tipo P) -->
<div class="modal fade" id="modalVinesMov" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">VINs que salen <small class="text-muted" id="vinesMovProducto"></small></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="input-group mb-2">
                    <span class="input-group-text"><i class="ri-barcode-line"></i></span>
                    <input type="text" class="form-control" id="vinesMovBuscar"
                        placeholder="Escanea o escribe el VIN (Enter para marcarlo)" autocomplete="off">
                </div>
                <div class="small text-muted mb-2" id="vinesMovInfo"></div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th width="40"></th>
                                <th>VIN</th>
                                <th>Color</th>
                                <th>No. motor</th>
                            </tr>
                        </thead>
                        <tbody id="vinesMovBody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <span class="me-auto fw-semibold" id="vinesMovContador">0 seleccionados</span>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="btnVinesMovAceptar">Aceptar</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalViewPrecio" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0">
            <div class="modal-header bg-primary-subtle p-3">
                <h5 class="modal-title">Datos del registro</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <table class="table table-bordered">
                    <tbody>
                        <tr>
                            <td>Clave</td>
                            <td id="celClave"></td>
                        </tr>
                        <tr>
                            <td>Descripción</td>
                            <td id="celDescripcion"></td>
                        </tr>
                        <tr>
                            <td>Impuesto</td>
                            <td id="celImpuesto"></td>
                        </tr>
                        <tr>
                            <td>Fecha creación</td>
                            <td id="celFecha"></td>
                        </tr>
                        <tr>
                            <td>Estado</td>
                            <td id="celEstado"></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="modal-footer">
                <button class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>








<!-- end main content-->
<?php footerAdmin($data); ?>