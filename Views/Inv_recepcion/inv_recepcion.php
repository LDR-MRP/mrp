<?php headerAdmin($data); ?>

<style>
    .rc-module { --rc-radius: 12px; }
    .rc-module .card { border-radius: var(--rc-radius); }

    /* KPIs */
    .rc-kpi { cursor: pointer; border: 1px solid transparent; transition: all .15s ease; }
    .rc-kpi:hover { transform: translateY(-2px); box-shadow: 0 4px 14px rgba(0,0,0,.08); }
    .rc-kpi.active { border-color: var(--vz-primary, #405189); box-shadow: 0 0 0 2px rgba(64,81,137,.15); }
    .rc-kpi .rc-kpi-icon { width: 44px; height: 44px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 22px; }
    .rc-kpi .rc-kpi-value { font-size: 24px; font-weight: 700; line-height: 1; }

    /* Lista de órdenes */
    .rc-filtros .btn { flex: 1; font-size: 12.5px; }
    .rc-lista { max-height: calc(100vh - 360px); min-height: 300px; overflow-y: auto; overflow-x: hidden; padding-right: 4px; }
    .rc-oc-item { cursor: pointer; border: 1px solid #e9ebec; border-left: 4px solid #ced4da; border-radius: 10px; padding: 10px 12px; margin-bottom: 8px; background: #fff; transition: all .15s ease; }
    .rc-oc-item:hover { box-shadow: 0 2px 10px rgba(0,0,0,.07); transform: translateX(2px); }
    .rc-oc-item.g-pendiente { border-left-color: #f7b84b; }
    .rc-oc-item.g-parcial { border-left-color: #299cdb; }
    .rc-oc-item.g-cerrada { border-left-color: #0ab39c; }
    .rc-oc-item.active { background: #f3f6ff; border-color: #405189; border-left-width: 4px; }
    .rc-oc-item .rc-oc-folio { font-weight: 700; font-size: 14px; }
    .rc-oc-item .progress { height: 6px; }

    /* Panel derecho */
    .rc-empty { padding: 70px 20px; text-align: center; color: #878a99; }
    .rc-empty i { font-size: 54px; opacity: .45; display: block; margin-bottom: 10px; }
    .rc-dato small { display: block; color: #878a99; font-size: 11.5px; text-transform: uppercase; letter-spacing: .3px; }
    .rc-dato strong { font-size: 14px; }
    .rc-progress-lg { height: 10px; border-radius: 10px; }

    .rc-scanner { background: linear-gradient(135deg, #405189 0%, #4b65b3 100%); color: #fff; }
    .rc-scanner .form-control { height: 48px; font-size: 16px; border: 0; }
    .rc-scanner .input-group-text { background: #fff; border: 0; font-size: 20px; color: #405189; }
    .rc-scanner small { color: rgba(255,255,255,.8); }

    .rc-tabla thead th { background: #f3f6f9; font-size: 12px; text-transform: uppercase; color: #495057; white-space: nowrap; position: sticky; top: 0; z-index: 1; }
    .rc-tabla td { vertical-align: middle; }
    .rc-tabla .rc-input-cant { width: 90px; text-align: center; font-weight: 600; }
    .rc-fotos { display: flex; flex-wrap: wrap; gap: 4px; justify-content: center; }
    .rc-foto-thumbs { position: relative; display: flex; gap: 4px; margin-bottom: 4px; }
    .rc-thumb { cursor: zoom-in; }
    .rc-thumb img { width: 52px; height: 52px; object-fit: cover; border-radius: 6px; border: 1px solid #e9ebec; }
    .rc-thumb-del { position: absolute; top: -6px; right: -6px; width: 18px; height: 18px; border-radius: 50%; border: 0; background: #f06548; color: #fff; font-size: 12px; line-height: 18px; padding: 0; }
    .rc-tabla .rc-input-txt { min-width: 110px; }
    .rc-tabla tr.rc-capturado { background: #f0fbf8; }
    .rc-tabla tr.rc-completo { opacity: .6; }
    .rc-tabla tr.rc-flash { animation: rcFlash 1.2s ease; }
    @keyframes rcFlash { 0% { background: #c9f2e9; } 100% { background: transparent; } }
    .rc-wrap-tabla { max-height: 520px; overflow: auto; }

    .rc-historial-grupo { border-left: 3px solid #405189; padding-left: 12px; margin-bottom: 14px; }

    .rc-savebar { position: sticky; bottom: 0; z-index: 10; background: #fff; border: 1px solid #e9ebec; border-radius: var(--rc-radius); box-shadow: 0 -4px 16px rgba(0,0,0,.06); padding: 12px 18px; }
    /* Pestañas de tipo de recepción */
    .rc-tipos { border-bottom: 0; gap: 8px; }
    .rc-tipos .nav-link { border-radius: 10px; border: 1px solid #e9ebec; background: #fff; color: #495057; font-weight: 600; padding: 10px 18px; display: flex; align-items: center; gap: 8px; }
    .rc-tipos .nav-link i { font-size: 18px; }
    .rc-tipos .nav-link.active { background: #405189; border-color: #405189; color: #fff; }
    .rc-tipos .nav-link .badge { font-size: 11px; }

    /* Contenedores */
    .ct-item .ct-numero { font-family: "Roboto Mono", Consolas, monospace; font-weight: 700; font-size: 14px; letter-spacing: .5px; }
    .rc-oc-item.g-abierta { border-left-color: #f7b84b; }
    .ct-numero-lg { font-family: "Roboto Mono", Consolas, monospace; letter-spacing: 1px; }
    .ct-buscador { position: relative; }
    .ct-resultados { position: absolute; top: 100%; left: 0; right: 0; z-index: 30; background: #fff; color: #212529; border: 1px solid #e9ebec; border-radius: 10px; box-shadow: 0 8px 24px rgba(0,0,0,.12); max-height: 320px; overflow-y: auto; margin-top: 4px; }
    .ct-resultados .ct-res { padding: 8px 12px; cursor: pointer; border-bottom: 1px solid #f3f3f9; }
    .ct-resultados .ct-res:hover, .ct-resultados .ct-res.active { background: #f3f6ff; }
    .ct-tabla .ct-cant { width: 90px; text-align: center; font-weight: 600; }
    .ct-tabla .ct-serie { min-width: 150px; text-transform: uppercase; }
    .ct-tabla tr.ct-danado { background: #fef4f2; }
    .ct-galeria { display: flex; flex-wrap: wrap; gap: 8px; }
    .ct-galeria .ct-ft { position: relative; }
    .ct-galeria .ct-ft img { width: 78px; height: 78px; object-fit: cover; border-radius: 8px; border: 1px solid #e9ebec; cursor: zoom-in; }
    .ct-galeria .ct-ft.ct-nueva img { border: 2px dashed #0ab39c; }
    .rc-oc-item.g-no_conforme { border-left-color: #f06548; }
    .ct-steps { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
    .ct-step { display: flex; align-items: center; gap: 10px; text-align: left; background: #fff; border: 1px solid #e9ebec; border-radius: 10px; padding: 10px 12px; }
    .ct-step:hover { box-shadow: 0 2px 10px rgba(0,0,0,.06); }
    .ct-step.active { border-color: #405189; box-shadow: 0 0 0 2px rgba(64,81,137,.15); }
    .ct-step .ct-step-num { width: 30px; height: 30px; flex: 0 0 30px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: #f3f6f9; color: #878a99; font-weight: 700; }
    .ct-step.s-ok .ct-step-num { background: #0ab39c; color: #fff; }
    .ct-step.s-det .ct-step-num { background: #f7b84b; color: #fff; }
    .ct-step small { color: #878a99; }
    .ct-pasos-mini { display: inline-flex; gap: 3px; }
    .ct-pasos-mini span { width: 18px; height: 6px; border-radius: 3px; background: #e9ebec; }
    .ct-pasos-mini span.ok { background: #0ab39c; }
    .ct-pasos-mini span.det { background: #f7b84b; }
    .ct-hz { display: flex; gap: 6px; margin-bottom: 6px; }
    .ct-hz select { max-width: 170px; }
    .ct-seccion { font-size: 13px; text-transform: uppercase; letter-spacing: .4px; color: #405189; border-bottom: 1px solid #e9ebec; padding-bottom: 6px; margin-bottom: 12px; display: flex; align-items: center; gap: 6px; }
    .ct-steps { grid-template-columns: repeat(2, 1fr) !important; }
    .ct-galeria .ct-ft .ct-video { width: 78px; height: 78px; border-radius: 8px; background: #212529; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 28px; cursor: pointer; border: 1px solid #e9ebec; }
    .ct-galeria .ct-ft.ct-nueva .ct-video { border: 2px dashed #0ab39c; }
    @media (max-width: 575px) { .ct-steps { grid-template-columns: 1fr !important; } }
</style>

<div id="contentAjax"></div>
<div class="main-content">
    <div class="page-content">
        <div class="container-fluid rc-module">

            <!-- Título -->
            <div class="row">
                <div class="col-12">
                    <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                        <h5 class="mb-sm-0"><?= $data['page_title'] ?></h5>
                        <div class="page-title-right">
                            <ol class="breadcrumb m-0">
                                <li class="breadcrumb-item"><a href="javascript:void(0);">MRP</a></li>
                                <li class="breadcrumb-item active"><?= $data['page_tag'] ?></li>
                            </ol>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tipo de recepción -->
            <ul class="nav nav-pills rc-tipos mb-3" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="btnTabRecepOC" data-bs-toggle="pill" data-bs-target="#tabRecepOC" type="button" role="tab">
                        <i class="ri-file-list-3-line"></i> Órdenes de compra
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="btnTabRecepCont" data-bs-toggle="pill" data-bs-target="#tabRecepCont" type="button" role="tab">
                        <i class="ri-ship-2-line"></i> Contenedores
                        <span class="badge bg-warning-subtle text-warning d-none" id="badgeTabCont">0</span>
                    </button>
                </li>
            </ul>

            <div class="tab-content">
            <!-- ================== PESTAÑA: ÓRDENES DE COMPRA ================== -->
            <div class="tab-pane fade show active" id="tabRecepOC" role="tabpanel">

            <!-- KPIs -->
            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <div class="card rc-kpi mb-0 active" data-grupo="pendiente">
                        <div class="card-body d-flex align-items-center gap-3">
                            <div class="rc-kpi-icon bg-warning-subtle text-warning"><i class="ri-truck-line"></i></div>
                            <div>
                                <div class="text-muted small">Por recibir (en tránsito)</div>
                                <div class="rc-kpi-value" id="kpiPendiente">0</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card rc-kpi mb-0" data-grupo="parcial">
                        <div class="card-body d-flex align-items-center gap-3">
                            <div class="rc-kpi-icon bg-info-subtle text-info"><i class="ri-loader-2-line"></i></div>
                            <div>
                                <div class="text-muted small">Recibidas parcialmente</div>
                                <div class="rc-kpi-value" id="kpiParcial">0</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card rc-kpi mb-0" data-grupo="cerrada">
                        <div class="card-body d-flex align-items-center gap-3">
                            <div class="rc-kpi-icon bg-success-subtle text-success"><i class="ri-checkbox-circle-line"></i></div>
                            <div>
                                <div class="text-muted small">Recepciones cerradas</div>
                                <div class="rc-kpi-value" id="kpiCerrada">0</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row g-3">
                <!-- ============ COLUMNA IZQUIERDA: ÓRDENES ============ -->
                <div class="col-xl-4 col-lg-5">
                    <div class="card h-100 mb-0">
                        <div class="card-header d-flex align-items-center justify-content-between">
                            <h6 class="mb-0"><i class="ri-file-list-3-line me-1"></i> Órdenes de compra</h6>
                            <button class="btn btn-sm btn-soft-secondary" id="btnRefrescar" title="Actualizar">
                                <i class="ri-refresh-line"></i>
                            </button>
                        </div>
                        <div class="card-body">
                            <div class="search-box mb-2">
                                <input type="text" id="buscarRecepcion" class="form-control" placeholder="Buscar folio, proveedor o almacén...">
                            </div>

                            <div class="btn-group w-100 mb-3 rc-filtros" role="group">
                                <button type="button" class="btn btn-outline-warning active" data-grupo="pendiente">
                                    Por recibir <span class="badge bg-warning ms-1" id="tabPendiente">0</span>
                                </button>
                                <button type="button" class="btn btn-outline-info" data-grupo="parcial">
                                    Parciales <span class="badge bg-info ms-1" id="tabParcial">0</span>
                                </button>
                                <button type="button" class="btn btn-outline-success" data-grupo="cerrada">
                                    Cerradas <span class="badge bg-success ms-1" id="tabCerrada">0</span>
                                </button>
                            </div>

                            <div class="rc-lista" id="listaOrdenes">
                                <div class="rc-empty py-5"><span class="spinner-border spinner-border-sm"></span> Cargando...</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ============ COLUMNA DERECHA: RECEPCIÓN ============ -->
                <div class="col-xl-8 col-lg-7">

                    <!-- Estado vacío -->
                    <div class="card mb-0" id="panelVacio">
                        <div class="rc-empty">
                            <i class="ri-inbox-archive-line"></i>
                            <h5 class="text-body">Selecciona una orden de compra</h5>
                            <p class="mb-0">Elige una OC de la lista para ver sus materiales y registrar la recepción.<br>
                                Las órdenes aparecen aquí en cuanto Compras las marca como <strong>En tránsito</strong>.</p>
                        </div>
                    </div>

                    <div id="panelRecepcion" class="d-none">

                        <!-- Encabezado OC -->
                        <div class="card mb-3">
                            <div class="card-body">
                                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                                    <div>
                                        <h4 class="mb-1" id="hdrFolio">OC-</h4>
                                        <div class="text-muted" id="hdrProveedor"></div>
                                    </div>
                                    <div class="text-end">
                                        <div class="mb-1"><small class="text-muted me-1">Estatus OC</small><span id="hdrEstatusOC"></span></div>
                                        <div><small class="text-muted me-1">Recepción</small><span id="hdrEstatusRC"></span></div>
                                    </div>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-sm-4 rc-dato"><small>Fecha OC</small><strong id="hdrFecha">-</strong></div>
                                    <div class="col-sm-4 rc-dato"><small>Almacén destino</small><strong id="hdrAlmacen">-</strong></div>
                                    <div class="col-sm-4 rc-dato"><small>Folio recepción</small><strong id="hdrFolioRC">-</strong></div>
                                </div>

                                <div class="d-flex justify-content-between small mb-1">
                                    <span class="text-muted">Avance de recepción</span>
                                    <span><strong id="hdrAvanceTxt">0 / 0</strong> <span class="text-muted" id="hdrAvancePct">(0%)</span></span>
                                </div>
                                <div class="progress rc-progress-lg">
                                    <div class="progress-bar bg-success" id="hdrAvanceBar" style="width:0%"></div>
                                </div>
                            </div>
                        </div>

                        <!-- Aviso de recepción cerrada -->
                        <div class="alert alert-success d-none align-items-center gap-2" id="avisoCerrada">
                            <i class="ri-lock-line fs-18"></i>
                            <div>Esta recepción está <strong>cerrada</strong>: todo el material fue recibido y la OC quedó como <strong>recibida</strong> (Compras se encarga de cerrarla). Solo es consulta.</div>
                        </div>

                        <!-- Escáner -->
                        <div class="card rc-scanner mb-3" id="cardScanner">
                            <div class="card-body">
                                <div class="row g-2 align-items-center">
                                    <div class="col-lg-7">
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="ri-barcode-line"></i></span>
                                            <input type="text" id="scannerInput" class="form-control" placeholder="Escanea o escribe el código y presiona Enter" autocomplete="off">
                                        </div>
                                        <small>Cada escaneo suma a la columna <strong>"A recibir"</strong> del producto.</small>
                                    </div>
                                    <div class="col-lg-5 d-flex gap-2 justify-content-lg-end">
                                        <button type="button" class="btn btn-outline-light" id="btnLimpiarCaptura" title="Limpiar captura">
                                            <i class="ri-eraser-line"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Tabla de materiales -->
                        <div class="card mb-3">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h6 class="mb-0"><i class="ri-list-check-2 me-1"></i> Materiales de la orden</h6>
                                <small class="text-muted" id="txtPartidas"></small>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive rc-wrap-tabla">
                                    <table class="table table-sm table-hover mb-0 rc-tabla">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>Producto</th>
                                                <th class="text-center">Solicitado</th>
                                                <th class="text-center">Recibido</th>
                                                <th class="text-center">Pendiente</th>
                                                <th class="text-center">A recibir</th>
                                                <th>Lote</th>
                                                <th>Observaciones</th>
                                                <th class="text-center">Fotos</th>
                                                <th class="text-center">Estado</th>
                                            </tr>
                                        </thead>
                                        <tbody id="detalleRecepcion"></tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Observaciones + documentos -->
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <div class="card h-100 mb-0">
                                    <div class="card-header"><h6 class="mb-0"><i class="ri-chat-3-line me-1"></i> Observaciones generales</h6></div>
                                    <div class="card-body">
                                        <textarea id="observacionesRecepcion" class="form-control" rows="4" placeholder="Comentarios de la recepción (remisión, estado del empaque, faltantes...)"></textarea>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="card h-100 mb-0">
                                    <div class="card-header"><h6 class="mb-0"><i class="ri-attachment-2 me-1"></i> Documentos (remisión, factura, etc.)</h6></div>
                                    <div class="card-body">
                                        <div id="contenedorDocumentos">
                                            <div class="rc-doc-item mb-2">
                                                <input type="file" class="form-control rc-doc" multiple>
                                            </div>
                                        </div>
                                        <button type="button" class="btn btn-outline-primary btn-sm mb-2" id="btnAgregarDocumento">
                                            <i class="ri-add-line"></i> Agregar documento
                                        </button>
                                        <div id="listaDocumentosExistentes" class="list-group list-group-flush small"></div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Historial -->
                        <div class="card mb-3">
                            <div class="card-header d-flex justify-content-between align-items-center" role="button"
                                data-bs-toggle="collapse" data-bs-target="#collapseHistorial">
                                <h6 class="mb-0"><i class="ri-history-line me-1"></i> Historial de recepciones <span class="badge bg-secondary-subtle text-secondary ms-1" id="badgeHistorial">0</span></h6>
                                <i class="ri-arrow-down-s-line"></i>
                            </div>
                            <div class="collapse" id="collapseHistorial">
                                <div class="card-body" id="historialRecepcion"></div>
                            </div>
                        </div>

                        <!-- Barra de guardado -->
                        <div class="rc-savebar d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3" id="saveBar">
                            <div>
                                <div class="fw-semibold" id="resumenCaptura">Sin cantidades capturadas</div>
                                <small class="text-muted" id="resumenResultado">Captura cantidades en "A recibir" o escanea productos.</small>
                            </div>
                            <button class="btn btn-success btn-lg" id="btnGuardarRecepcion" disabled>
                                <i class="ri-check-double-line me-1"></i> Registrar recepción
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            </div><!-- /tabRecepOC -->

            <!-- ================== PESTAÑA: CONTENEDORES ================== -->
            <div class="tab-pane fade" id="tabRecepCont" role="tabpanel">

                <!-- KPIs -->
                <div class="row g-3 mb-3">
                    <div class="col-md-3">
                        <div class="card rc-kpi mb-0 active" data-ct-grupo="abierta">
                            <div class="card-body d-flex align-items-center gap-3">
                                <div class="rc-kpi-icon bg-warning-subtle text-warning"><i class="ri-ship-2-line"></i></div>
                                <div><div class="text-muted small">En proceso</div><div class="rc-kpi-value" id="ctKpiAbierta">0</div></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card rc-kpi mb-0" data-ct-grupo="cerrada">
                            <div class="card-body d-flex align-items-center gap-3">
                                <div class="rc-kpi-icon bg-success-subtle text-success"><i class="ri-checkbox-circle-line"></i></div>
                                <div><div class="text-muted small">Recibidos</div><div class="rc-kpi-value" id="ctKpiCerrada">0</div></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card rc-kpi mb-0" data-ct-grupo="no_conforme">
                            <div class="card-body d-flex align-items-center gap-3">
                                <div class="rc-kpi-icon bg-danger-subtle text-danger"><i class="ri-forbid-2-line"></i></div>
                                <div><div class="text-muted small">No conforme / cuarentena</div><div class="rc-kpi-value" id="ctKpiNoConforme">0</div></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card rc-kpi mb-0" data-ct-grupo="banderas">
                            <div class="card-body d-flex align-items-center gap-3">
                                <div class="rc-kpi-icon bg-info-subtle text-info"><i class="ri-flag-2-line"></i></div>
                                <div><div class="text-muted small">VIN con bandera</div><div class="rc-kpi-value" id="ctKpiBanderas">0</div></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-3">
                    <!-- ============ IZQUIERDA: CONTENEDORES ============ -->
                    <div class="col-xl-4 col-lg-5">
                        <div class="card h-100 mb-0">
                            <div class="card-header d-flex align-items-center justify-content-between">
                                <h6 class="mb-0"><i class="ri-ship-2-line me-1"></i> Contenedores</h6>
                                <div class="d-flex gap-1">
                                    <button class="btn btn-sm btn-soft-secondary" id="ctBtnRefrescar" title="Actualizar"><i class="ri-refresh-line"></i></button>
                                    <button class="btn btn-sm btn-primary" id="ctBtnNuevo"><i class="ri-add-line"></i> Recibir contenedor</button>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="search-box mb-2">
                                    <input type="text" id="ctBuscar" class="form-control" placeholder="Buscar contenedor, VIN origen, folio o almacén...">
                                </div>
                                <div class="btn-group w-100 mb-3 rc-filtros" role="group">
                                    <button type="button" class="btn btn-outline-warning active" data-ct-grupo="abierta">En proceso <span class="badge bg-warning ms-1" id="ctTabAbierta">0</span></button>
                                    <button type="button" class="btn btn-outline-success" data-ct-grupo="cerrada">Recibidos <span class="badge bg-success ms-1" id="ctTabCerrada">0</span></button>
                                    <button type="button" class="btn btn-outline-danger" data-ct-grupo="no_conforme">No conf. <span class="badge bg-danger ms-1" id="ctTabNoConforme">0</span></button>
                                </div>
                                <div class="rc-lista" id="ctLista">
                                    <div class="rc-empty py-5"><span class="spinner-border spinner-border-sm"></span> Cargando...</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ============ DERECHA ============ -->
                    <div class="col-xl-8 col-lg-7">
                        <div class="card mb-0" id="ctPanelVacio">
                            <div class="rc-empty">
                                <i class="ri-ship-line"></i>
                                <h5 class="text-body">Selecciona un contenedor o recibe uno nuevo</h5>
                                <p class="mb-0"><strong>1. Recepción del contenedor:</strong> datos, inspección exterior (sello) y apertura.<br>
                                    <strong>2. Revisión de la carga:</strong> la cabina o el chasis que trae. No requiere orden de compra.</p>
                            </div>
                        </div>

                        <div id="ctPanel" class="d-none">
                            <!-- Encabezado (contenedor ya registrado) -->
                            <div class="card mb-3" id="ctHeaderCard">
                                <div class="card-body">
                                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                                        <div>
                                            <div class="text-muted small">VIN ORIGEN</div>
                                            <h4 class="mb-1 ct-numero-lg" id="ctHdrVin">-</h4>
                                            <div class="text-muted">Contenedor <strong class="ct-numero-lg" id="ctHdrNumero"></strong> · <span id="ctHdrFolio"></span> <span id="ctHdrProveedor"></span></div>
                                        </div>
                                        <div class="text-end">
                                            <span id="ctHdrBandera"></span> <span id="ctHdrEstatus"></span>
                                        </div>
                                    </div>
                                    <div class="row g-3">
                                        <div class="col-sm-3 rc-dato"><small>VIN nacional</small><strong class="ct-numero-lg" id="ctHdrVinNac">-</strong></div>
                                        <div class="col-sm-3 rc-dato"><small>No. de motor</small><strong id="ctHdrMotor">-</strong></div>
                                        <div class="col-sm-3 rc-dato"><small>BL / Referencia</small><strong id="ctHdrReferencia">-</strong></div>
                                        <div class="col-sm-3 rc-dato"><small>Proveedor</small><strong id="ctHdrProveedor2">-</strong></div>
                                        <div class="col-sm-3 rc-dato"><small>Carga</small><strong id="ctHdrCarga">-</strong></div>
                                        <div class="col-sm-3 rc-dato"><small>Sello</small><strong id="ctHdrSello">-</strong></div>
                                        <div class="col-sm-3 rc-dato"><small>Almacén destino</small><strong id="ctHdrAlmacen">-</strong></div>
                                        <div class="col-sm-3 rc-dato"><small>Llegada</small><strong id="ctHdrFecha">-</strong></div>
                                    </div>
                                </div>
                            </div>

                            <div class="alert d-none align-items-center gap-2" id="ctAvisoFinal">
                                <i class="fs-18" id="ctAvisoFinalIcono"></i>
                                <div id="ctAvisoFinalTxt"></div>
                            </div>

                            <!-- Etapas -->
                            <div class="ct-steps mb-3" id="ctSteps">
                                <button type="button" class="ct-step" data-etapa="recepcion"><span class="ct-step-num">1</span><span><strong>Recepción del contenedor</strong><small class="d-block" data-estado></small></span></button>
                                <button type="button" class="ct-step" data-etapa="revision"><span class="ct-step-num">2</span><span><strong id="ctStep2Titulo">Revisión de la carga</strong><small class="d-block" data-estado></small></span></button>
                            </div>

                            <!-- ===== Etapa 1: alta + inspección exterior + apertura ===== -->
                            <form class="card mb-3 ct-etapa" id="ctEtapaRecepcion" autocomplete="off" onsubmit="return false;">
                                <div class="card-header d-flex justify-content-between align-items-center">
                                    <h6 class="mb-0"><i class="ri-ship-2-line me-1"></i> 1. Recepción del contenedor</h6>
                                    <small class="text-muted" id="ctE1Info"></small>
                                </div>
                                <div class="card-body">
                                    <input type="hidden" name="idcontenedor" id="ctFId" value="0">
                                    <input type="hidden" name="inventarioid" id="ctFProductoId">

                                    <h6 class="ct-seccion"><i class="ri-file-list-3-line"></i> Datos del contenedor</h6>
                                    <div class="row g-3 mb-4">
                                        <div class="col-md-6">
                                            <label class="form-label">No. de contenedor <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control ct-numero-lg text-uppercase" name="numero_contenedor" id="ctFNumero" maxlength="13" placeholder="MSCU1234567">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">VIN origen <span class="text-danger">*</span></label>
                                            <input type="hidden" name="id_asociacion" id="ctFVinId">
                                            <div class="ct-buscador">
                                                <div class="input-group">
                                                    <span class="input-group-text"><i class="ri-search-line"></i></span>
                                                    <input type="text" class="form-control ct-numero-lg text-uppercase" id="ctFVin" placeholder="Buscar VIN origen, VIN nacional o motor...">
                                                    <button type="button" class="btn btn-light d-none" id="ctFVinQuitar" title="Cambiar VIN"><i class="ri-close-line"></i></button>
                                                </div>
                                                <div class="ct-resultados d-none" id="ctFVinRes"></div>
                                            </div>
                                            <small class="text-muted d-block mt-1" id="ctFVinInfo">Del módulo de VIN (asociación VIN nacional + motor).</small>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label d-block">¿Qué trae el contenedor? <span class="text-danger">*</span></label>
                                            <div class="btn-group w-100" role="group">
                                                <input type="radio" class="btn-check" name="tipo_carga" id="ctFTipoCabina" value="cabina">
                                                <label class="btn btn-outline-primary" for="ctFTipoCabina"><i class="ri-truck-line me-1"></i> Cabina</label>
                                                <input type="radio" class="btn-check" name="tipo_carga" id="ctFTipoChasis" value="chasis">
                                                <label class="btn btn-outline-primary" for="ctFTipoChasis"><i class="ri-road-map-line me-1"></i> Chasis</label>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Producto <span id="ctFProductoLbl"></span> <span class="text-danger">*</span></label>
                                            <div class="ct-buscador">
                                                <input type="text" class="form-control" id="ctFProducto" placeholder="Buscar clave o descripción...">
                                                <div class="ct-resultados d-none" id="ctFProductoRes"></div>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Almacén destino <span class="text-danger">*</span></label>
                                            <select class="form-select" name="almacenid" id="ctFAlmacen"></select>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Fecha y hora de llegada <span class="text-danger">*</span></label>
                                            <input type="datetime-local" class="form-control" name="fecha_llegada" id="ctFFecha">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Proveedor <small class="text-muted">(opcional)</small></label>
                                            <select class="form-select" name="id_proveedor" id="ctFProveedor"></select>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">BL / pedimento / referencia <small class="text-muted">(opcional)</small></label>
                                            <input type="text" class="form-control" name="referencia" id="ctFReferencia" maxlength="100">
                                        </div>
                                    </div>

                                    <h6 class="ct-seccion"><i class="ri-shield-check-line"></i> Inspección exterior</h6>
                                    <p class="text-muted small">Revisión superficial: que el sello esté bien. Si hay algo raro, toma evidencias (fotos o video).</p>
                                    <div class="row g-3 mb-4">
                                        <div class="col-md-6">
                                            <label class="form-label">No. de sello / marchamo</label>
                                            <input type="text" class="form-control text-uppercase" name="sello" id="ctFSello" maxlength="50">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Estado del sello</label>
                                            <select class="form-select" name="estado_sello" id="ctFEstadoSello">
                                                <option value="integro">Íntegro</option>
                                                <option value="violado">Violado / dañado</option>
                                                <option value="sin_sello">Llegó sin sello</option>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label d-flex justify-content-between align-items-center">Evidencias
                                                <span class="d-flex gap-1 ct-editable">
                                                    <button type="button" class="btn btn-sm btn-soft-primary" data-ct-foto="camara" data-etapa-foto="exterior" title="Tomar foto"><i class="ri-camera-fill"></i></button>
                                                    <button type="button" class="btn btn-sm btn-soft-danger" data-ct-foto="video" data-etapa-foto="exterior" title="Grabar video"><i class="ri-video-add-line"></i></button>
                                                    <button type="button" class="btn btn-sm btn-soft-secondary" data-ct-foto="galeria" data-etapa-foto="exterior" title="Elegir de galería"><i class="ri-image-add-line"></i></button>
                                                </span>
                                            </label>
                                            <div class="ct-galeria" data-galeria="exterior"></div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Observaciones</label>
                                            <textarea class="form-control" name="observaciones" id="ctFObsExterior" rows="3" placeholder="Estado exterior del contenedor y del sello..."></textarea>
                                        </div>
                                    </div>

                                    <h6 class="ct-seccion"><i class="ri-door-open-line"></i> Apertura y carga</h6>
                                    <div class="form-check form-switch form-switch-lg mb-2">
                                        <input class="form-check-input" type="checkbox" id="ctFApertura">
                                        <label class="form-check-label" for="ctFApertura">El contenedor ya se abrió</label>
                                        <small class="text-muted ms-2" id="ctAperturaInfo"></small>
                                    </div>
                                    <div class="row g-3 mb-4 d-none" id="ctAperturaWrap">
                                        <div class="col-md-6">
                                            <label class="form-label d-flex justify-content-between align-items-center">Evidencias de la carga
                                                <span class="d-flex gap-1 ct-editable">
                                                    <button type="button" class="btn btn-sm btn-soft-primary" data-ct-foto="camara" data-etapa-foto="apertura" title="Tomar foto"><i class="ri-camera-fill"></i></button>
                                                    <button type="button" class="btn btn-sm btn-soft-danger" data-ct-foto="video" data-etapa-foto="apertura" title="Grabar video"><i class="ri-video-add-line"></i></button>
                                                    <button type="button" class="btn btn-sm btn-soft-secondary" data-ct-foto="galeria" data-etapa-foto="apertura" title="Elegir de galería"><i class="ri-image-add-line"></i></button>
                                                </span>
                                            </label>
                                            <div class="ct-galeria" data-galeria="apertura"></div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">¿Cómo viene la carga?</label>
                                            <textarea class="form-control" name="obs_apertura" id="ctFObsApertura" rows="3" placeholder="Acomodo, amarres, golpes visibles..."></textarea>
                                        </div>
                                    </div>

                                    <h6 class="ct-seccion"><i class="ri-attachment-2"></i> Documentos <small class="text-muted fw-normal">(BL, packing list, pedimento...)</small></h6>
                                    <input type="file" class="form-control mb-2 ct-editable" id="ctDocumentos" multiple>
                                    <div id="ctListaDocumentos" class="list-group list-group-flush small"></div>

                                    <div class="d-flex justify-content-end gap-2 mt-3 ct-editable">
                                        <button type="button" class="btn btn-light d-none" id="ctBtnCancelarNuevo">Cancelar</button>
                                        <button type="button" class="btn btn-primary" id="ctBtnEtapa1"><i class="ri-save-3-line me-1"></i> <span>Registrar contenedor</span></button>
                                    </div>
                                </div>
                            </form>

                            <!-- ===== Etapa 2: revisión de la cabina o del chasis ===== -->
                            <div class="card mb-3 ct-etapa d-none" id="ctEtapaRevision">
                                <div class="card-header d-flex justify-content-between align-items-center">
                                    <h6 class="mb-0" id="ctRevTitulo">2. Revisión</h6>
                                    <small class="text-muted" id="ctRevInfo"></small>
                                </div>
                                <div class="card-body">
                                    <div class="mb-3"><small class="text-muted d-block">Producto</small><strong id="ctRevProducto">-</strong> <span class="text-muted">· VIN origen <span class="ct-numero-lg" id="ctRevVin"></span></span></div>

                                    <div class="alert alert-warning py-2 small d-none" id="ctRevBloqueo">Primero registra la <strong>apertura del contenedor</strong> en la etapa 1.</div>

                                    <label class="form-label">Resultado de la revisión</label>
                                    <div class="d-flex flex-wrap gap-2 mb-3">
                                        <input type="radio" class="btn-check" name="ctResultado" id="ctResOk" value="ok">
                                        <label class="btn btn-outline-success" for="ctResOk"><i class="ri-checkbox-circle-line me-1"></i> Sin detalles</label>
                                        <input type="radio" class="btn-check" name="ctResultado" id="ctResDet" value="con_detalle">
                                        <label class="btn btn-outline-warning" for="ctResDet"><i class="ri-flag-2-line me-1"></i> Con detalles (golpe leve, rayón...)</label>
                                    </div>

                                    <div class="d-none mb-3" id="ctHallazgosWrap">
                                        <div class="alert alert-info py-2 small mb-2"><i class="ri-flag-2-fill me-1"></i>
                                            Los detalles quedan como <strong>bandera</strong> ligada al VIN origen. La pieza entra igual a su almacén destino.</div>
                                        <div id="ctHallazgos"></div>
                                        <button type="button" class="btn btn-sm btn-outline-primary ct-editable" id="ctBtnAgregarHallazgo"><i class="ri-add-line"></i> Agregar detalle</button>
                                    </div>

                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label d-flex justify-content-between align-items-center">Evidencias
                                                <span class="d-flex gap-1 ct-editable">
                                                    <button type="button" class="btn btn-sm btn-soft-primary" data-ct-foto="camara" data-etapa-foto="rev" title="Tomar foto"><i class="ri-camera-fill"></i></button>
                                                    <button type="button" class="btn btn-sm btn-soft-danger" data-ct-foto="video" data-etapa-foto="rev" title="Grabar video"><i class="ri-video-add-line"></i></button>
                                                    <button type="button" class="btn btn-sm btn-soft-secondary" data-ct-foto="galeria" data-etapa-foto="rev" title="Elegir de galería"><i class="ri-image-add-line"></i></button>
                                                </span>
                                            </label>
                                            <div class="ct-galeria" data-galeria="rev"></div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Observaciones</label>
                                            <textarea id="ctRevObs" class="form-control" rows="3"></textarea>
                                        </div>
                                    </div>
                                    <div class="text-end mt-3 ct-editable">
                                        <button class="btn btn-primary" id="ctBtnRevision"><i class="ri-save-3-line me-1"></i> <span>Guardar revisión</span></button>
                                    </div>
                                </div>
                            </div>

                            <input type="file" id="ctInputCamara" accept="image/*" capture="environment" class="d-none">
                            <input type="file" id="ctInputVideo" accept="video/*" capture="environment" class="d-none">
                            <input type="file" id="ctInputGaleria" accept="image/*,video/*" multiple class="d-none">

                            <!-- Barra final -->
                            <div class="rc-savebar d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3" id="ctSaveBar">
                                <div>
                                    <div class="fw-semibold" id="ctResumen"></div>
                                    <small class="text-muted">Al cerrar, la pieza entra al almacén destino (lote = VIN origen).</small>
                                </div>
                                <div class="d-flex flex-wrap gap-2">
                                    <button class="btn btn-outline-danger" id="ctBtnNoConforme"><i class="ri-forbid-2-line me-1"></i> Enviar a no conforme / cuarentena</button>
                                    <button class="btn btn-success btn-lg" id="ctBtnCerrar" disabled><i class="ri-check-double-line me-1"></i> Cerrar recepción</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div><!-- /tabRecepCont -->
            </div><!-- /tab-content -->
        </div>
    </div>
</div>

<!-- Modal evidencias -->
<div class="modal fade" id="modalEvidencias" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="ri-image-line me-1"></i> Fotografías del producto <span class="text-muted fs-14" id="modalEvidenciasProducto"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row" id="galeriaProducto"></div>
            </div>
        </div>
    </div>
</div>

<!-- Modal: no conforme / cuarentena -->
<div class="modal fade" id="ctModalNC" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger-subtle">
                <h5 class="modal-title text-danger"><i class="ri-forbid-2-line me-1"></i> Enviar a no conforme / cuarentena</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">Úsalo cuando el problema es del <strong>contenedor completo</strong>. La <span id="ctNCCarga">carga</span> del VIN
                    <strong class="ct-numero-lg" id="ctNCVin"></strong> entrará al almacén que elijas y la recepción se cierra.
                    Para liberarla después se usa un traspaso entre almacenes.</p>
                <div class="mb-3">
                    <label class="form-label">Almacén (no conforme / cuarentena) <span class="text-danger">*</span></label>
                    <select class="form-select" id="ctNCAlmacen"></select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Motivo <span class="text-danger">*</span></label>
                    <textarea class="form-control" id="ctNCMotivo" rows="3" placeholder="Qué problema tiene el contenedor..."></textarea>
                </div>
                <div>
                    <label class="form-label">Evidencias (fotos o videos)</label>
                    <input type="file" class="form-control" id="ctNCFotos" accept="image/*,video/*" multiple>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger" id="ctNCConfirmar"><i class="ri-forbid-2-line me-1"></i> Enviar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: vista de evidencia -->
<div class="modal fade" id="ctModalFoto" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title" id="ctModalFotoTitulo">Evidencia</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center" id="ctModalFotoBody"></div>
        </div>
    </div>
</div>

<?php footerAdmin($data); ?>
