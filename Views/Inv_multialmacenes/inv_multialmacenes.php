<?php headerAdmin($data);
?>
<style>
    .kpi-matriz {
        display: flex; flex-direction: column; gap: .15rem; height: 100%;
        padding: .75rem 1rem; border: 1px solid var(--vz-border-color); border-radius: .5rem;
        background: var(--vz-card-bg);
    }
    .kpi-matriz .kpi-label { font-size: .75rem; color: var(--vz-secondary-color, #878a99); }
    .kpi-matriz .kpi-valor { font-size: 1.35rem; font-weight: 600; font-variant-numeric: tabular-nums; }

    .matriz-scroll { overflow-x: auto; border: 1px solid var(--vz-border-color); border-radius: .375rem; }
    .tabla-matriz { border-collapse: separate; border-spacing: 0; }
    .tabla-matriz th, .tabla-matriz td { white-space: nowrap; }
    .tabla-matriz thead th { font-size: .72rem; vertical-align: bottom; background: var(--vz-light); }
    .tabla-matriz td.num, .tabla-matriz th.num { text-align: right; font-variant-numeric: tabular-nums; }
    /* Clave y descripcion fijas al desplazar a la derecha */
    /* !important: DataTables pone position:relative a los encabezados ordenables */
    .tabla-matriz th.fija, .tabla-matriz td.fija { position: sticky !important; z-index: 2; background: var(--vz-card-bg); }
    .tabla-matriz thead th.fija { background: var(--vz-light); z-index: 3; }
    .tabla-matriz .fija-1 { left: 0; }
    .tabla-matriz .fija-2 { left: var(--ancho-fija-1, 160px); max-width: 280px; overflow: hidden; text-overflow: ellipsis;
                            box-shadow: inset -1px 0 0 var(--vz-border-color); }
    .tabla-matriz td.col-total { font-weight: 600; background: rgba(var(--vz-primary-rgb), .06); }
    .tabla-matriz th.col-almacen .planta { display: block; font-weight: 400; color: var(--vz-secondary-color, #878a99); }
    .tabla-matriz td .cero { color: var(--vz-secondary-color, #878a99); opacity: .5; }
    .tabla-matriz td .negativo { color: var(--vz-danger); font-weight: 600; }
    .celda-bajo-min { background: rgba(var(--vz-warning-rgb), .18); border-radius: .25rem; }
    .tabla-matriz tbody tr { cursor: pointer; }
    .tipo-badge { font-size: .68rem; }
    /* Vista desglose: un chip por almacén con existencia */
    .tabla-matriz td.col-desglose { white-space: normal; min-width: 260px; }
    .chip-alm { display: inline-flex; align-items: center; gap: .35rem; margin: .1rem .25rem .1rem 0;
                padding: .1rem .45rem; border: 1px solid var(--vz-border-color); border-radius: 1rem;
                font-size: .72rem; line-height: 1.4; background: var(--vz-light); }
    .chip-alm b { font-variant-numeric: tabular-nums; }
    .chip-alm.bajo-min { background: rgba(var(--vz-warning-rgb), .18); border-color: rgba(var(--vz-warning-rgb), .5); }
    .chip-alm.negativo b { color: var(--vz-danger); }
    /* ===== Rediseño ===== */
    .mu-kpi { border: 1px solid var(--vz-border-color, #e9ebec); box-shadow: none; }
    .mu-kpi .mu-kpi-label { font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; color: var(--vz-secondary-color, #878a99); }
    .mu-kpi .mu-kpi-valor { font-size: 1.3rem; font-weight: 600; margin: 0; line-height: 1.2; font-variant-numeric: tabular-nums; }
    .mu-tabs .nav-link { display: flex; align-items: center; gap: .35rem; font-weight: 500; }
    .mu-tabs .nav-link i { font-size: 1.05rem; }
    .mu-seccion { font-size: .75rem; text-transform: uppercase; letter-spacing: .05em; font-weight: 600; color: var(--vz-secondary-color, #878a99); margin-bottom: .75rem; display: flex; align-items: center; gap: .4rem; }
    .mu-seccion i { font-size: 1rem; color: var(--vz-primary, #405189); }
    .mu-search .form-control { padding-left: 2.4rem; }
    .mu-search .mu-search-icon { position: absolute; left: .85rem; top: 1.2rem; transform: translateY(-50%); color: var(--vz-secondary-color, #878a99); z-index: 4; pointer-events: none; }
    .mu-search .autocomplete-items { z-index: 1050; max-height: 320px; overflow-y: auto; box-shadow: 0 8px 24px rgba(30, 32, 37, .12); border-radius: .4rem; top: 100%; margin-top: 2px; }
    .mu-search .autocomplete-items .list-group-item { cursor: pointer; }
    .mu-tabla thead th, .tabla-matriz thead th { text-transform: uppercase; letter-spacing: .03em; color: var(--vz-secondary-color, #878a99); font-weight: 600; }
    .mu-tabla thead th { font-size: .75rem; }
    #formMultialmacenes.was-validated .form-control:valid { border-color: var(--vz-input-border-custom, #ced4da); background-image: none; padding-right: .9rem; }
    #formMultialmacenes.was-validated .mu-search .form-control:valid { padding-left: 2.4rem; }
    #formMultialmacenes.was-validated .form-select:valid { border-color: var(--vz-input-border-custom, #ced4da); --vz-form-select-bg-icon: none; padding-right: 2.7rem; }
</style>
<div id="contentAjax"></div>
<div class="main-content">

    <div class="page-content">
        <div class="container-fluid">

            <!-- start page title -->
            <div class="row">
                <div class="col-12">
                    <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                        <h4 class="mb-sm-0"><?= $data['page_title'] ?></h4>

                        <div class="page-title-right">
                            <ol class="breadcrumb m-0">
                                <li class="breadcrumb-item"><a href="javascript: void(0);">MRP</a></li>
                                <li class="breadcrumb-item active"><?= $data['page_tag'] ?></li>
                            </ol>
                        </div>

                    </div>
                </div>
            </div>
            <!-- end page title -->


            <div class="card">
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <ul class="nav nav-tabs-custom card-header-tabs border-bottom-0 mu-tabs" id="nav-tab" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link active" data-bs-toggle="tab" href="#listMultialmacenes" role="tab">
                                <i class="ri-grid-line"></i> Existencias por almacén
                            </a>
                        </li>
                        <?php if ($_SESSION['permisosMod']['w']) { ?>
                            <li class="nav-item">
                                <a class="nav-link" data-bs-toggle="tab" href="#agregarMultialmacen" role="tab">
                                    <i class="ri-add-circle-line"></i> Asignar a almacén
                                </a>
                            </li>
                        <?php } ?>
                    </ul>
                    <button type="button" class="btn btn-sm btn-soft-primary" id="btnExistencias">
                        <i class="ri-search-eye-line align-middle me-1"></i> Consultar existencias de un artículo
                    </button>
                </div>
                <!-- end card header -->
                <div class="card-body">
                    <div class="tab-content">
                        <div class="tab-pane active" id="listMultialmacenes" role="tabpanel">

                            <!-- Indicadores (se recalculan con los filtros) -->
                            <div class="row g-3 mb-3" id="kpisMatriz">
                                <div class="col-6 col-xl-3">
                                    <div class="card mu-kpi mb-0 h-100"><div class="card-body d-flex align-items-center gap-3 py-3">
                                        <div class="avatar-sm flex-shrink-0"><span class="avatar-title bg-primary-subtle text-primary rounded-circle fs-3"><i class="ri-archive-line"></i></span></div>
                                        <div><div class="mu-kpi-label">Artículos</div><p class="mu-kpi-valor" id="kpiArticulos">—</p></div>
                                    </div></div>
                                </div>
                                <div class="col-6 col-xl-3">
                                    <div class="card mu-kpi mb-0 h-100"><div class="card-body d-flex align-items-center gap-3 py-3">
                                        <div class="avatar-sm flex-shrink-0"><span class="avatar-title bg-success-subtle text-success rounded-circle fs-3"><i class="ri-checkbox-circle-line"></i></span></div>
                                        <div><div class="mu-kpi-label">Con existencia</div><p class="mu-kpi-valor" id="kpiConExistencia">—</p></div>
                                    </div></div>
                                </div>
                                <div class="col-6 col-xl-3">
                                    <div class="card mu-kpi mb-0 h-100"><div class="card-body d-flex align-items-center gap-3 py-3">
                                        <div class="avatar-sm flex-shrink-0"><span class="avatar-title bg-info-subtle text-info rounded-circle fs-3"><i class="ri-stack-line"></i></span></div>
                                        <div><div class="mu-kpi-label">Unidades en almacenes</div><p class="mu-kpi-valor" id="kpiUnidades">—</p></div>
                                    </div></div>
                                </div>
                                <div class="col-6 col-xl-3">
                                    <div class="card mu-kpi mb-0 h-100"><div class="card-body d-flex align-items-center gap-3 py-3">
                                        <div class="avatar-sm flex-shrink-0"><span class="avatar-title bg-warning-subtle text-warning rounded-circle fs-3"><i class="ri-building-2-line"></i></span></div>
                                        <div><div class="mu-kpi-label">Almacenes con existencia</div><p class="mu-kpi-valor" id="kpiAlmacenes">—</p></div>
                                    </div></div>
                                </div>
                            </div>

                            <!-- Filtros -->
                            <div class="row g-2 align-items-end mb-3">
                                <div class="col-sm-6 col-lg-2">
                                    <label class="form-label fs-12 text-muted mb-1" for="filtroTipoMatriz">Tipo</label>
                                    <select class="form-select form-select-sm" id="filtroTipoMatriz">
                                        <option value="">Todos</option>
                                    </select>
                                </div>
                                <div class="col-sm-6 col-lg-2">
                                    <label class="form-label fs-12 text-muted mb-1" for="filtroPlantaMatriz">Planta</label>
                                    <select class="form-select form-select-sm" id="filtroPlantaMatriz">
                                        <option value="">Todas</option>
                                    </select>
                                </div>
                                <div class="col-lg-4 d-flex flex-wrap gap-3 pb-1">
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" id="soloExistenciaMatriz">
                                        <label class="form-check-label fs-13" for="soloExistenciaMatriz">Solo artículos con existencia</label>
                                    </div>
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" id="ocultarVaciosMatriz" checked>
                                        <label class="form-check-label fs-13" for="ocultarVaciosMatriz">Ocultar almacenes sin existencia</label>
                                    </div>
                                </div>
                                <div class="col-lg-4 d-flex justify-content-lg-end align-items-center gap-2">
                                    <div class="btn-group btn-group-sm" role="group" aria-label="Vista">
                                        <input type="radio" class="btn-check" name="vistaMatriz" id="vistaMatriz" value="matriz" checked>
                                        <label class="btn btn-outline-primary" for="vistaMatriz" title="Una columna por almacén">
                                            <i class="ri-grid-line align-bottom"></i> Matriz</label>
                                        <input type="radio" class="btn-check" name="vistaMatriz" id="vistaDesglose" value="desglose">
                                        <label class="btn btn-outline-primary" for="vistaDesglose" title="Total y solo los almacenes con existencia">
                                            <i class="ri-list-check-2 align-bottom"></i> Desglose</label>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-soft-success" id="btnExportarMatriz">
                                        <i class="ri-file-excel-2-line align-bottom me-1"></i> Excel
                                    </button>
                                </div>
                            </div>

                            <table id="tableMultialmacenes"
                                class="table table-hover table-sm align-middle mb-0 tabla-matriz"
                                style="width:100%">
                                <thead></thead>
                                <tbody></tbody>
                            </table>
                            <div class="fs-12 text-muted mt-2">
                                <i class="ri-information-line align-bottom"></i>
                                Clic en un artículo para ver el detalle por almacén y ajustar stock mínimo / máximo.
                                <span class="celda-bajo-min px-1 ms-2">12</span> = por debajo del stock mínimo.
                            </div>

                        </div>
                        <!-- end tab-pane -->


                        <div class="tab-pane" id="agregarMultialmacen" role="tabpanel">
                            <form id="formMultialmacenes" autocomplete="off" class="form-steps" novalidate>
                                <input type="hidden" id="idmultialmacen" name="idmultialmacen">

                                <div class="mu-seccion"><i class="ri-archive-line"></i> Artículo y almacén</div>
                                <div class="row g-3 mb-4">
                                    <div class="col-lg-7">
                                        <label class="form-label" for="inventarioSearch">Artículo <span class="text-danger">*</span></label>
                                        <input type="hidden" id="listInventario" name="listInventario">
                                        <div class="position-relative mu-search">
                                            <i class="ri-search-line mu-search-icon"></i>
                                            <input
                                                type="text"
                                                id="inventarioSearch"
                                                class="form-control"
                                                placeholder="Buscar por clave o descripción..."
                                                autocomplete="off" required />
                                            <div class="invalid-feedback">Busca el artículo y elígelo de la lista.</div>
                                        </div>
                                    </div>
                                    <div class="col-lg-5">
                                        <label class="form-label" for="listAlmacenes">Almacén <span class="text-danger">*</span></label>
                                        <select class="form-select" id="listAlmacenes" name="listAlmacenes" required></select>
                                        <div class="invalid-feedback">Elige el almacén.</div>
                                    </div>
                                </div>

                                <div class="mu-seccion"><i class="ri-stack-line"></i> Cantidades</div>
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="form-label" for="existencia-input">Existencia inicial</label>
                                        <input type="number" step="any" class="form-control"
                                            placeholder="0" id="existencia-input" name="existencia-input">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label" for="stockminimo-input">Stock mínimo</label>
                                        <input type="number" step="any" min="0" class="form-control"
                                            placeholder="0" id="stockminimo-input" name="stockminimo-input">
                                        <div class="form-text">Se marca en amarillo cuando la existencia queda por debajo.</div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label" for="stockmaximo-input">Stock máximo</label>
                                        <input type="number" step="any" min="0" class="form-control"
                                            placeholder="0" id="stockmaximo-input" name="stockmaximo-input">
                                    </div>
                                </div>

                                <div class="d-flex justify-content-end gap-2 mt-4">
                                    <button type="reset" class="btn btn-light" id="btnLimpiarMulti">
                                        <i class="ri-eraser-line align-middle me-1"></i> Limpiar
                                    </button>
                                    <button type="submit" id="btnActionForm" class="btn btn-success px-4">
                                        <i class="ri-save-3-line align-middle me-1"></i> <span id="btnText">Registrar</span>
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


<div class="modal fade" id="modalViewMultialmacen" tabindex="-1" aria-labelledby="exampleModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0">
            <div class="modal-header bg-primary-subtle p-3">
                <h5 class="modal-title" id="titleModal">Datos del registro</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close" id="close-modal"></button>
            </div>
            <div class="modal-body">
                <table class="table table-bordered">
                    <tbody>
                        <tr>
                            <td>Inventario:</td>
                            <td id="celinventario"></td>
                        </tr>
                        <tr>
                            <td>Almacenes:</td>
                            <td id="celalmacenes"></td>
                        </tr>
                        <tr>
                            <td>Existencias:</td>
                            <td id="celexistencias"></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="modal-footer">
                <div class="hstack gap-2 justify-content-end">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
                    <!-- <button type="submit" id="btnActionForm" class="btn btn-success">
        <span id="btnText">Guardar</span>
      </button> -->
                </div>

            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalExistencias" tabindex="-1"
     data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0">
            <div class="modal-header bg-primary-subtle p-3">
                <h5 class="modal-title"><i class="ri-stack-line align-middle me-1"></i> Existencias por almacén</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body p-4">

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <div class="d-flex align-items-center gap-2">
                            <h5 class="mb-0" id="existArticuloClave">Elige un artículo</h5>
                            <span id="existArticuloTipo"></span>
                        </div>
                        <div class="text-muted" id="existArticuloDesc">Usa el botón "Buscar artículo" para consultar sus existencias.</div>
                    </div>
                    <button class="btn btn-sm btn-primary" id="btnAbrirBusqueda" type="button">
                        <i class="ri-search-line align-middle me-1"></i> Buscar artículo
                    </button>
                </div>

                <div class="table-responsive border rounded">
                    <table class="table table-hover align-middle mb-0 mu-tabla">
                        <thead class="table-light">
                            <tr>
                                <th>Clave</th>
                                <th>Descripción</th>
                                <th>Almacén</th>
                                <th class="text-end">Existencia</th>
                                <th style="width:130px">Stock mín.</th>
                                <th style="width:130px">Stock máx.</th>
                                <th style="width:110px"></th>
                            </tr>
                        </thead>
                        <tbody id="bodyExistencias"></tbody>
                        <tfoot class="table-light">
                            <tr>
                                <th colspan="3" class="text-end">Total</th>
                                <th class="text-end" id="totalExistencias">0</th>
                                <th colspan="3"></th>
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

<div class="modal fade" id="modalBuscarArticulo" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0">

            <div class="modal-header bg-primary-subtle p-3">
                <h5 class="modal-title"><i class="ri-search-line align-middle me-1"></i> Buscar artículo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body p-4">

                <div class="position-relative mu-search mb-3">
                    <i class="ri-search-line mu-search-icon"></i>
                    <input type="text" id="inputBuscarArticulo" class="form-control" placeholder="Escribe al menos 2 letras de la clave o descripción" autocomplete="off">
                </div>

                <div class="table-responsive border rounded">
                    <table class="table table-hover align-middle mb-0 mu-tabla">
                        <thead class="table-light">
                            <tr>
                                <th>Clave</th>
                                <th>Descripción</th>
                                <th>Tipo</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="bodyBuscarArticulo">
                            <tr><td colspan="4" class="text-center text-muted py-3">Escribe para buscar</td></tr>
                        </tbody>
                    </table>
                </div>

            </div>

        </div>
    </div>
</div>



<!-- end main content-->
<?php footerAdmin($data); ?>