<?php
headerAdmin($data);
?>

<div class="main-content">
    <div class="page-content">
        <div class="container-fluid">
            <style>
                .text-danger-asterisk {
                    color: #ef4444;
                    /* Rojo vibrante */
                    font-weight: bold;
                    margin-left: 2px;
                    +
                }

                .banco-suggestion-item {
                    padding: 8px 12px;
                    cursor: pointer;
                    border-radius: 4px;
                    transition: background 0.2s;
                }

                .banco-suggestion-item:hover {
                    background: #f8f9fa;
                }

                .banco-suggestion-item.nuevo {
                    color: #0ab39c;
                    font-weight: 500;
                }

                .custom-timeline-container {
                    position: relative;
                    width: 100%;
                    margin: 0 auto;
                }

                .custom-timeline-list {
                    display: flex;
                    justify-content: space-between;
                    list-style: none;
                    padding: 0;
                    position: relative;
                }

                /* La línea gris de fondo */
                .custom-timeline-list::before {
                    content: "";
                    position: absolute;
                    top: 20px;
                    /* Centrado con el icono */
                    left: 10%;
                    right: 10%;
                    height: 4px;
                    background: #eff2f7;
                    z-index: 0;
                }

                .timeline-item {
                    position: relative;
                    z-index: 1;
                    width: 25%;
                    text-align: center;
                    display: flex;
                    flex-direction: column;
                    align-items: center;
                }

                .timeline-icon {
                    width: 40px;
                    height: 40px;
                    border-radius: 50%;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    margin-bottom: 15px;
                    border: 4px solid #fff;
                    /* Esto hace que la línea no atraviese el icono */
                    box-shadow: 0 3px 6px rgba(0, 0, 0, 0.1);
                }

                /* La card amarilla que tienes en tu diseño */
                .active-card {
                    background: #fff9e6;
                    border: 1px solid #ffeeba;
                    padding: 10px;
                    border-radius: 8px;
                    min-width: 150px;
                }

                /* Color de la línea para pasos completados */
                .timeline-item.completed+.timeline-item::after {
                    content: "";
                    position: absolute;
                    top: 20px;
                    left: -50%;
                    width: 100%;
                    height: 4px;
                    background: #0ab39c;
                    /* Verde éxito de Velzon */
                    z-index: -1;
                }
            </style>
            <section id="view-create-proveedor">
                <!-- Main Banner -->
                <div class="row align-items-center mb-4 text-start">
                    <div class="col-12">
                        <div class="page-title-box d-sm-flex align-items-center justify-content-between shadow-sm rounded px-3 py-2">
                            <div class="page-title-right">
                                <ol class="breadcrumb m-0">
                                    <li class="breadcrumb-item"><a href="<?= base_url(); ?>/dashboard">Dashboard</a></li>
                                    <li class="breadcrumb-item"><a href="<?= base_url(); ?>/prv_proveedores">Proveedores</a></li>
                                    <li class="breadcrumb-item active">Gestión de Registro</li>
                                </ol>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="row mb-3 text-start">
                    <div class="col-12">
                        <div class="d-flex align-items-center">
                            <div class="avatar-md me-3">
                                <span id="page-icon-container" class="avatar-title bg-primary text-white rounded-circle fs-3 shadow-lg">
                                    <i id="page-icon" class="ri-add-line"></i>
                                </span>
                            </div>
                            <div>
                                <h4 id="page-title" class="mb-1 fw-bold ls-05">Nuevo Proveedor</h4>
                                <p id="page-description" class="text-muted mb-0 fs-13">Complete la información para dar de alta un nuevo socio.</p>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- End Main Banner -->

                <!-- Tabs Section -->
                <ul class="nav nav-tabs-custom nav-success mb-4" role="tablist">
                    <li class="nav-item">
                        <a class="nav-link active" data-bs-toggle="tab" href="#tab-datos-generales" role="tab">
                            <i class="ri-building-line me-1"></i> Perfil del Proveedor
                        </a>
                    </li>
                    <li class="nav-item edit-only-tab d-none">
                        <a class="nav-link" data-bs-toggle="tab" href="#tab-expediente" role="tab">
                            <i class="ri-folder-open-line me-1"></i> Expediente Digital
                        </a>
                    </li>
                    <li class="nav-item edit-only-tab d-none">
                        <a class="nav-link" data-bs-toggle="tab" href="#tab-banking" role="tab">
                            <i class="ri-folder-open-line me-1"></i> Datos Bancarios
                        </a>
                    </li>
                    <li class="nav-item edit-only-tab d-none">
                        <a class="nav-link" data-bs-toggle="tab" href="#tab-onboarding" role="tab">
                            <i class="ri-shield-check-line me-1"></i> Onboarding & Auditoría
                        </a>
                    </li>
                </ul>
                <!-- End Tabs Section -->
                <!-- Tabs Content Section -->
                <div class="tab-content">
                    <!-- Master Data -->
                    <section class="tab-pane active" id="tab-datos-generales" role="tabpanel">
                        <form id="formProveedor" autocomplete="off" data-sin-select-buscador>
                            <div class="row">
                                <div class="col-lg-8">

                                    <div class="card border-0 shadow-lg mb-4" style="border-radius: 10px; border-top: 4px solid #405189;">
                                        <div class="card-body p-4 text-start">
                                            <h5 class="card-title mb-4 text-uppercase fw-bold text-muted fs-12 ls-1">
                                                <i class="ri-id-card-line text-primary me-1 fs-14 align-middle"></i> Datos Maestros
                                            </h5>
                                            <div class="row g-3">
                                                <!-- <div class="col-md-4">
                                                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">ID Empresa <span class="text-danger-asterisk">*</span></label>
                                                    <div class="input-group border rounded-3 overflow-hidden shadow-none">
                                                        <span class="input-group-text border-0 text-muted fw-bold"><i class="ri-building-line"></i></span>
                                                        <input type="text" name="id_empresa" class="form-control border-0">
                                                    </div>
                                                </div> -->
                                                <div class="col-md-6">
                                                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">RFC <span class="text-danger-asterisk">*</span></label>
                                                    <div class="input-group border rounded-3 overflow-hidden shadow-none">
                                                        <span class="input-group-text border-0 text-muted fw-bold"><i class="ri-barcode-box-line"></i></span>
                                                        <input type="text" name="rfc" class="form-control border-0" maxlength="13" placeholder="ABCD123456EFG" style="text-transform: uppercase;">
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">Origen <span class="text-danger-asterisk">*</span></label>
                                                    <div class="input-group border rounded-3 overflow-hidden shadow-none">
                                                        <span class="input-group-text border-0 text-muted fw-bold"><i class="ri-earth-line"></i></span>
                                                        <select name="origen" class="form-select border-0">
                                                            <option value="Nacional">Nacional</option>
                                                            <option value="Extranjero">Extranjero</option>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div class="col-12">
                                                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">Razón Social <span class="text-danger-asterisk">*</span></label>
                                                    <input type="text" name="razon_social" class="form-control form-control-lg bg-light border-0 fw-bold">
                                                </div>
                                                <div class="col-md-12">
                                                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">Nombre Comercial <span class="text-danger-asterisk">*</span></label>
                                                    <div class="input-group rounded-3 overflow-hidden shadow-none">
                                                        <span class="input-group-text border-0 text-muted fw-bold"><i class="ri-store-2-line"></i></span>
                                                        <input type="text" name="nombre_comercial" class="form-control border-top-0 border-start-0 border-end-0 rounded-0 ps-0">
                                                    </div>
                                                </div>
                                                <div class="col-md-6" id="row-tipo_persona">
                                                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">Tipo de Persona <span class="text-danger-asterisk">*</span></label>
                                                    <select name="id_tipo_persona" id="id_tipo_persona" class="form-select border-dashed">
                                                        <option>Selecciona una opción...</option>
                                                    </select>
                                                </div>
                                                <div class="col-md-6" id="row-regimen_fiscal">
                                                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">Régimen Fiscal <span class="text-danger-asterisk">*</span></label>
                                                    <select name="id_regimen_fiscal" id="id_regimen_fiscal" class="form-select border-dashed" >
                                                        <option>Selecciona una opción...</option>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="card border-0 shadow-lg mb-4" style="border-radius: 10px;" id="card-direccion">
                                        <div class="card-body p-4 text-start">
                                            <h5 class="card-title mb-4 text-uppercase fw-bold text-muted fs-12 ls-1">
                                                <i class="ri-map-pin-2-line text-info me-1 fs-14 align-middle"></i> Ubicación y Domicilio
                                            </h5>
                                            <div class="row g-3">
                                                <div class="col-md-4">
                                                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">Tipo Dirección <span class="text-danger-asterisk">*</span></label>
                                                    <select name="tipo" class="form-select">
                                                        <option value="Fiscal">Fiscal</option>
                                                        <option value="Bodega">Bodega</option>
                                                    </select>
                                                </div>
                                                <div class="col-md-4">
                                                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">Código Postal <span class="text-danger-asterisk">*</span></label>
                                                    <div class="input-group border border-info rounded">
                                                        <span class="input-group-text border-0"><i class="ri-map-pin-user-line text-info"></i></span>
                                                        <input type="text" name="cp" id="cp" class="form-control border-0 fw-bold fs-15 text-info" placeholder="00000" maxlength="5">
                                                    </div>
                                                </div>
                                                <div class="col-md-4">
                                                    <label class="form-label text-uppercase fs-11 fw-semibold text-muted d-block">¿Es Principal?</label>
                                                    <div class="btn-group w-100">
                                                        <input type="radio" class="btn-check" name="es_principal" id="principal_si" value="1">
                                                        <label class="btn btn-outline-light w-100 border fs-12" for="principal_si">SÍ</label>
                                                        <input type="radio" class="btn-check" name="es_principal" id="principal_no" value="0">
                                                        <label class="btn btn-outline-light w-100 border fs-12" for="principal_no">NO</label>
                                                    </div>
                                                </div>
                                                <div class="col-md-8">
                                                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">Calle <span class="text-danger-asterisk">*</span></label>
                                                    <input type="text" name="calle" class="form-control" placeholder="Nombre de la vialidad">
                                                </div>
                                                <div class="col-md-2">
                                                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">Ext <span class="text-danger-asterisk">*</span></label>
                                                    <input type="text" name="num_ext" class="form-control" placeholder="SN">
                                                </div>
                                                <div class="col-md-2">
                                                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">Int</label>
                                                    <input type="text" name="num_int" class="form-control" placeholder="N/A">
                                                </div>
                                                <div class="col-md-12">
                                                    <div class="p-3 bg-light-subtle rounded-3 border border-light">
                                                        <div class="row g-3">
                                                            <div class="col-md-6">
                                                                <label class="form-label text-uppercase fs-11 fw-bold text-muted">Colonia <span class="text-danger-asterisk">*</span></label>
                                                                <select name="colonia" id="colonia" class="form-select border-dashed">
                                                                    <option value="">Selecciona una opción...</option>
                                                                </select>
                                                                <input type="text" name="colonia_manual" id="colonia_manual" class="form-control mt-2 d-none" placeholder="Ingrese la colonia manualmente">
                                                            </div>
                                                            <div class="col-md-6">
                                                                <label class="form-label text-uppercase fs-11 fw-bold text-muted">Municipio</label>
                                                                <input type="text" name="municipio" id="municipio" class="form-control form-control-plaintext" readonly>
                                                            </div>
                                                            <div class="col-md-6">
                                                                <label class="form-label text-uppercase fs-11 fw-bold text-muted">Estado</label>
                                                                <input type="text" name="estado" id="estado" class="form-control form-control-plaintext" readonly>
                                                            </div>
                                                            <div class="col-md-6">
                                                                <label class="form-label text-uppercase fs-11 fw-bold text-muted">Ciudad</label>
                                                                <input type="text" name="ciudad" id="ciudad" class="form-control form-control-plaintext" readonly>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="card border-0 shadow-lg mb-4" style="border-radius: 10px;">
                                        <div class="card-body p-4 text-start">
                                            <h5 class="card-title mb-4 text-uppercase fw-bold text-muted fs-12 ls-1">
                                                <i class="ri-contacts-line text-warning me-1 fs-14 align-middle"></i> Contacto de Enlace
                                            </h5>
                                            <div class="row g-3">
                                                <div class="col-md-6">
                                                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">Nombre Completo <span class="text-danger-asterisk">*</span></label>
                                                    <div class="input-group border rounded-3 overflow-hidden shadow-none">
                                                        <span class="input-group-text border-0 text-muted fw-bold"><i class="ri-user-3-line"></i></span>
                                                        <input type="text" name="nombre" class="form-control border-0 fs-16">
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label text-uppercase fs-11 fw-bold text-muted fw-bold">Puesto <span class="text-danger-asterisk">*</span></label>
                                                    <div class="input-group border rounded-3 overflow-hidden shadow-none">
                                                        <input type="text" name="puesto" class="form-control border-0 fs-16">
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">Email <span class="text-danger-asterisk">*</span></label>
                                                    <div class="input-group border rounded-3 overflow-hidden shadow-none">
                                                        <span class="input-group-text border-0 text-muted fw-bold"><i class="ri-mail-line"></i></span>
                                                        <input type="email" name="email" class="form-control border-0 fs-16" placeholder="ejemplo@correo.com">
                                                    </div>
                                                </div>
                                                <div class="col-md-4">
                                                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">Teléfono <span class="text-danger-asterisk">*</span></label>
                                                    <div class="input-group border rounded-3 overflow-hidden shadow-none">
                                                        <span class="input-group-text border-0 text-muted fw-bold"><i class="ri-phone-line"></i></span>
                                                        <input type="text" name="telefono" id="telefono" class="form-control border-0 fs-16" placeholder="(00) 0000-0000">
                                                    </div>
                                                </div>
                                                <div class="col-md-2">
                                                    <label class="form-label text-uppercase fs-11 fw-semibold text-muted d-block">¿Notificar Compras?</label>
                                                    <div class="btn-group w-100">
                                                        <input type="radio" class="btn-check" name="notificar_compras" id="notificar_si" value="1">
                                                        <label class="btn btn-outline-light w-100 border fs-12" for="notificar_si">SÍ</label>
                                                        <input type="radio" class="btn-check" name="notificar_compras" id="notificar_no" value="0">
                                                        <label class="btn btn-outline-light w-100 border fs-12" for="notificar_no">NO</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="card border-0 shadow-lg mb-4" style="border-radius: 10px;">
                                        <div class="card-body p-4 text-start">
                                            <div class="d-grid gap-2">
                                                <button type="submit" class="btn btn-primary btn-lg shadow-sm">
                                                    <i class="ri-save-3-line align-middle me-1"></i> Guardar Registro
                                                </button>
                                                <a href="<?= base_url(); ?>/prv_proveedor" class="btn btn-soft-dark">Volver</a>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="card border-0 shadow-lg mb-4" style="border-radius: 10px; border-top: 4px solid #0ab39c;">
                                        <div class="card-body p-4 text-start">
                                            <h5 class="card-title mb-4 text-uppercase fw-bold text-muted fs-12 ls-1">
                                                <i class="ri-building-4-line text-success me-1 fs-14 align-middle"></i> Asignación de Plantas
                                            </h5>

                                            <div class="mb-3" id="plantas-container">
                                                <div class="alert alert-info fs-12 mb-3">
                                                    <i class="ri-information-line me-1"></i>
                                                    Seleccione las plantas donde operará este proveedor.
                                                    Marque una como <strong>PRINCIPAL</strong> usando el radio button.
                                                </div>

                                                <div id="plantas-list" style="max-height: 300px; overflow-y: auto; padding-right: 10px;">
                                                    <!-- Plantas cargadas dinámicamente -->
                                                </div>
                                            </div>

                                            <div id="plantas-error" class="text-danger fs-11 d-none">
                                                <i class="ri-error-warning-line"></i> Debe seleccionar al menos una planta
                                            </div>
                                        </div>
                                    </div>
                                    <div class="card border-0 shadow-lg mb-4" style="border-radius: 10px; border-top: 4px solid #0ab39c;">
                                        <div class="card-body p-4 text-start">
                                            <h5 class="card-title mb-4 text-uppercase fw-bold text-muted fs-12 ls-1">
                                                <i class="ri-bank-card-2-line text-success me-1 fs-14 align-middle"></i> Finanzas
                                            </h5>

                                            <div class="mb-3">
                                                <label class="form-label text-uppercase fs-11 fw-bold text-muted">Cuenta Contable <span class="text-danger-asterisk">*</span></label>
                                                <div class="input-group border rounded-3 overflow-hidden shadow-none">
                                                    <span class="input-group-text border-0 text-muted fw-bold"><i class="ri-git-repository-line"></i></span>
                                                    <input name="cuenta_contable" class="form-control border-0 fs-16" />
                                                </div>
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label text-uppercase fs-11 fw-semibold text-muted">IVA</label>
                                                <div class="p-3 bg-light rounded-3 position-relative">
                                                    <div class="d-flex justify-content-between mb-2">
                                                        <span class="badge border shadow-sm px-3 py-2 fs-14" id="iva-label">
                                                            <?= ($isEdit ?? false) ? ($p['tasa_iva_default'] ?? '16.00') : '16.00' ?>%
                                                        </span>
                                                        <span class="text-muted fs-11 align-self-center">Desliza para ajustar</span>
                                                    </div>
                                                    <input type="range" name="tasa_iva_default" class="form-range custom-range"
                                                        min="0" max="16" step="1"
                                                        oninput="document.getElementById('iva-label').innerText = this.value + '.00%'">
                                                    <div class="d-flex justify-content-between mt-1 px-1">
                                                        <span class="fs-10 text-muted">0%</span>
                                                        <span class="fs-10 text-muted">8%</span>
                                                        <span class="fs-10 text-muted">16%</span>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label text-uppercase fs-11 fw-semibold text-muted">Crédito Autorizado</label>
                                                <div class="input-group border rounded-3 overflow-hidden shadow-none">
                                                    <span class="input-group-text border-0 text-muted fw-bold"></span>
                                                    <input type="text" step="1" name="limite_credito" placeholder="$0.00" class="form-control border-0 text-end fw-bold fs-16">
                                                </div>
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label text-uppercase fs-11 fw-semibold text-muted">Moneda</label>
                                                <div class="d-flex gap-2">
                                                    <div class="flex-grow-1">
                                                        <input type="radio" class="btn-check" name="id_moneda_defecto" id="mxn" value="MXN">
                                                        <label class="btn btn-outline-light w-100 border fs-12" for="mxn">MXN</label>
                                                    </div>
                                                    <div class="flex-grow-1">
                                                        <input type="radio" class="btn-check" name="id_moneda_defecto" id="usd" value="USD">
                                                        <label class="btn btn-outline-light w-100 border fs-12" for="usd">USD</label>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="mb-0">
                                                <label class="form-label text-uppercase fs-11 fw-semibold text-muted">Condiciones de pago</label>
                                                <select name="id_condicion_pago" class="form-select border-light-subtle bg-light-subtle">
                                                </select>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="card bg-primary border-0 shadow-lg rounded-3">
                                        <div class="card-body">
                                            <div class="d-flex align-items-center">
                                                <div class="flex-grow-1 text-start">
                                                    <h5 class="card-title text-white fs-14 fw-bold mb-1">¿Necesitas ayuda?</h5>
                                                    <p class="text-white-50 fs-12 mb-0">Contacta a soporte si el CP no devuelve colonias.</p>
                                                </div>
                                                <div class="flex-shrink-0">
                                                    <i class="ri-customer-service-2-line text-white-50 fs-24"></i>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="card border-0 shadow-lg" style="background-color: #e1ebfd;">
                                        <div class="card-body p-3">
                                            <div class="d-flex">
                                                <div class="flex-shrink-0">
                                                    <i class="ri-information-fill text-primary fs-20"></i>
                                                </div>
                                                <div class="flex-grow-1 ms-2">
                                                    <p class="mb-0 fs-12 text-primary-emphasis fw-medium">
                                                        Los campos marcados con <span class="text-danger">*</span> son obligatorios para timbrado CFDI 4.0.
                                                    </p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                </div>
                            </div>
                        </form>
                    </section>
                    <!-- End Master Data -->
                    <!-- File Section -->
                    <section class="tab-pane mt-4 edit-only-tab d-none" id="tab-expediente" role="tabpanel">
                        <div class="row">
                            <div class="col-12 mb-4">
                                <div class="card bg-light-subtle shadow-none border">
                                    <div class="card-body">
                                        <div class="d-flex align-items-center">
                                            <div class="flex-grow-1">
                                                <h5 class="fs-14 mb-1">Progreso de Documentación</h5>
                                                <p class="text-muted mb-0">Completa los documentos obligatorios para avanzar al siguiente nivel.</p>
                                            </div>
                                            <div class="flex-shrink-0">
                                                <h4 id="global-progress-text" class="text-success mb-0">0%</h4>
                                            </div>
                                        </div>
                                        <div class="progress animated-progress progress-sm mt-3">
                                            <div id="global-progress-bar" class="progress-bar bg-success" role="progressbar" style="width: 0%" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div id="document-cards-container" class="row w-100 m-0">
                            </div>
                        </div>
                    </section>
                    <!-- End File Section -->
                    <!-- Banking Data Section -->
                    <section class="tab-pane mt-4 edit-only-tab d-none" id="tab-banking" role="tabpanel">
                        <form id="formDatosBancarios" autocomplete="off">
                            <div class="row">
                                <div class="col-lg-8">
                                    <!-- Formulario de Alta de Cuenta -->
                                    <div class="card border-0 shadow-lg mb-4" style="border-radius: 10px; border-top: 4px solid #0ab39c;">
                                        <div class="card-body p-4 text-start">
                                            <h5 class="card-title mb-4 text-uppercase fw-bold text-muted fs-12 ls-1">
                                                <i class="ri-bank-card-line text-success me-1 fs-14 align-middle"></i> Nueva Cuenta Bancaria
                                            </h5>
                                            <div class="row g-3">
                                                <!-- Banco -->
                                                <div class="col-md-8">
                                                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">Institución Bancaria <span class="text-danger-asterisk">*</span></label>
                                                    <div class="input-group" style="position: relative;">
                                                        <input type="text"
                                                               id="banco_autocomplete"
                                                               class="form-control border-dashed"
                                                               placeholder="Buscar o agregar banco..."
                                                               autocomplete="off">
                                                        <input type="hidden" name="id_banco" id="id_banco" value="">
                                                        <input type="hidden" name="id_cuenta_bancaria" id="id_cuenta_bancaria" value="">
                                                        <button type="button"
                                                                class="btn btn-outline-info"
                                                                id="btn-agregar-banco-rapido"
                                                                title="Agregar banco nuevo"
                                                                style="display: none;">
                                                            <i class="ri-add-line"></i>
                                                        </button>
                                                        <!-- Lista de sugerencias -->
                                                        <div id="banco-suggestions" class="dropdown-menu w-100 d-none p-2 shadow" style="position: absolute; top: 100%; left: 0; z-index: 1000; max-height: 200px; overflow-y: auto; background: white; border: 1px solid #dee2e6; border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.1);">
                                                            <!-- Sugerencias vía JS -->
                                                        </div>
                                                    </div>
                                                    <small class="text-muted fs-11 mt-1">Escribe para buscar del catálogo o agrega uno nuevo</small>
                                                </div>
                                                <!-- Moneda -->
                                                <div class="col-md-4">
                                                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">Moneda <span class="text-danger-asterisk">*</span></label>
                                                    <select name="id_moneda_banco" id="id_moneda_banco" class="form-select border-dashed bg-light">
                                                        <option value="MXN" selected>MXN - Peso Mexicano</option>
                                                        <option value="USD">USD - Dólar</option>
                                                        <option value="EUR">EUR - Euro</option>
                                                    </select>
                                                </div>
                                                <!-- Dirección -->
                                                <div class="col-md-12 mb-3">
                                                    <label class="form-label text-uppercase fs-10 fw-bold text-muted mb-1">Dirección <span class="text-danger">*</span></label>
                                                    <div class="input-group">
                                                        <span class="input-group-text bg-light border-0 text-muted"><i class="ri-map-pin-line"></i></span>
                                                        <input type="text" name="direccion" id="direccion_banco" class="form-control bg-light-subtle border-0" placeholder="Ej. Av. Principal 123, Colonia Centro" required>
                                                    </div>
                                                </div>
                                                <!-- CLABE -->
                                                <div class="col-md-12">
                                                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">CLABE Interbancaria (Nacional) <span class="text-danger-asterisk">*</span></label>
                                                    <div class="input-group border rounded-3 overflow-hidden shadow-none">
                                                        <span class="input-group-text border-0 text-muted fw-bold"><i class="ri-numbers-line"></i></span>
                                                        <input type="text" id="clabe" name="clabe" class="form-control border-0 fs-16 fw-medium" maxlength="18" placeholder="18 dígitos">
                                                    </div>
                                                </div>
                                                <!-- Cuenta -->
                                                <div class="col-md-6">
                                                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">Número de Cuenta</label>
                                                    <div class="input-group border rounded-3 overflow-hidden shadow-none">
                                                        <span class="input-group-text border-0 text-muted fw-bold"><i class="ri-bank-line"></i></span>
                                                        <input type="text" id="cuenta" name="cuenta" class="form-control border-0 fs-15" maxlength="20" placeholder="Ej. 0123456789">
                                                    </div>
                                                </div>
                                                <!-- Es Principal -->
                                                <div class="col-md-6">
                                                    <label class="form-label text-uppercase fs-11 fw-semibold text-muted d-block">¿Es Cuenta Principal?</label>
                                                    <div class="btn-group w-100">
                                                        <input type="radio" class="btn-check" name="banco_es_principal" id="banco_principal_si" value="1">
                                                        <label class="btn btn-outline-light w-100 border fs-12" for="banco_principal_si">SÍ</label>
                                                        <input type="radio" class="btn-check" name="banco_es_principal" id="banco_principal_no" value="0" checked>
                                                        <label class="btn btn-outline-light w-100 border fs-12" for="banco_principal_no">NO</label>
                                                    </div>
                                                </div>
                                                <!-- CARÁTULA -->
                                                <div class="col-12 mb-3">
                                                    <label class="form-label text-uppercase fs-10 fw-bold text-muted mb-1">Carátula Bancaria (PDF) <span class="text-danger">*</span></label>
                                                    <div class="input-group">
                                                        <span class="input-group-text bg-light border-0 text-muted"><i class="ri-file-pdf-line"></i></span>
                                                        <!-- Campo name="caratula_pdf" que espera tu StoreBankAccountRequest -->
                                                        <input type="file" name="caratula_pdf" class="form-control bg-light-subtle border-0" accept=".pdf" required>
                                                    </div>
                                                    <small class="text-muted fs-11 mt-1 d-block">Obligatorio para que Finanzas L2 realice el cotejo y la auditoría antifraude.</small>
                                                </div>
                                                <!-- Divisor: Transferencias Internacionales -->
                                                <div class="col-12 mt-4">
                                                    <div class="d-flex align-items-center mb-2">
                                                        <div class="flex-grow-1 border-top border-dashed"></div>
                                                        <div class="px-3 fs-11 text-muted text-uppercase fw-bold"><i class="ri-earth-line me-1 text-info"></i> Transferencias Internacionales</div>
                                                        <div class="flex-grow-1 border-top border-dashed"></div>
                                                    </div>
                                                </div>
                                                <!-- SWIFT/BIC -->
                                                <div class="col-md-6">
                                                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">SWIFT / BIC</label>
                                                    <div class="input-group border rounded-3 overflow-hidden shadow-none">
                                                        <span class="input-group-text border-0 text-muted fw-bold"><i class="ri-global-line"></i></span>
                                                        <input type="text" id="swift_bic" name="swift_bic" class="form-control border-0 fs-15" maxlength="15" placeholder="Código SWIFT">
                                                    </div>
                                                </div>
                                                <!-- IBAN -->
                                                <div class="col-md-6">
                                                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">IBAN</label>
                                                    <div class="input-group border rounded-3 overflow-hidden shadow-none">
                                                        <span class="input-group-text border-0 text-muted fw-bold"><i class="ri-money-euro-circle-line"></i></span>
                                                        <input type="text" id="iban" name="iban" class="form-control border-0 fs-15" maxlength="34" placeholder="Código IBAN">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <!-- Lista de Cuentas Registradas -->
                                    <div class="card border-0 shadow-sm mt-4">
                                        <div class="card-header bg-transparent border-bottom border-light pt-3 pb-2">
                                            <h5 class="card-title mb-0 text-uppercase fw-bold text-muted fs-12 ls-1">
                                                <i class="ri-list-check text-primary me-1 fs-14 align-middle"></i> Cuentas Registradas
                                            </h5>
                                        </div>
                                        <div class="card-body p-0">
                                            <div class="table-responsive">
                                                <table class="table table-hover align-middle mb-0">
                                                    <thead class="table-light text-muted fs-11 text-uppercase">
                                                        <tr>
                                                            <th>Banco</th>
                                                            <th>CLABE / Cuenta</th>
                                                            <th>Moneda</th>
                                                            <th>Estatus</th>
                                                            <th class="text-end">Acciones</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody id="lista-cuentas-bancarias">
                                                        <!-- Placeholder state -->
                                                        <tr>
                                                            <td colspan="5" class="text-center py-5 text-muted">
                                                                <i class="ri-bank-card-line fs-24 d-block mb-2 text-light"></i>
                                                                Aún no hay cuentas bancarias registradas.
                                                            </td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <!-- Botón de Acción -->
                                    <div class="card border-0 shadow-lg mb-4" style="border-radius: 10px;">
                                        <div class="card-body p-4 text-start">
                                            <div class="d-grid gap-2">
                                                <button type="button" id="btnGuardarCuenta" class="btn btn-success btn-lg shadow-sm">
                                                    <i class="ri-add-line align-middle me-1"></i> Agregar Cuenta
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    <!-- Tarjeta de Seguridad y Compliance -->
                                    <div class="card border-0 shadow-lg mb-4" style="border-radius: 10px; border-top: 4px solid #f06548;">
                                        <div class="card-body p-4">
                                            <div class="d-flex align-items-center mb-3">
                                                <div class="flex-shrink-0">
                                                    <i class="ri-shield-keyhole-line text-danger fs-24"></i>
                                                </div>
                                                <div class="flex-grow-1 ms-3">
                                                    <h5 class="card-title text-uppercase fw-bold text-danger mb-0 fs-12 ls-1">Aprobación Requerida</h5>
                                                </div>
                                            </div>
                                            <p class="text-muted fs-12 mb-0">
                                                Por seguridad contra fraude, toda nueva cuenta bancaria pasará a estatus <span class="badge bg-warning text-white">PENDIENTE</span>.
                                                Finanzas (Nivel 2) deberá cruzar esta información con la Carátula Bancaria del Expediente antes de autorizar pagos.
                                            </p>
                                        </div>
                                    </div>
                                    <!-- Tooltip Card -->
                                    <div class="card border-0 shadow-sm" style="background-color: #e1ebfd;">
                                        <div class="card-body p-3">
                                            <div class="d-flex">
                                                <div class="flex-shrink-0">
                                                    <i class="ri-information-fill text-primary fs-20"></i>
                                                </div>
                                                <div class="flex-grow-1 ms-2">
                                                    <p class="mb-0 fs-12 text-primary-emphasis fw-medium">
                                                        Para nacionales, la <strong>CLABE (18 dígitos)</strong> es indispensable. <br><br>
                                                        Para extranjeros, requiere <strong>SWIFT/BIC</strong> o <strong>IBAN</strong> según el banco destino.
                                                    </p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                </div>
                            </div>
                        </form>
                    </section>
                    <!-- End Banking Data Section -->
                    <!-- Onboarding Section -->
                    <section class="tab-pane mt-4 edit-only-tab d-none" id="tab-onboarding" role="tabpanel">
                        <div class="row">
                            <div class="col-12">
                                <div class="card shadow-none border mb-0">
                                    <div class="card-body p-5">
                                        <div cl
                                            ass="text-center mb-5">
                                            <div class="avatar-md mx-auto mb-3">
                                                <div class="avatar-title bg-warning-subtle text-warning display-5 rounded-circle shadow">
                                                    <i class="ri-loader-4-line ri-spin"></i>
                                                </div>
                                            </div>
                                            <h4 class="fw-bold">Estatus: En Proceso de Documentación</h4>
                                            <p class="text-muted mb-0 max-w-600 mx-auto">
                                                Por favor, asegúrate de subir todos los documentos obligatorios en la pestaña
                                                <strong>Expediente Digital</strong> para avanzar a la fase de validación.
                                            </p>
                                        </div>
                                        <div class="custom-timeline-container py-4">
                                            <ul class="custom-timeline-list">
                                                <li class="timeline-item completed">
                                                    <div class="timeline-icon bg-success">
                                                        <i class="ri-check-line text-white"></i>
                                                    </div>
                                                    <div class="timeline-content">
                                                        <h6 class="fs-14 fw-bold mb-1">Registro Inicial</h6>
                                                        <span class="badge bg-warning text-white">Esperando Archivos</span>
                                                        <p class="text-muted fs-12 mb-0">06 Mar, 2026</p>
                                                    </div>
                                                </li>

                                                <li class="timeline-item active">
                                                    <div class="timeline-icon bg-warning">
                                                        <i class="ri-folder-open-line text-white"></i>
                                                    </div>
                                                    <div class="timeline-content active-card">
                                                        <h6 class="fs-14 fw-bold mb-1 text-warning">Expediente Digital</h6>
                                                        <span class="badge bg-warning text-white">Esperando Archivos</span>
                                                        <p class="text-muted fs-12 mb-0">07 Mar, 2026</p>
                                                    </div>
                                                </li>
                                                <li class="timeline-item">
                                                    <div class="timeline-icon bg-light">
                                                        <i class="ri-shield-check-line text-muted"></i>
                                                    </div>
                                                    <div class="timeline-content">
                                                        <h6 class="fs-14 fw-bold mb-1 text-muted">Validación</h6>
                                                        <span class="badge bg-warning text-white">Esperando Aprobación</span>
                                                        <p class="text-muted fs-12 mb-0">08 Mar, 2026</p>
                                                    </div>
                                                </li>
                                                <li class="timeline-item">
                                                    <div class="timeline-icon bg-light">
                                                        <i class="ri-bank-card-2-line text-muted"></i>
                                                    </div>
                                                    <div class="timeline-content">
                                                        <h6 class="fs-14 fw-bold mb-1 text-muted">Alta en ERP</h6>
                                                        <span class="badge bg-warning text-white">Esperando Alta</span>
                                                        <p class="text-muted fs-12 mb-0">09 Mar, 2026</p>
                                                    </div>
                                                </li>
                                            </ul>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>
                    <!-- End Onboarding Section -->
                </div>
                <!-- End Tabs Content Section -->
            </section>
        </div>
    </div>
