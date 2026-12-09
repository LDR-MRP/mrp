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
                                <a href="<?= base_url() ?>/Inv_movalmcargamasiva" class="btn btn-success btn-sm">
                                    <i class="ri-file-excel-2-line align-bottom me-1"></i> Cargas Masivas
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
                /* ===== Traspasos entre almacenes ===== */
                .ma-tabs .nav-link { display: flex; align-items: center; gap: .35rem; font-weight: 500; }
                .ma-tabs .nav-link i { font-size: 1.05rem; }
                #tableMovimientos thead th, #tablaPartidas thead th, #modalDetalle thead th { font-size: .75rem; text-transform: uppercase; letter-spacing: .03em; color: var(--vz-secondary-color, #878a99); font-weight: 600; }
                #tableMovimientos td { vertical-align: middle; }
                .ma-num { text-align: right; white-space: nowrap; }
                .ma-seccion { font-size: .75rem; text-transform: uppercase; letter-spacing: .05em; font-weight: 600; color: var(--vz-secondary-color, #878a99); margin-bottom: .75rem; display: flex; align-items: center; gap: .4rem; }
                .ma-seccion i { font-size: 1rem; color: var(--vz-primary, #405189); }
                .ma-ruta { display: inline-flex; align-items: center; gap: .4rem; }
                .ma-ruta i { color: var(--vz-secondary-color, #878a99); }
                #tablaPartidas td { vertical-align: top; }
                #tablaPartidas .autocomplete-items { z-index: 1050; max-height: 320px; overflow-y: auto; box-shadow: 0 8px 24px rgba(30, 32, 37, .12); border-radius: .4rem; top: 100%; margin-top: 2px; }
                #tablaPartidas .autocomplete-items .list-group-item { cursor: pointer; }
                .ma-total-box { background: var(--vz-light, #f3f6f9); border-radius: .5rem; padding: .85rem 1.1rem; }
                .ma-total-box .ma-total-label { font-size: .75rem; text-transform: uppercase; letter-spacing: .04em; color: var(--vz-secondary-color, #878a99); }
                .ma-total-box #granTotal { border: 0; background: transparent; font-size: 1.5rem; font-weight: 600; padding: 0; text-align: right; box-shadow: none; width: 11ch; }
                .ma-flecha { display: flex; align-items: center; justify-content: center; padding-top: 1.9rem; font-size: 1.4rem; color: var(--vz-secondary-color, #878a99); }
                #formMovimiento.was-validated .form-control:valid { border-color: var(--vz-input-border-custom, #ced4da); background-image: none; padding-right: .9rem; }
                #formMovimiento.was-validated .form-select:valid { border-color: var(--vz-input-border-custom, #ced4da); --vz-form-select-bg-icon: none; padding-right: 2.7rem; }
            </style>

            <div class="card">
                <div class="card-header">
                    <ul class="nav nav-tabs-custom card-header-tabs border-bottom-0 ma-tabs" role="tablist" id="nav-tab">
                        <li class="nav-item">
                            <a class="nav-link active" data-bs-toggle="tab" href="#listmovimiento" role="tab">
                                <i class="ri-arrow-left-right-line"></i> Traspasos
                            </a>
                        </li>
                        <?php if ($_SESSION['permisosMod']['w']) { ?>
                            <li class="nav-item">
                                <a class="nav-link" data-bs-toggle="tab" href="#agregarMovimiento" role="tab">
                                    <i class="ri-add-circle-line"></i> Nuevo traspaso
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
                                    <label class="form-label mb-1 fs-12 text-muted">Almacén origen</label>
                                    <select id="filtroOrigen" class="form-select form-select-sm">
                                        <option value="">Todos</option>
                                    </select>
                                </div>
                                <div class="col-sm-6 col-xl-3">
                                    <label class="form-label mb-1 fs-12 text-muted">Almacén destino</label>
                                    <select id="filtroDestino" class="form-select form-select-sm">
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
                                        <th>Folio</th>
                                        <th>Fecha</th>
                                        <th>Almacén origen</th>
                                        <th>Almacén destino</th>
                                        <th>Referencia</th>
                                        <th>Lote</th>
                                        <th class="text-center">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>

                        </div>
                        <!-- end tab-pane -->




                        <div class="tab-pane" id="agregarMovimiento" role="tabpanel">
                            <form id="formMovimiento" autocomplete="off" novalidate>

                                <input type="hidden" name="idmovinventario" value="0">

                                <!-- Origen y destino -->
                                <div class="ma-seccion"><i class="ri-route-line"></i> Ruta del traspaso</div>
                                <div class="row g-3 mb-3">
                                    <div class="col-md">
                                        <label class="form-label">Almacén origen <span class="text-danger">*</span></label>
                                        <select class="form-select" id="almacen_origenid" name="almacen_origenid" required></select>
                                        <div class="invalid-feedback">Elige el almacén de origen.</div>
                                    </div>
                                    <div class="col-md-auto d-none d-md-flex ma-flecha"><i class="ri-arrow-right-line"></i></div>
                                    <div class="col-md">
                                        <label class="form-label">Almacén destino <span class="text-danger">*</span></label>
                                        <select class="form-select" id="almacen_destinoid" name="almacen_destinoid" required></select>
                                        <div class="invalid-feedback" id="destinoFeedback">Elige el almacén de destino.</div>
                                    </div>
                                </div>

                                <div class="ma-seccion mt-4"><i class="ri-information-line"></i> Datos del traspaso</div>
                                <div class="row g-3 mb-4">
                                    <div class="col-md-6">
                                        <label class="form-label">Referencia <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" id="referencia" name="referencia" required placeholder="Motivo, orden, solicitud...">
                                        <div class="invalid-feedback">Escribe la referencia.</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Lote</label>
                                        <input type="text" class="form-control" id="lote" name="lote" placeholder="Opcional">
                                    </div>
                                </div>

                                <!-- Partidas -->
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <div class="ma-seccion mb-0"><i class="ri-list-check-2"></i> Partidas</div>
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
                                                <th style="width:150px" class="ma-num">Costo unitario</th>
                                                <th style="width:150px" class="ma-num">Total</th>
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
                                                </td>
                                                <td><input name="costo_cantidad[]" type="number" class="form-control text-end costo bg-light" value="0" readonly></td>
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
                                        Los campos con <span class="text-danger">*</span> son obligatorios. Origen y destino deben ser distintos.
                                    </div>
                                    <div class="col-md-6">
                                        <div class="ma-total-box d-flex justify-content-between align-items-center">
                                            <span class="ma-total-label">Total del traspaso</span>
                                            <div class="d-flex align-items-center"><span class="fs-4 fw-semibold me-1">$</span><input type="text" class="form-control" id="granTotal" readonly value="0.00"></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="d-flex justify-content-end gap-2 mt-4">
                                    <button class="btn btn-light" type="button" id="btnLimpiarMovimiento">
                                        <i class="ri-eraser-line align-middle me-1"></i> Limpiar
                                    </button>
                                    <button class="btn btn-success px-4" type="submit">
                                        <i class="ri-save-3-line align-middle me-1"></i> Registrar traspaso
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

            <div class="modal fade" id="modalDetalle" tabindex="-1" aria-labelledby="exampleModalLabel" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <div class="modal-content border-0">

                        <div class="modal-header bg-primary-subtle p-3">
                            <h5 class="modal-title" id="titleModal"><i class="ri-arrow-left-right-line align-middle me-1"></i> Detalle del traspaso</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>

                        <div class="modal-body p-4">
                            <div class="row g-3 mb-3" id="detalleEncabezado">
                                <div class="col-md-4">
                                    <div class="fs-11 text-uppercase text-muted">Folio</div>
                                    <div class="fw-semibold" id="detFolio">—</div>
                                </div>
                                <div class="col-md-4">
                                    <div class="fs-11 text-uppercase text-muted">Fecha</div>
                                    <div class="fw-medium" id="detFecha">—</div>
                                </div>
                                <div class="col-md-4">
                                    <div class="fs-11 text-uppercase text-muted">Referencia</div>
                                    <div class="fw-medium" id="detReferencia">—</div>
                                </div>
                                <div class="col-12">
                                    <div class="fs-11 text-uppercase text-muted">Ruta</div>
                                    <div class="fw-medium ma-ruta" id="detRuta">—</div>
                                </div>
                            </div>

                            <div class="table-responsive border rounded">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Clave</th>
                                            <th>Producto</th>
                                            <th class="ma-num">Cantidad</th>
                                        </tr>
                                    </thead>
                                    <tbody id="tbodyDetalle"></tbody>
                                    <tfoot class="table-light">
                                        <tr>
                                            <th colspan="2" class="text-end">Total de piezas</th>
                                            <th class="ma-num" id="detTotalPiezas">0</th>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
                        </div>

                    </div>
                </div>
            </div>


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