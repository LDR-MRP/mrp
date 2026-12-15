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
    /* Pestañas: avisos / recepción */
    .rc-tipos { border-bottom: 0; gap: 8px; }
    .rc-tipos .nav-link { border-radius: 10px; border: 1px solid #e9ebec; background: #fff; color: #495057; font-weight: 600; padding: 10px 18px; display: flex; align-items: center; gap: 8px; }
    .rc-tipos .nav-link i { font-size: 18px; }
    .rc-tipos .nav-link.active { background: #405189; border-color: #405189; color: #fff; }
    .rc-tipos .nav-link .badge { font-size: 11px; }
    /* Avisos de llegada: listado */
    .av-tabla th { background: #f3f6f9; font-size: 12px; text-transform: uppercase; color: #495057; white-space: nowrap; }
    .av-tabla td { vertical-align: middle; }
    .av-chip { font-family: "Roboto Mono", Consolas, monospace; font-size: 11.5px; }
    .av-mono { font-family: "Roboto Mono", Consolas, monospace; letter-spacing: .5px; }

    /* Modal del aviso (mismo formato que Traspasos / Movimientos) */
    .av-seccion { font-size: .75rem; text-transform: uppercase; letter-spacing: .05em; font-weight: 600; color: var(--vz-secondary-color, #878a99); margin-bottom: .75rem; display: flex; align-items: center; gap: .4rem; padding-bottom: .4rem; border-bottom: 1px dashed var(--vz-border-color, #e9ebec); }
    .av-seccion i { font-size: 1rem; color: var(--vz-primary, #405189); }
    .av-seccion .badge { text-transform: none; letter-spacing: 0; }
    .av-modal-body { background: #f3f6f9; }
    .av-card { border: 0; box-shadow: 0 1px 2px rgba(56,65,74,.15); }
    .av-card > .card-header { background: var(--vz-card-bg, #fff); border-bottom: 1px solid var(--vz-border-color, #e9ebec); padding: .75rem 1rem; }
    .av-card .card-title { font-size: .875rem; font-weight: 600; display: flex; align-items: center; gap: .4rem; }
    .av-card .card-title i { color: var(--vz-primary, #405189); font-size: 1.05rem; }
    .av-kpi .card-body { padding: .85rem 1rem; }
    .av-kpi .av-kpi-lbl { font-size: .7rem; text-transform: uppercase; letter-spacing: .04em; color: var(--vz-secondary-color, #878a99); font-weight: 600; }
    .av-kpi .av-kpi-val { font-size: 1.35rem; font-weight: 600; line-height: 1.2; margin: 0; }
    .av-kpi.falta { box-shadow: 0 0 0 1px var(--vz-danger, #f06548); }
    .av-tabla-cont tfoot th { font-size: .8125rem; }
    .av-tabla-cont td.text-end input { text-align: right; }
    .av-res-box { background: var(--vz-light, #f3f6f9); border-radius: .5rem; padding: .65rem .9rem; height: 100%; }
    .av-res-box .av-res-lbl { font-size: .7rem; text-transform: uppercase; letter-spacing: .04em; color: var(--vz-secondary-color, #878a99); }
    .av-res-box .av-res-val { font-size: 1.25rem; font-weight: 600; line-height: 1.2; }
    .av-res-box.cab { background: var(--vz-primary-bg-subtle, #e2e5ed); }
    .av-res-box.cab .av-res-val { color: var(--vz-primary, #405189); }
    .av-res-box.cha { background: var(--vz-warning-bg-subtle, #fef4e4); }
    .av-res-box.cha .av-res-val { color: #c48a10; }
    .av-res-box.falta { background: var(--vz-danger-bg-subtle, #fde8e4); }
    .av-res-box.falta .av-res-val { color: var(--vz-danger, #f06548); }

    .av-tramo { background: #f8f9fb; border: 1px solid #eef0f4; border-radius: .5rem; padding: .85rem 1rem; margin-bottom: .75rem; }
    .av-tramo-tit { display: flex; align-items: center; gap: .4rem; font-weight: 600; font-size: .8125rem; margin-bottom: .5rem; }
    .av-tramo .form-label { font-size: .75rem; margin-bottom: .25rem; color: var(--vz-secondary-color, #878a99); }
    .av-flecha { display: flex; align-items: flex-end; justify-content: center; padding-bottom: .45rem; font-size: 1.2rem; color: var(--vz-secondary-color, #878a99); }

    .av-tabla-cont thead th { font-size: .75rem; text-transform: uppercase; letter-spacing: .03em; color: var(--vz-secondary-color, #878a99); font-weight: 600; white-space: nowrap; }
    .av-tabla-cont td { vertical-align: middle; }
    .av-tabla-cont .form-control { min-width: 80px; }
    .av-tabla-cont tr.av-cab td:first-child { box-shadow: inset 4px 0 0 var(--vz-primary, #405189); }
    .av-tabla-cont tr.av-cha td:first-child { box-shadow: inset 4px 0 0 var(--vz-warning, #f7b84b); }
    .av-tabla-cont tr.av-sin-carga td:first-child { box-shadow: inset 4px 0 0 var(--vz-danger, #f06548); }
    .av-tabla-cont tr.av-recibido { background: var(--vz-light, #f8f9fa); }
    .av-num { font-weight: 600; }

    /* Cabina / chasis: resaltado */
    .av-carga { display: flex; gap: .35rem; }
    .av-carga .btn { flex: 1; font-weight: 600; white-space: nowrap; }
    .av-carga .btn[data-carga="cabina"] { color: var(--vz-primary, #405189); border-color: var(--vz-primary, #405189); background: transparent; }
    .av-carga .btn[data-carga="chasis"] { color: #c48a10; border-color: var(--vz-warning, #f7b84b); background: transparent; }
    .av-carga .btn[data-carga="cabina"].active { background: var(--vz-primary, #405189); color: #fff; }
    .av-carga .btn[data-carga="chasis"].active { background: var(--vz-warning, #f7b84b); color: #212529; }
    .av-carga .btn:disabled { opacity: 1; }
    .av-carga .btn:disabled:not(.active) { opacity: .3; }
    .av-sin-carga .av-carga .btn { border-style: dashed; border-color: var(--vz-danger, #f06548); }
    .ct-pill-carga { display: inline-flex; align-items: center; gap: 6px; font-weight: 800; letter-spacing: .5px; text-transform: uppercase; border-radius: 8px; padding: 4px 12px; }
    .ct-pill-carga.cabina { background: #405189; color: #fff; }
    .ct-pill-carga.chasis { background: #f7b84b; color: #212529; }
    .ct-carga-opc .btn { font-weight: 700; font-size: 16px; padding: 12px; border-width: 2px; }
    .ct-carga-opc .btn-check:checked + .btn.ct-cab { background: #405189; border-color: #405189; color: #fff; }
    .ct-carga-opc .btn-check:checked + .btn.ct-cha { background: #f7b84b; border-color: #f7b84b; color: #212529; }
    .ct-carga-opc .btn.ct-cha { color: #a86c00; border-color: #f7b84b; }
    .ct-carga-opc .btn-check:disabled + .btn { opacity: 1; }
    .ct-carga-opc .btn-check:disabled:not(:checked) + .btn { opacity: .3; }
    /* Recepción guiada por pasos */
    .ct-guia { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; background: #f8f9fb; border: 1px solid #eef0f4; border-radius: 10px; padding: 10px 12px; }
    .ct-guia .ct-guia-tit { font-weight: 600; font-size: 13px; margin-right: 6px; }
    .ct-guia .ct-chk { display: inline-flex; align-items: center; gap: 4px; font-size: 12.5px; border-radius: 20px; padding: 3px 10px; background: #fff; border: 1px solid #e9ebec; color: #878a99; cursor: pointer; }
    .ct-guia .ct-chk.ok { background: #e6f7f4; border-color: #b6e9df; color: #0a8f7b; }
    .ct-guia .ct-chk.falta { background: #fdeeea; border-color: #f8c9bd; color: #d4502f; }
    .ct-paso { display: flex; gap: 14px; position: relative; padding-bottom: 22px; }
    .ct-paso:not(.ct-paso-ultimo)::before { content: ""; position: absolute; left: 15px; top: 34px; bottom: 4px; width: 2px; background: #e9ebec; }
    .ct-paso.ok:not(.ct-paso-ultimo)::before { background: #0ab39c; }
    .ct-paso-num { width: 32px; height: 32px; flex: 0 0 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; background: #e9ebec; color: #878a99; z-index: 1; }
    .ct-paso.actual .ct-paso-num { background: #405189; color: #fff; box-shadow: 0 0 0 4px rgba(64,81,137,.15); }
    .ct-paso.ok .ct-paso-num { background: #0ab39c; color: #fff; }
    .ct-paso.ok .ct-paso-num::after { content: "\eb7b"; font-family: remixicon; }
    .ct-paso.ok .ct-paso-num { font-size: 0; }
    .ct-paso.ok .ct-paso-num::after { font-size: 16px; }
    .ct-paso-body { flex: 1; min-width: 0; }
    .ct-paso-tit { font-weight: 600; font-size: 14.5px; margin: 5px 0 10px; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .ct-paso-estado:empty { display: none; }
    .ct-paso.bloqueado .ct-paso-body { opacity: .45; pointer-events: none; }
    .ct-aviso-card { background: #f8f9fb; border: 1px solid #eef0f4; border-radius: 10px; padding: 10px 14px; font-size: 13px; height: 100%; }
    .ct-aviso-card .ct-dato small { display: block; color: #878a99; font-size: 11px; text-transform: uppercase; letter-spacing: .3px; }
    .ct-sello-opc { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
    .ct-sello-opc .btn { display: flex; flex-direction: column; align-items: center; gap: 2px; border: 2px solid #e9ebec; background: #fff; border-radius: 10px; padding: 10px 6px; font-weight: 600; }
    .ct-sello-opc .btn i { font-size: 22px; }
    .ct-sello-opc .btn small { font-weight: 400; color: #878a99; font-size: 11.5px; }
    .ct-sello-opc .btn[data-sello="integro"].active { border-color: #0ab39c; background: #e6f7f4; color: #0a8f7b; }
    .ct-sello-opc .btn[data-sello="violado"].active { border-color: #f06548; background: #fdeeea; color: #d4502f; }
    .ct-sello-opc .btn[data-sello="sin_sello"].active { border-color: #f7b84b; background: #fef6e7; color: #a86c00; }
    .ct-sello-opc .btn:disabled { opacity: 1; }
    .ct-sello-opc .btn:disabled:not(.active) { opacity: .4; }
    @media (max-width: 575px) { .ct-sello-opc { grid-template-columns: 1fr; } }
</style>
<script>
    // Permisos del módulo (los valida también el servidor)
    const IMP_PERM = <?= json_encode([
        'w' => !empty($_SESSION['permisosMod']['w']),
        'u' => !empty($_SESSION['permisosMod']['u']),
        'd' => !empty($_SESSION['permisosMod']['d']),
    ]) ?>;
</script>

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

            <ul class="nav nav-pills rc-tipos mb-3" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="btnTabAvisos" data-bs-toggle="pill" data-bs-target="#tabAvisos" type="button" role="tab">
                        <i class="ri-mail-send-line"></i> 1. Avisos de llegada
                        <span class="badge bg-warning-subtle text-warning d-none" id="badgeAvPendientes">0</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="btnTabRecepCont" data-bs-toggle="pill" data-bs-target="#tabRecepCont" type="button" role="tab">
                        <i class="ri-ship-2-line"></i> 2. Recepción de contenedores
                    </button>
                </li>
            </ul>

            <div class="tab-content">
            <!-- ================== AVISOS DE LLEGADA ================== -->
            <div class="tab-pane fade show active" id="tabAvisos" role="tabpanel">
                <div class="card">
                    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <h6 class="mb-0"><i class="ri-mail-send-line me-1"></i> Avisos de llegada</h6>
                            <small class="text-muted">Registra aquí el aviso que manda el agente; después cada contenedor se recibe en la pestaña 2.</small>
                        </div>
                        <div class="d-flex gap-2">
                            <div class="search-box">
                                <input type="text" id="avBuscar" class="form-control form-control-sm" placeholder="Buscar embarque, contenedor, referencia...">
                            </div>
                            <select id="avFiltro" class="form-select form-select-sm" style="width:auto">
                                <option value="pendientes">Con contenedores por recibir</option>
                                <option value="todos">Todos</option>
                                <option value="completos">Recibidos completos</option>
                            </select>
                            <button class="btn btn-sm btn-soft-secondary" id="avBtnRefrescar" title="Actualizar"><i class="ri-refresh-line"></i></button>
                            <button class="btn btn-sm btn-primary" id="avBtnNuevo"><i class="ri-add-line"></i> Nuevo aviso de llegada</button>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0 av-tabla">
                                <thead>
                                    <tr>
                                        <th>Embarque</th>
                                        <th>Consolidado</th>
                                        <th>Fecha aviso</th>
                                        <th>Transportista</th>
                                        <th>Orden / referencia</th>
                                        <th>ETA</th>
                                        <th>Contenedores</th>
                                        <th class="text-center">Recibidos</th>
                                        <th class="text-end">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody id="avTabla"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div><!-- /tabAvisos -->

            <!-- ================== RECEPCIÓN DE CONTENEDORES ================== -->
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
                                            <div class="text-muted small">CONTENEDOR</div>
                                            <h4 class="mb-1 ct-numero-lg" id="ctHdrNumero">-</h4>
                                            <div class="text-muted">VIN origen <strong class="ct-numero-lg" id="ctHdrVin"></strong> · <span id="ctHdrFolio"></span> <span id="ctHdrProveedor"></span></div>
                                        </div>
                                        <div class="text-end">
                                            <span id="ctHdrBandera"></span> <span id="ctHdrEstatus"></span>
                                        </div>
                                    </div>
                                    <div class="row g-3">
                                        <div class="col-sm-3 rc-dato"><small>Aviso / embarque</small><strong id="ctHdrAviso">-</strong></div>
                                        <div class="col-sm-3 rc-dato"><small>Tipo contenedor</small><strong id="ctHdrTipoCont">-</strong></div>
                                        <div class="col-sm-3 rc-dato"><small>Peso / volumen (aviso)</small><strong id="ctHdrPesoVol">-</strong></div>
                                        <div class="col-sm-3 rc-dato"><small>Bultos (aviso)</small><strong id="ctHdrBultos">-</strong></div>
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

                            <!-- ===== Etapa 1: recepción del contenedor (guiada por pasos) ===== -->
                            <form class="card mb-3 ct-etapa" id="ctEtapaRecepcion" autocomplete="off" onsubmit="return false;">
                                <div class="card-header d-flex justify-content-between align-items-center">
                                    <h6 class="mb-0"><i class="ri-ship-2-line me-1"></i> 1. Recepción del contenedor</h6>
                                    <small class="text-muted" id="ctE1Info"></small>
                                </div>
                                <div class="card-body">
                                    <input type="hidden" name="idcontenedor" id="ctFId" value="0">
                                    <input type="hidden" id="ctFNumero">
                                    <!-- Cabina / chasis: viene del aviso de llegada -->
                                    <div class="d-none">
                                        <input type="radio" name="tipo_carga" id="ctFTipoCabina" value="cabina">
                                        <input type="radio" name="tipo_carga" id="ctFTipoChasis" value="chasis">
                                    </div>

                                    <!-- Qué falta -->
                                    <div class="ct-guia mb-4" id="ctGuia"></div>

                                    <!-- Paso 1: contenedor -->
                                    <div class="ct-paso" data-paso="contenedor">
                                        <div class="ct-paso-num">1</div>
                                        <div class="ct-paso-body">
                                            <div class="ct-paso-tit">¿Qué contenedor llegó? <span class="ct-paso-estado" data-estado></span></div>
                                            <div class="row g-3">
                                                <div class="col-lg-6">
                                                    <label class="form-label">Contenedor del aviso de llegada <span class="text-danger">*</span></label>
                                                    <select class="form-select ct-numero-lg" name="id_aviso_contenedor" id="ctFAvisoCont"></select>
                                                    <small class="text-muted d-block mt-1" id="ctFAvisoInfo">Si no aparece, primero registra su aviso de llegada.</small>
                                                </div>
                                                <div class="col-lg-6">
                                                    <div class="ct-aviso-card d-none" id="ctAvisoCard"></div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Paso 2: destino -->
                                    <div class="ct-paso" data-paso="destino">
                                        <div class="ct-paso-num">2</div>
                                        <div class="ct-paso-body">
                                            <div class="ct-paso-tit">¿A dónde entra? <span class="ct-paso-estado" data-estado></span></div>
                                            <div class="row g-3">
                                                <div class="col-md-4">
                                                    <label class="form-label">Almacén destino <span class="text-danger">*</span></label>
                                                    <select class="form-select" name="almacenid" id="ctFAlmacen"></select>
                                                </div>
                                                <div class="col-md-4">
                                                    <label class="form-label">Proveedor <small class="text-muted">(opcional)</small></label>
                                                    <select class="form-select" name="id_proveedor" id="ctFProveedor"></select>
                                                </div>
                                                <div class="col-md-4">
                                                    <label class="form-label">BL / pedimento / referencia <small class="text-muted">(opcional)</small></label>
                                                    <input type="text" class="form-control" name="referencia" id="ctFReferencia" maxlength="100">
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Paso 3: inspección exterior -->
                                    <div class="ct-paso" data-paso="exterior">
                                        <div class="ct-paso-num">3</div>
                                        <div class="ct-paso-body">
                                            <div class="ct-paso-tit">Inspección exterior y sello <span class="ct-paso-estado" data-estado></span></div>
                                            <p class="text-muted small mb-2">Revisa por fuera el contenedor y que el sello coincida con el del aviso.</p>
                                            <select class="d-none" name="estado_sello" id="ctFEstadoSello">
                                                <option value="integro">Íntegro</option>
                                                <option value="violado">Violado / dañado</option>
                                                <option value="sin_sello">Llegó sin sello</option>
                                            </select>
                                            <label class="form-label">¿Cómo llegó el sello? <span class="text-danger">*</span></label>
                                            <div class="ct-sello-opc mb-3">
                                                <button type="button" class="btn" data-sello="integro"><i class="ri-shield-check-line"></i><span>Íntegro</span><small>Coincide y está bien</small></button>
                                                <button type="button" class="btn" data-sello="violado"><i class="ri-shield-cross-line"></i><span>Violado / dañado</span><small>Roto o no coincide</small></button>
                                                <button type="button" class="btn" data-sello="sin_sello"><i class="ri-error-warning-line"></i><span>Sin sello</span><small>Llegó sin marchamo</small></button>
                                            </div>
                                            <div class="row g-3">
                                                <div class="col-md-6" id="ctSelloWrap">
                                                    <label class="form-label">No. de sello / marchamo encontrado <span class="text-danger">*</span></label>
                                                    <input type="text" class="form-control text-uppercase ct-numero-lg" name="sello" id="ctFSello" maxlength="50">
                                                    <small class="d-block mt-1" id="ctSelloComp"></small>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label">Observaciones</label>
                                                    <textarea class="form-control" name="observaciones" id="ctFObsExterior" rows="2" placeholder="Estado exterior del contenedor y del sello..."></textarea>
                                                </div>
                                                <div class="col-12">
                                                    <label class="form-label d-flex justify-content-between align-items-center">
                                                        <span>Evidencias <span class="text-danger d-none" id="ctEvidReq">* obligatorias si el sello no está íntegro</span></span>
                                                        <span class="d-flex gap-1 ct-editable">
                                                    <button type="button" class="btn btn-sm btn-soft-primary" data-ct-foto="camara" data-etapa-foto="exterior" title="Tomar foto"><i class="ri-camera-fill"></i></button>
                                                    <button type="button" class="btn btn-sm btn-soft-danger" data-ct-foto="video" data-etapa-foto="exterior" title="Grabar video"><i class="ri-video-add-line"></i></button>
                                                    <button type="button" class="btn btn-sm btn-soft-secondary" data-ct-foto="galeria" data-etapa-foto="exterior" title="Elegir de galería"><i class="ri-image-add-line"></i></button>
                                                </span>
                                                    </label>
                                                    <div class="ct-galeria" data-galeria="exterior"></div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Paso 4: apertura -->
                                    <div class="ct-paso" data-paso="apertura">
                                        <div class="ct-paso-num">4</div>
                                        <div class="ct-paso-body">
                                            <div class="ct-paso-tit">Apertura y carga <span class="ct-paso-estado" data-estado></span></div>
                                            <div class="form-check form-switch form-switch-lg mb-2">
                                                <input class="form-check-input" type="checkbox" id="ctFApertura">
                                                <label class="form-check-label" for="ctFApertura">Ya abrimos el contenedor</label>
                                                <small class="text-muted ms-2" id="ctAperturaInfo"></small>
                                            </div>
                                            <p class="text-muted small mb-0" id="ctAperturaAyuda">Puedes guardar sin abrirlo y regresar después. La revisión de la pieza se habilita al registrar la apertura.</p>
                                            <div class="row g-3 d-none" id="ctAperturaWrap">
                                                <div class="col-md-6">
                                                    <label class="form-label">¿Cómo viene la carga?</label>
                                                    <textarea class="form-control" name="obs_apertura" id="ctFObsApertura" rows="3" placeholder="Acomodo, amarres, golpes visibles..."></textarea>
                                                </div>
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
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Paso 5: documentos -->
                                    <div class="ct-paso ct-paso-ultimo" data-paso="documentos">
                                        <div class="ct-paso-num">5</div>
                                        <div class="ct-paso-body">
                                            <div class="ct-paso-tit">Documentos <small class="text-muted fw-normal">(opcional · BL, packing list, pedimento...)</small></div>
                                            <input type="file" class="form-control mb-2 ct-editable" id="ctDocumentos" multiple>
                                            <div id="ctListaDocumentos" class="list-group list-group-flush small"></div>
                                        </div>
                                    </div>

                                    <div class="d-flex flex-wrap justify-content-end align-items-center gap-2 mt-3 pt-3 border-top ct-editable">
                                        <span class="small me-auto" id="ctE1Pie"></span>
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
                                    <div class="alert alert-warning py-2 small d-none" id="ctRevBloqueo">Primero registra la <strong>apertura del contenedor</strong> en la etapa 1.</div>

                                    <h6 class="ct-seccion"><i class="ri-barcode-line"></i> Identifica la pieza</h6>
                                    <div class="row g-3 mb-4">
                                        <div class="col-md-6">
                                            <label class="form-label">VIN origen <span class="text-danger">*</span></label>
                                            <input type="hidden" id="ctFVinId">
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
                                            <label class="form-label">Producto <span id="ctFProductoLbl"></span> <span class="text-danger">*</span></label>
                                            <input type="hidden" id="ctFProductoId">
                                            <div class="ct-buscador">
                                                <div class="input-group">
                                                    <span class="input-group-text"><i class="ri-search-line"></i></span>
                                                    <input type="text" class="form-control" id="ctFProducto" placeholder="Buscar clave o descripción...">
                                                </div>
                                                <div class="ct-resultados d-none" id="ctFProductoRes"></div>
                                            </div>
                                        </div>
                                    </div>

                                    <h6 class="ct-seccion"><i class="ri-search-eye-line"></i> Resultado de la revisión</h6>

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

<!-- Modal: aviso de llegada (alta / edición / consulta) -->
<div class="modal fade" id="avModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content border-0">

            <div class="modal-header bg-primary-subtle p-3">
                <div>
                    <h5 class="modal-title mb-0"><i class="ri-ship-2-line align-middle me-1"></i> <span id="avModalTitulo">Nuevo aviso de llegada</span></h5>
                    <small class="text-muted" id="avModalSub">Captura los datos tal como vienen en el aviso del agente.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body p-4 av-modal-body">
                <!-- Indicadores en vivo -->
                <div class="row g-3 mb-3" id="avResumen"></div>

                <form id="avForm" autocomplete="off" onsubmit="return false;">
                    <input type="hidden" name="idaviso" id="avId" value="0">

                    <div class="row g-3 mb-3">
                        <!-- Datos del embarque -->
                        <div class="col-lg-7">
                            <div class="card av-card h-100 mb-0">
                                <div class="card-header"><h6 class="card-title mb-0"><i class="ri-file-list-3-line"></i> Datos del embarque</h6></div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label">Embarque <span class="text-danger">*</span></label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="ri-hashtag"></i></span>
                                                <input type="text" class="form-control av-mono text-uppercase" name="embarque" id="avEmbarque" maxlength="30" placeholder="SIS25001339">
                                                <div class="invalid-feedback">Captura el número de embarque.</div>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Consolidado</label>
                                            <input type="text" class="form-control av-mono text-uppercase" name="consolidado" id="avConsolidado" maxlength="30" placeholder="C00001344">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Fecha del aviso <span class="text-danger">*</span></label>
                                            <input type="datetime-local" class="form-control" name="fecha_aviso" id="avFecha">
                                            <div class="invalid-feedback">Captura la fecha del aviso.</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Bultos</label>
                                            <input type="text" class="form-control" name="bultos" id="avBultos" maxlength="100" placeholder="16 PKG (EXTERNO), 0 CTN (INTERNO)">
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label">Números orden / referencia</label>
                                            <input type="text" class="form-control" name="numeros_referencia" id="avReferencia" maxlength="255" placeholder="LID25-93030LDR-2A">
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label">PDF del aviso de llegada <small class="text-muted">(opcional)</small></label>
                                            <input type="file" class="form-control" name="archivo_aviso" id="avArchivo">
                                            <div class="small mt-1" id="avArchivoActual"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Transportista y entrega -->
                        <div class="col-lg-5">
                            <div class="card av-card h-100 mb-0">
                                <div class="card-header"><h6 class="card-title mb-0"><i class="ri-user-received-2-line"></i> Transportista y entrega</h6></div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-12">
                                            <label class="form-label">Transportista</label>
                                            <input type="text" class="form-control" name="transportista" id="avTransportista" maxlength="150" placeholder="KMTC KOREA MARINE">
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label">Nombre del transportista <small class="text-muted">(quien entrega)</small></label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="ri-user-line"></i></span>
                                                <input type="text" class="form-control" name="nombre_transportista" id="avNombreTransp" maxlength="150" placeholder="Nombre y apellidos">
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label">Identificación oficial <small class="text-muted">(tipo y número)</small></label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="ri-profile-line"></i></span>
                                                <input type="text" class="form-control" name="identificacion_oficial" id="avIdentificacion" maxlength="100" placeholder="INE 1234567890">
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label">Foto de la identificación <small class="text-muted">(opcional)</small></label>
                                            <input type="file" class="form-control" name="archivo_identificacion" id="avArchivoId" accept="image/*,application/pdf">
                                            <div class="small mt-1" id="avArchivoIdActual"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Ruta -->
                    <div class="card av-card mb-3">
                        <div class="card-header d-flex align-items-center">
                            <h6 class="card-title mb-0 flex-grow-1"><i class="ri-route-line"></i> Información de la ruta</h6>
                            <button type="button" class="btn btn-sm btn-soft-primary av-editable" id="avBtnRuta"><i class="ri-add-line align-middle"></i> Agregar tramo</button>
                        </div>
                        <div class="card-body pb-1" id="avRutas"></div>
                    </div>

                    <!-- Contenedores -->
                    <div class="card av-card mb-3">
                        <div class="card-header d-flex flex-wrap align-items-center gap-2">
                            <h6 class="card-title mb-0 flex-grow-1"><i class="ri-ship-2-line"></i> Contenedores <span class="badge bg-primary-subtle text-primary ms-1" id="avTotalCont">0</span></h6>
                            <span class="d-flex flex-wrap align-items-center gap-2 av-editable">
                                <span class="text-muted fs-12">Marcar todos:</span>
                                <button type="button" class="btn btn-sm btn-outline-primary" data-carga-todos="cabina"><i class="ri-truck-line align-middle"></i> Cabina</button>
                                <button type="button" class="btn btn-sm btn-outline-warning" data-carga-todos="chasis"><i class="ri-road-map-line align-middle"></i> Chasis</button>
                                <span class="vr mx-1"></span>
                                <button type="button" class="btn btn-sm btn-primary" id="avBtnContenedor"><i class="ri-add-line align-middle"></i> Agregar contenedor</button>
                            </span>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table align-middle mb-0 av-tabla-cont">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width:36px">#</th>
                                            <th style="min-width:150px">Contenedor <span class="text-danger">*</span></th>
                                            <th style="min-width:200px">¿Cabina o chasis? <span class="text-danger">*</span></th>
                                            <th>Sello</th>
                                            <th>Tipo</th>
                                            <th class="text-end">Peso (kg)</th>
                                            <th class="text-end">Volumen (m³)</th>
                                            <th>Bultos</th>
                                            <th style="min-width:130px">Recepción</th>
                                            <th class="av-editable" style="width:40px"></th>
                                        </tr>
                                    </thead>
                                    <tbody id="avContenedores"></tbody>
                                    <tfoot class="table-light">
                                        <tr>
                                            <th colspan="5" class="text-end">Totales</th>
                                            <th class="text-end" id="avTotPeso">0</th>
                                            <th class="text-end" id="avTotVol">0</th>
                                            <th colspan="3"></th>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Observaciones -->
                    <div class="card av-card mb-0">
                        <div class="card-header"><h6 class="card-title mb-0"><i class="ri-chat-3-line"></i> Observaciones</h6></div>
                        <div class="card-body">
                            <textarea class="form-control" name="observaciones" id="avObs" rows="2" placeholder="Opcional"></textarea>
                            <div class="d-none" id="avInfoRegistro"></div>
                        </div>
                    </div>
                </form>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-soft-danger me-auto d-none" id="avBtnEliminar"><i class="ri-delete-bin-line align-middle me-1"></i> Eliminar aviso</button>
                <span class="small me-2 d-none d-md-inline" id="avPie"></span>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-primary av-editable" id="avBtnGuardar"><i class="ri-save-3-line align-middle me-1"></i> Guardar aviso</button>
            </div>
        </div>
    </div>
</div>

<?php footerAdmin($data); ?>