</div>

<!-- Modal para Registrar Nuevo Banco -->
<div class="modal fade" id="modalNuevoBanco" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="ri-bank-line align-middle me-2"></i>
                    Registrar Nuevo Banco
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">Nombre Corto <span class="text-danger-asterisk">*</span></label>
                    <input type="text" id="nuevo_banco_nombre_corto" class="form-control border-dashed" placeholder="Ej: Bank of America">
                    <small class="text-muted fs-11">Nombre corto del banco (3-50 caracteres)</small>
                </div>
                <div class="mb-3">
                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">Razón Social <span class="text-danger-asterisk">*</span></label>
                    <input type="text" id="nuevo_banco_razon_social" class="form-control border-dashed" placeholder="Ej: Bank of America S.A.">
                    <small class="text-muted fs-11">Razón social completa del banco</small>
                </div>
                <div class="mb-3">
                    <label class="form-label text-uppercase fs-11 fw-bold text-muted">Dirección</label>
                    <input type="text" id="nuevo_banco_direccion" class="form-control border-dashed" placeholder="Ej: Av. Reforma 123, CDMX">
                    <small class="text-muted fs-11">Dirección física del banco</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="ri-close-line align-middle me-1"></i> Cancelar
                </button>
                <button type="button" class="btn btn-primary" id="btn-guardar-banco">
                    <i class="ri-save-line align-middle me-1"></i> Guardar Banco
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal para Reactivar Cuenta Bancaria -->
<div class="modal fade" id="modalReactivarCuenta" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-soft-warning">
                <h5 class="modal-title">
                    <i class="ri-refresh-line text-warning align-middle me-2"></i>
                    Reactivar Cuenta Bancaria
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning d-flex align-items-center" role="alert">
                    <i class="ri-information-line fs-20 me-3"></i>
                    <div>
                        Se encontró una cuenta bancaria con esta CLABE que fue dada de baja anteriormente.
                    </div>
                </div>
                
                <h6 class="fw-bold mb-3">Datos del registro original:</h6>
                
                <div class="card bg-light border-0">
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="text-muted fs-11">Banco</label>
                                <div class="fw-medium" id="react-banco">-</div>
                            </div>
                            <div class="col-md-6">
                                <label class="text-muted fs-11">Moneda</label>
                                <div class="fw-medium" id="react-moneda">-</div>
                            </div>
                            <div class="col-md-6">
                                <label class="text-muted fs-11">Cuenta</label>
                                <div class="fw-medium" id="react-cuenta">-</div>
                            </div>
                            <div class="col-md-6">
                                <label class="text-muted fs-11">Fecha de baja</label>
                                <div class="fw-medium text-danger" id="react-fecha-baja">-</div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <p class="text-muted fs-12 mt-3 mb-0">
                    Al reactivar, se recuperará el registro original con su historial. 
                    Podrás modificar campos opcionales (SWIFT, IBAN, PDF) antes de guardar.
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="ri-close-line align-middle me-1"></i> Cancelar
                </button>
                <button type="button" class="btn btn-warning" id="btnConfirmarReactivacion">
                    <i class="ri-refresh-line align-middle me-1"></i> Reactivar
                </button>
            </div>
        </div>
    </div>
</div>
<?php footerAdmin($data); ?>