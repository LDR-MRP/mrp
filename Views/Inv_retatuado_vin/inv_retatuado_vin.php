<?php headerAdmin($data); ?>
<?php /* MAQUETA: solo interfaz, los datos son de ejemplo y no se guarda nada. */ ?>

<style>
    .rt-mono { font-family: var(--vz-font-monospace, SFMono-Regular, Menlo, Consolas, monospace); letter-spacing: .05em; }
    .rt-label { font-size: 12px; color: var(--vz-secondary-color); }
    .rt-val { font-size: 14px; font-weight: 600; margin-top: 2px; }
    .rt-chain-item { border: 1px solid var(--vz-border-color); border-radius: 8px; padding: 14px 16px; flex: 1 1 220px; }
    .rt-chain-item.is-old { background: var(--vz-light); }
    .rt-chain-item.is-old .rt-mono { color: var(--vz-secondary-color); text-decoration: line-through; }
    .rt-chain-item.is-current { border: 2px solid var(--vz-primary); background: rgba(var(--vz-primary-rgb), .06); }
    .rt-chain-item.is-new { border: 2px dashed var(--vz-success); background: rgba(var(--vz-success-rgb), .06); }
    .rt-vin-grid { display: grid; grid-template-columns: repeat(17, minmax(0, 1fr)); gap: 3px; }
    .rt-vin-grid span { display: grid; place-items: center; height: 34px; border-radius: 4px; font-weight: 700;
        font-family: var(--vz-font-monospace, monospace); background: var(--vz-light); color: var(--vz-body-color); }
    .rt-vin-grid .wmi { background: rgba(var(--vz-primary-rgb), .12); color: var(--vz-primary); }
    .rt-vin-grid .vds { background: rgba(var(--vz-success-rgb), .12); color: var(--vz-success); }
    .rt-vin-grid .chk { background: rgba(var(--vz-warning-rgb), .18); color: #9a6200; }
    .rt-vin-grid .anio { background: var(--vz-primary); color: #fff; }
    .rt-vin-grid .planta { background: rgba(var(--vz-info-rgb), .14); color: var(--vz-info); }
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
                        <div class="page-title-right d-flex align-items-center gap-3">
                            <ol class="breadcrumb m-0">
                                <li class="breadcrumb-item"><a href="javascript: void(0);">VIN/NIV</a></li>
                                <li class="breadcrumb-item active">Retatuado</li>
                            </ol>
                            <a href="<?= base_url(); ?>/inv_retatuado_vin/bitacora" class="btn btn-sm btn-soft-primary">
                                <i class="ri-file-list-3-line align-bottom me-1"></i> Bitácora de retatuados
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Buscar VIN -->
            <div class="card">
                <div class="card-body">
                    <div class="row g-3 align-items-end">
                        <div class="col-lg-9">
                            <label class="form-label fw-semibold" for="rtBuscarVin">VIN actual de la unidad</label>
                            <div class="input-group input-group-lg">
                                <span class="input-group-text bg-white"><i class="ri-barcode-line text-primary"></i></span>
                                <input type="text" class="form-control rt-mono fw-bold" id="rtBuscarVin" value="3LD12B2J7TA001536">
                            </div>
                            <small class="text-muted">Escanee con la pistola o escriba el VIN</small>
                        </div>
                        <div class="col-lg-3 d-grid">
                            <button type="button" class="btn btn-primary btn-lg"><i class="ri-search-line align-bottom me-1"></i> Buscar</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row">
                <!-- Columna izquierda -->
                <div class="col-xl-8">

                    <div class="card">
                        <div class="card-header d-flex align-items-center">
                            <h5 class="card-title mb-0 flex-grow-1">Unidad encontrada</h5>
                            <span class="badge bg-success-subtle text-success fs-12">Tatuado · en almacén</span>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-4"><div class="rt-label">Modelo</div><div class="rt-val">Aumark S5-E6-MT (Nacional)</div></div>
                                <div class="col-md-4"><div class="rt-label">SKU</div><div class="rt-val rt-mono">AUS5-AUNDSLTM4X2</div></div>
                                <div class="col-md-4"><div class="rt-label">Año modelo actual</div><div class="rt-val">2026 (T)</div></div>
                                <div class="col-md-4"><div class="rt-label">Número de motor</div><div class="rt-val rt-mono">[No. MOTOR]</div></div>
                                <div class="col-md-4"><div class="rt-label">VIN de origen</div><div class="rt-val rt-mono">[VIN FABRICANTE]</div></div>
                                <div class="col-md-4"><div class="rt-label">Color</div><div class="rt-val">Blanco</div></div>
                                <div class="col-md-4"><div class="rt-label">Almacén</div><div class="rt-val">PL01-ALM-PT</div></div>
                                <div class="col-md-4"><div class="rt-label">Generado</div><div class="rt-val">14-ene-2026</div></div>
                                <div class="col-md-4"><div class="rt-label">Retatuados previos</div><div class="rt-val">1</div></div>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header d-flex align-items-center">
                            <h5 class="card-title mb-0 flex-grow-1">Cadena de VINs de esta unidad</h5>
                            <a href="<?= base_url(); ?>/inv_retatuado_vin/cadena" class="fs-13">Ver detalle completo</a>
                        </div>
                        <div class="card-body">
                            <div class="d-flex flex-wrap align-items-center gap-3">
                                <div class="rt-chain-item is-old">
                                    <div class="rt-label">2025 · Sustituido</div>
                                    <div class="rt-mono fw-bold fs-15 mt-1">3LD12B2J0SA004812</div>
                                    <div class="rt-label mt-1">Retatuado 14-ene-2026</div>
                                </div>
                                <i class="ri-arrow-right-line fs-20 text-muted"></i>
                                <div class="rt-chain-item is-current">
                                    <div class="rt-label text-primary fw-semibold">2026 · Actual</div>
                                    <div class="rt-mono fw-bold fs-15 mt-1">3LD12B2J7TA001536</div>
                                    <div class="rt-label mt-1">Se va a sustituir</div>
                                </div>
                                <i class="ri-arrow-right-line fs-20 text-success"></i>
                                <div class="rt-chain-item is-new">
                                    <div class="rt-label text-success fw-semibold">2027 · Nuevo</div>
                                    <div class="rt-mono fw-bold fs-15 mt-1 text-success">3LD12B2J6VA000218</div>
                                    <div class="rt-label mt-1">Vista previa</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title mb-0">Datos del retatuado</h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="rtAnio">Año modelo nuevo</label>
                                    <select class="form-select" id="rtAnio">
                                        <option>2027 (V)</option>
                                        <option>2028 (W)</option>
                                    </select>
                                    <small class="text-muted">Debe ser mayor al año actual (2026)</small>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="rtVinBase">VIN base del nuevo año</label>
                                    <input type="text" class="form-control bg-light" id="rtVinBase" value="3LD12B2J-VA · Aumark S5-E6-MT" readonly>
                                    <small class="text-success"><i class="ri-check-line align-bottom"></i> Encontrado en Captura glosario VIN</small>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="rtMotivo">Motivo</label>
                                    <select class="form-select" id="rtMotivo">
                                        <option>Cambio de año modelo (unidad no vendida)</option>
                                        <option>Corrección de VIN</option>
                                        <option>Otro</option>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="rtObs">Observaciones</label>
                                    <textarea class="form-control" id="rtObs" rows="3" placeholder="Opcional"></textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- Columna derecha -->
                <div class="col-xl-4">

                    <div class="card">
                        <div class="card-header"><h5 class="card-title mb-0">VIN nuevo</h5></div>
                        <div class="card-body">
                            <div class="rt-vin-grid mb-3">
                                <span class="wmi">3</span><span class="wmi">L</span><span class="wmi">D</span>
                                <span class="vds">1</span><span class="vds">2</span><span class="vds">B</span><span class="vds">2</span><span class="vds">J</span>
                                <span class="chk">6</span><span class="anio">V</span><span class="planta">A</span>
                                <span>0</span><span>0</span><span>0</span><span>2</span><span>1</span><span>8</span>
                            </div>
                            <ul class="list-unstyled mb-0 fs-13">
                                <li class="d-flex justify-content-between py-1"><span class="text-muted">Posiciones 1–8</span><span class="fw-semibold">Mismo VIN base</span></li>
                                <li class="d-flex justify-content-between py-1"><span class="text-muted">Posición 10 (año)</span><span class="fw-semibold">T → V (2027)</span></li>
                                <li class="d-flex justify-content-between py-1"><span class="text-muted">Consecutivo 2027</span><span class="fw-semibold">Siguiente: 000218</span></li>
                                <li class="d-flex justify-content-between py-1"><span class="text-muted">Verificador</span><span class="fw-semibold">Calculado: 6</span></li>
                            </ul>
                            <hr>
                            <div class="fw-semibold fs-13 mb-2">Pasa al VIN nuevo</div>
                            <ul class="list-unstyled mb-0 fs-13">
                                <li class="py-1"><i class="ri-check-line text-success align-bottom me-1"></i> Número de motor, VIN de origen y color</li>
                                <li class="py-1"><i class="ri-check-line text-success align-bottom me-1"></i> Almacén PL01-ALM-PT (sin movimiento de existencia)</li>
                                <li class="py-1"><i class="ri-checkbox-blank-circle-line text-muted align-bottom me-1"></i> El VIN 2026 queda como Sustituido</li>
                            </ul>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header"><h5 class="card-title mb-0">Validaciones</h5></div>
                        <div class="card-body">
                            <ul class="list-unstyled mb-0 fs-13">
                                <li class="py-1"><i class="ri-checkbox-circle-fill text-success align-bottom me-1"></i> No está facturado</li>
                                <li class="py-1"><i class="ri-checkbox-circle-fill text-success align-bottom me-1"></i> Sin traslado abierto</li>
                                <li class="py-1"><i class="ri-checkbox-circle-fill text-success align-bottom me-1"></i> Llaves en resguardo</li>
                                <li class="py-1"><i class="ri-checkbox-circle-fill text-success align-bottom me-1"></i> Es el último VIN de su cadena</li>
                                <li class="py-1"><i class="ri-checkbox-circle-fill text-success align-bottom me-1"></i> Existe VIN base 2027 del modelo</li>
                            </ul>
                        </div>
                    </div>

                    <div class="d-grid gap-2">
                        <button type="button" class="btn btn-success btn-lg"><i class="ri-refresh-line align-bottom me-1"></i> Aplicar retatuado</button>
                        <button type="button" class="btn btn-light">Cancelar</button>
                        <p class="text-muted fs-12 text-center mb-0">Se puede revertir mientras el VIN nuevo no se facture ni se traslade</p>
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
