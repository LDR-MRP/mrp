<?php headerAdmin($data); ?>

<style>
    /* ===== Kardex ===== */
    .kx-search { position: relative; }
    .kx-search .form-control { padding-left: 2.6rem; height: 46px; font-size: .95rem; }
    .kx-search .kx-search-icon { position: absolute; left: .95rem; top: 50%; transform: translateY(-50%); font-size: 1.15rem; color: var(--vz-secondary-color, #878a99); z-index: 4; }
    .kx-search .autocomplete-items { z-index: 1050; max-height: 360px; overflow-y: auto; box-shadow: 0 8px 24px rgba(30, 32, 37, .12); border-radius: .4rem; top: 100%; margin-top: 4px; }
    .kx-search .autocomplete-items .list-group-item { cursor: pointer; }
    .kx-search .autocomplete-items .kx-foco { background: var(--vz-tertiary-bg, #f3f6f9); }
    .kx-foto { width: 96px; height: 96px; border-radius: .6rem; border: 1px solid var(--vz-border-color, #e9ebec); background: var(--vz-light, #f3f6f9); display: flex; align-items: center; justify-content: center; overflow: hidden; position: relative; flex-shrink: 0; }
    .kx-foto img { width: 100%; height: 100%; object-fit: cover; cursor: zoom-in; }
    .kx-foto .kx-foto-count { position: absolute; right: 4px; bottom: 4px; font-size: .65rem; }
    .kx-dato-label { font-size: .7rem; text-transform: uppercase; letter-spacing: .04em; color: var(--vz-secondary-color, #878a99); margin-bottom: 2px; }
    .kx-dato-valor { font-weight: 500; }
    .kx-kpi .kx-kpi-label { font-size: .75rem; text-transform: uppercase; letter-spacing: .04em; color: var(--vz-secondary-color, #878a99); }
    .kx-kpi .kx-kpi-valor { font-size: 1.35rem; font-weight: 600; margin: 0; }
    #tableKardex td.kx-num, #tableKardex th.kx-num { text-align: right; white-space: nowrap; }
    #tableKardex tbody td { vertical-align: middle; }
    .kx-vacio { padding: 3.5rem 1rem; text-align: center; color: var(--vz-secondary-color, #878a99); }
    .kx-vacio i { font-size: 3rem; opacity: .5; }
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

            <!-- ===== Buscador de producto ===== -->
            <div class="card">
                <div class="card-body">
                    <div class="row g-3 align-items-center">
                        <div class="col-lg-9">
                            <div class="kx-search">
                                <i class="ri-search-line kx-search-icon"></i>
                                <input type="text" class="form-control" id="inventarioSearch"
                                    placeholder="Buscar producto por clave o descripción..." autocomplete="off">
                                <input type="hidden" id="inventarioid">
                            </div>
                        </div>
                        <div class="col-lg-3 d-flex gap-2">
                            <button class="btn btn-primary flex-grow-1" id="btnBuscar">
                                <i class="ri-file-list-3-line align-middle me-1"></i> Consultar
                            </button>
                            <button class="btn btn-soft-secondary d-none" id="btnNuevaConsulta" title="Limpiar consulta">
                                <i class="ri-refresh-line"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ===== Estado vacío ===== -->
            <div class="card" id="kxVacio">
                <div class="card-body kx-vacio">
                    <i class="ri-file-search-line d-block mb-2"></i>
                    <h5 class="mb-1">Consulta el kardex de un producto</h5>
                    <p class="mb-0">Escribe la clave o la descripción en el buscador y elige un producto de la lista.</p>
                </div>
            </div>

            <div id="kxContenido" class="d-none">

                <!-- ===== Ficha del producto ===== -->
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex flex-column flex-md-row gap-3 align-items-md-center">
                            <div class="kx-foto" id="kxFotoWrap">
                                <img id="foto_producto" src="" alt="" class="d-none">
                                <i class="ri-image-line fs-1 text-muted" id="kxFotoVacia"></i>
                                <span class="badge bg-dark kx-foto-count d-none" id="kxFotoCount"></span>
                            </div>
                            <div class="flex-grow-1">
                                <div class="d-flex align-items-center flex-wrap gap-2 mb-1">
                                    <h4 class="mb-0" id="kxClave"></h4>
                                    <span class="badge" id="kxTipo"></span>
                                </div>
                                <p class="text-muted mb-3" id="kxDescripcion"></p>
                                <div class="row g-3">
                                    <div class="col-6 col-md-3">
                                        <div class="kx-dato-label">Unidad de entrada</div>
                                        <div class="kx-dato-valor" id="unidad_entrada">—</div>
                                    </div>
                                    <div class="col-6 col-md-3">
                                        <div class="kx-dato-label">Unidad de salida</div>
                                        <div class="kx-dato-valor" id="unidad_salida">—</div>
                                    </div>
                                    <div class="col-6 col-md-3">
                                        <div class="kx-dato-label">Ubicación</div>
                                        <div class="kx-dato-valor" id="ubicacion">—</div>
                                    </div>
                                    <div class="col-6 col-md-3">
                                        <div class="kx-dato-label">Última compra</div>
                                        <div class="kx-dato-valor" id="fecha_ultima_compra">—</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ===== Indicadores (respetan los filtros) ===== -->
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="text-muted text-uppercase mb-0 fs-12">Resumen</h6>
                    <span class="text-muted fs-12" id="kxAlcance">Todos los almacenes · todo el periodo</span>
                </div>
                <div class="row g-3 mb-1">
                    <div class="col-6 col-xl">
                        <div class="card card-animate kx-kpi mb-3">
                            <div class="card-body d-flex align-items-center gap-3">
                                <div class="avatar-sm flex-shrink-0"><span class="avatar-title bg-primary-subtle text-primary rounded-circle fs-3"><i class="ri-stack-line"></i></span></div>
                                <div><div class="kx-kpi-label">Existencia</div><p class="kx-kpi-valor" id="total_existencia">0</p></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-xl">
                        <div class="card card-animate kx-kpi mb-3">
                            <div class="card-body d-flex align-items-center gap-3">
                                <div class="avatar-sm flex-shrink-0"><span class="avatar-title bg-success-subtle text-success rounded-circle fs-3"><i class="ri-arrow-down-circle-line"></i></span></div>
                                <div><div class="kx-kpi-label">Entradas</div><p class="kx-kpi-valor" id="total_entradas">0</p></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-xl">
                        <div class="card card-animate kx-kpi mb-3">
                            <div class="card-body d-flex align-items-center gap-3">
                                <div class="avatar-sm flex-shrink-0"><span class="avatar-title bg-danger-subtle text-danger rounded-circle fs-3"><i class="ri-arrow-up-circle-line"></i></span></div>
                                <div><div class="kx-kpi-label">Salidas</div><p class="kx-kpi-valor" id="total_salidas">0</p></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-xl">
                        <div class="card card-animate kx-kpi mb-3">
                            <div class="card-body d-flex align-items-center gap-3">
                                <div class="avatar-sm flex-shrink-0"><span class="avatar-title bg-info-subtle text-info rounded-circle fs-3"><i class="ri-price-tag-3-line"></i></span></div>
                                <div><div class="kx-kpi-label">Costo promedio</div><p class="kx-kpi-valor" id="costo_promedio">$0.00</p></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-xl">
                        <div class="card card-animate kx-kpi mb-3">
                            <div class="card-body d-flex align-items-center gap-3">
                                <div class="avatar-sm flex-shrink-0"><span class="avatar-title bg-warning-subtle text-warning rounded-circle fs-3"><i class="ri-shopping-cart-2-line"></i></span></div>
                                <div><div class="kx-kpi-label">Total compras</div><p class="kx-kpi-valor" id="total_compras">$0.00</p></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ===== Movimientos ===== -->
                <div class="card">
                    <div class="card-header">
                        <div class="row g-2 align-items-end">
                            <div class="col-12 col-xl-2">
                                <h5 class="card-title mb-0"><i class="ri-history-line align-middle me-1 text-muted"></i> Movimientos</h5>
                            </div>
                            <div class="col-md-6 col-xl-3">
                                <label class="form-label mb-1 fs-12 text-muted">Almacén</label>
                                <select id="filtroAlmacen" class="form-select form-select-sm">
                                    <option value="">Todos</option>
                                </select>
                            </div>
                            <div class="col-md-6 col-xl-2">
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
                            <div class="col-12 col-xl-1 d-flex gap-1">
                                <button class="btn btn-sm btn-success flex-grow-1" id="btnFiltrar" title="Aplicar filtros">
                                    <i class="ri-filter-3-line"></i>
                                </button>
                                <button class="btn btn-sm btn-light flex-grow-1" id="btnLimpiarFiltros" title="Quitar filtros">
                                    <i class="ri-close-line"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover table-nowrap align-middle mb-0 w-100" id="tableKardex">
                                <thead class="table-light">
                                    <tr>
                                        <th>Fecha</th>
                                        <th>Documento</th>
                                        <th>Concepto</th>
                                        <th>Almacén</th>
                                        <th class="kx-num">Entrada</th>
                                        <th class="kx-num">Salida</th>
                                        <th class="kx-num">Costo</th>
                                        <th class="kx-num">Existencia</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>
            <!-- /kxContenido -->

        </div>
        <!-- container-fluid -->
    </div>
    <!-- End Page-content -->

    <!-- Modal imagen -->
    <div class="modal fade" id="modalImagen" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header border-0 pb-0">
                    <h6 class="modal-title" id="kxFotoTitulo"></h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body position-relative text-center">
                    <button id="btnPrev" class="btn btn-light btn-icon rounded-circle position-absolute top-50 start-0 translate-middle-y ms-3 shadow">
                        <i class="ri-arrow-left-s-line fs-4"></i>
                    </button>
                    <img id="imagenGrande" src="" alt="" style="width:100%; border-radius:10px; max-height:500px; object-fit:contain;">
                    <button id="btnNext" class="btn btn-light btn-icon rounded-circle position-absolute top-50 end-0 translate-middle-y me-3 shadow">
                        <i class="ri-arrow-right-s-line fs-4"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>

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
