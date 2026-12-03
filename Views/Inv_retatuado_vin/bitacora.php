<?php headerAdmin($data); ?>
<?php /* MAQUETA: solo interfaz, los datos son de ejemplo. */ ?>

<style>
    .rt-mono { font-family: var(--vz-font-monospace, SFMono-Regular, Menlo, Consolas, monospace); letter-spacing: .04em; }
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
                        <div class="page-title-right d-flex align-items-center gap-2">
                            <button type="button" class="btn btn-sm btn-light"><i class="ri-file-excel-2-line align-bottom me-1"></i> Exportar Excel</button>
                            <a href="<?= base_url(); ?>/inv_retatuado_vin" class="btn btn-sm btn-primary"><i class="ri-add-line align-bottom me-1"></i> Nuevo retatuado</a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-xl-4 col-md-4">
                    <div class="card card-animate"><div class="card-body">
                        <p class="text-uppercase fw-medium text-muted mb-0">Retatuados este mes</p>
                        <h4 class="fs-22 fw-semibold mt-3 mb-0">0</h4>
                    </div></div>
                </div>
                <div class="col-xl-4 col-md-4">
                    <div class="card card-animate"><div class="card-body">
                        <p class="text-uppercase fw-medium text-muted mb-0">Unidades con 2+ retatuados</p>
                        <h4 class="fs-22 fw-semibold mt-3 mb-0">0</h4>
                    </div></div>
                </div>
                <div class="col-xl-4 col-md-4">
                    <div class="card card-animate"><div class="card-body">
                        <p class="text-uppercase fw-medium text-muted mb-0">Cancelados</p>
                        <h4 class="fs-22 fw-semibold mt-3 mb-0">0</h4>
                    </div></div>
                </div>
            </div>

            <div class="card">
                <div class="card-header border-bottom-dashed">
                    <div class="row g-3 align-items-end">
                        <div class="col-lg-4">
                            <label class="form-label fs-12 fw-semibold" for="rtQ">Buscar VIN (cualquiera de la cadena), motor o VIN de origen</label>
                            <div class="search-box">
                                <input type="text" class="form-control" id="rtQ" placeholder="3LD12B2J…">
                                <i class="ri-search-line search-icon"></i>
                            </div>
                        </div>
                        <div class="col-lg-2 col-md-4">
                            <label class="form-label fs-12 fw-semibold" for="rtFM">Modelo</label>
                            <select class="form-select" id="rtFM"><option>Todos</option></select>
                        </div>
                        <div class="col-lg-2 col-md-4">
                            <label class="form-label fs-12 fw-semibold" for="rtFA">Año nuevo</label>
                            <select class="form-select" id="rtFA"><option>Todos</option><option>2026</option><option>2027</option></select>
                        </div>
                        <div class="col-lg-2 col-md-4">
                            <label class="form-label fs-12 fw-semibold" for="rtFE">Estatus</label>
                            <select class="form-select" id="rtFE"><option>Aplicados</option><option>Cancelados</option><option>Todos</option></select>
                        </div>
                        <div class="col-lg-2">
                            <label class="form-label fs-12 fw-semibold" for="rtFF">Fecha</label>
                            <input type="text" class="form-control" id="rtFF" value="01/11/2026 – 30/11/2026">
                        </div>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle table-nowrap mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">Fecha</th>
                                    <th>VIN anterior</th>
                                    <th></th>
                                    <th>VIN nuevo</th>
                                    <th>Modelo</th>
                                    <th>Años</th>
                                    <th>Almacén</th>
                                    <th>Usuario</th>
                                    <th>Estatus</th>
                                    <th class="text-end pe-3">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="ps-3">28-nov-2026</td>
                                    <td class="rt-mono text-muted">3LD12B2J7TA001536</td>
                                    <td><i class="ri-arrow-right-line text-muted"></i></td>
                                    <td class="rt-mono fw-bold">3LD12B2J6VA000218</td>
                                    <td>Aumark S5-E6-MT</td>
                                    <td>2026 → 2027</td>
                                    <td>PL01-ALM-PT</td>
                                    <td>[Usuario]</td>
                                    <td><span class="badge bg-success-subtle text-success">Aplicado</span></td>
                                    <td class="text-end pe-3"><a href="<?= base_url(); ?>/inv_retatuado_vin/cadena" class="btn btn-sm btn-soft-primary"><i class="ri-git-commit-line align-bottom me-1"></i> Ver cadena (3)</a></td>
                                </tr>
                                <tr>
                                    <td class="ps-3">21-nov-2026</td>
                                    <td class="rt-mono text-muted">[VIN 2025]</td>
                                    <td><i class="ri-arrow-right-line text-muted"></i></td>
                                    <td class="rt-mono fw-bold">[VIN 2026]</td>
                                    <td>[Modelo]</td>
                                    <td>2025 → 2026</td>
                                    <td>[Almacén]</td>
                                    <td>[Usuario]</td>
                                    <td><span class="badge bg-success-subtle text-success">Aplicado</span></td>
                                    <td class="text-end pe-3"><a href="<?= base_url(); ?>/inv_retatuado_vin/cadena" class="btn btn-sm btn-soft-primary"><i class="ri-git-commit-line align-bottom me-1"></i> Ver cadena (2)</a></td>
                                </tr>
                                <tr>
                                    <td class="ps-3">12-nov-2026</td>
                                    <td class="rt-mono text-muted">[VIN 2025]</td>
                                    <td><i class="ri-arrow-right-line text-muted"></i></td>
                                    <td class="rt-mono fw-bold text-muted text-decoration-line-through">[VIN 2026]</td>
                                    <td>[Modelo]</td>
                                    <td>2025 → 2026</td>
                                    <td>[Almacén]</td>
                                    <td>[Usuario]</td>
                                    <td><span class="badge bg-danger-subtle text-danger">Cancelado</span></td>
                                    <td class="text-end pe-3"><a href="<?= base_url(); ?>/inv_retatuado_vin/cadena" class="btn btn-sm btn-soft-dark">Ver detalle</a></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-between text-muted fs-13">
                    <span>Mostrando 3 registros de ejemplo</span>
                    <span>Al buscar cualquier VIN de una cadena aparece la cadena completa</span>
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
