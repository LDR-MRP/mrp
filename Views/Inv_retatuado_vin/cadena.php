<?php headerAdmin($data); ?>
<?php /* MAQUETA: solo interfaz, los datos son de ejemplo. */ ?>

<style>
    .rt-mono { font-family: var(--vz-font-monospace, SFMono-Regular, Menlo, Consolas, monospace); letter-spacing: .05em; }
    .rt-label { font-size: 12px; color: var(--vz-secondary-color); }
    .rt-step { display: flex; gap: 18px; }
    .rt-step-rail { display: flex; flex-direction: column; align-items: center; width: 30px; flex: none; }
    .rt-step-dot { width: 30px; height: 30px; border-radius: 50%; display: grid; place-items: center; color: #fff; font-weight: 700; font-size: 13px; background: var(--vz-secondary); }
    .rt-step-line { flex: 1; width: 2px; background: var(--vz-border-color); margin: 4px 0; }
    .rt-step-card { flex: 1; border: 1px solid var(--vz-border-color); border-radius: 8px; padding: 16px 20px; margin-bottom: 18px; background: var(--vz-light); }
    .rt-step.is-current .rt-step-dot { background: var(--vz-success); }
    .rt-step.is-current .rt-step-card { border: 2px solid var(--vz-success); background: var(--vz-card-bg, #fff); }
</style>

<div class="main-content">
    <div class="page-content">
        <div class="container-fluid">

            <div class="row">
                <div class="col-12">
                    <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                        <h4 class="mb-sm-0">
                            <?= $data['page_title'] ?>
                            <span class="badge bg-warning-subtle text-warning fs-11 align-middle ms-1">Maqueta</span>
                        </h4>
                        <div class="page-title-right">
                            <a href="<?= base_url(); ?>/inv_retatuado_vin/bitacora" class="btn btn-sm btn-light"><i class="ri-arrow-left-line align-bottom me-1"></i> Regresar a la bitácora</a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row justify-content-center">
                <div class="col-xxl-9 col-xl-10">

                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title mb-1">Aumark S5-E6-MT (Nacional)</h5>
                            <p class="text-muted mb-0 fs-13">Misma unidad física · 3 VINs en su cadena</p>
                        </div>
                        <div class="card-body bg-light-subtle border-bottom">
                            <div class="row g-3">
                                <div class="col-md-3"><div class="rt-label">Número de motor</div><div class="fw-semibold rt-mono mt-1">[No. MOTOR]</div></div>
                                <div class="col-md-3"><div class="rt-label">VIN de origen</div><div class="fw-semibold rt-mono mt-1">[VIN FABRICANTE]</div></div>
                                <div class="col-md-3"><div class="rt-label">Color</div><div class="fw-semibold mt-1">Blanco</div></div>
                                <div class="col-md-3"><div class="rt-label">Almacén actual</div><div class="fw-semibold mt-1">PL01-ALM-PT</div></div>
                            </div>
                        </div>
                        <div class="card-body">

                            <div class="rt-step is-current">
                                <div class="rt-step-rail"><span class="rt-step-dot">3</span><span class="rt-step-line"></span></div>
                                <div class="rt-step-card">
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <span class="rt-mono fw-bold fs-17">3LD12B2J6VA000218</span>
                                        <span class="badge bg-success-subtle text-success">Vigente · Tatuado</span>
                                        <span class="ms-auto text-muted fs-13">Año modelo 2027</span>
                                    </div>
                                    <div class="row g-2 mt-2 fs-13">
                                        <div class="col-md-4"><span class="text-muted">Generado</span><br><b>28-nov-2026</b></div>
                                        <div class="col-md-4"><span class="text-muted">Sustituye a</span><br><b class="rt-mono">…7TA001536</b></div>
                                        <div class="col-md-4"><span class="text-muted">Usuario</span><br><b>[Usuario]</b></div>
                                    </div>
                                    <div class="d-flex align-items-center gap-2 mt-3">
                                        <button type="button" class="btn btn-sm btn-outline-danger"><i class="ri-arrow-go-back-line align-bottom me-1"></i> Revertir retatuado</button>
                                        <span class="text-muted fs-12">Disponible mientras no se facture ni se traslade</span>
                                    </div>
                                </div>
                            </div>

                            <div class="rt-step">
                                <div class="rt-step-rail"><span class="rt-step-dot">2</span><span class="rt-step-line"></span></div>
                                <div class="rt-step-card">
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <span class="rt-mono fw-bold fs-17 text-muted">3LD12B2J7TA001536</span>
                                        <span class="badge bg-secondary-subtle text-secondary">Sustituido</span>
                                        <span class="ms-auto text-muted fs-13">Año modelo 2026</span>
                                    </div>
                                    <div class="row g-2 mt-2 fs-13">
                                        <div class="col-md-4"><span class="text-muted">Vigente</span><br><b>14-ene-2026 → 28-nov-2026</b></div>
                                        <div class="col-md-4"><span class="text-muted">Motivo</span><br><b>Cambio de año modelo</b></div>
                                        <div class="col-md-4"><span class="text-muted">Usuario</span><br><b>[Usuario]</b></div>
                                    </div>
                                </div>
                            </div>

                            <div class="rt-step">
                                <div class="rt-step-rail"><span class="rt-step-dot">1</span></div>
                                <div class="rt-step-card mb-0">
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <span class="rt-mono fw-bold fs-17 text-muted">3LD12B2J0SA004812</span>
                                        <span class="badge bg-secondary-subtle text-secondary">Sustituido · VIN original</span>
                                        <span class="ms-auto text-muted fs-13">Año modelo 2025</span>
                                    </div>
                                    <div class="row g-2 mt-2 fs-13">
                                        <div class="col-md-4"><span class="text-muted">Vigente</span><br><b>[Fecha alta] → 14-ene-2026</b></div>
                                        <div class="col-md-4"><span class="text-muted">Motivo</span><br><b>Cambio de año modelo</b></div>
                                        <div class="col-md-4"><span class="text-muted">Usuario</span><br><b>[Usuario]</b></div>
                                    </div>
                                </div>
                            </div>

                        </div>
                        <div class="card-footer">
                            <h6 class="fs-14 fw-semibold mb-3">Historial de la unidad</h6>
                            <ul class="list-unstyled mb-0 fs-13">
                                <li class="d-flex gap-3 py-1"><span class="text-muted" style="width:170px;flex:none">28-nov-2026 · [Usuario]</span><span>Retatuado 2026 → 2027. Asociación (motor, VIN de origen, color) movida al VIN nuevo.</span></li>
                                <li class="d-flex gap-3 py-1"><span class="text-muted" style="width:170px;flex:none">03-mar-2026 · [Usuario]</span><span>Traslado PL02-ALM-PT → PL01-ALM-PT con VIN …7TA001536.</span></li>
                                <li class="d-flex gap-3 py-1"><span class="text-muted" style="width:170px;flex:none">14-ene-2026 · [Usuario]</span><span>Retatuado 2025 → 2026.</span></li>
                            </ul>
                        </div>
                    </div>

                </div>
            </div>

        </div>
    </div>

    <footer class="footer">
        <div class="container-fluid">
            <div class="row">
                <div class="col-sm-6">
                    <script>document.write(new Date().getFullYear())</script> © LDR.
                </div>
                <div class="col-sm-6">
                    <div class="text-sm-end d-none d-sm-block">LDR Solutions · MRP</div>
                </div>
            </div>
        </div>
    </footer>
</div>
<?php footerAdmin($data); ?>
