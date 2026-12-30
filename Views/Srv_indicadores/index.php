<?php headerAdmin($data); ?>
<link rel="stylesheet" href="<?= base_url(); ?>/Assets/css/modulos/servicios/servicios.css">
<div class="main-content srv-modulo"><div class="page-content"><div class="container-fluid">
    <div class="srv-titulo d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h4>Indicadores</h4>
        <nav aria-label="Ruta"><ol class="breadcrumb">
            <li class="breadcrumb-item">Servicios</li>
            <li class="breadcrumb-item active" aria-current="page">Indicadores</li>
        </ol></nav>
    </div>
    <section class="srv-card" aria-labelledby="cr-titulo">
        <h2 class="srv-card-titulo" id="cr-titulo">Costo real</h2>
        <div class="srv-card-body">
            <form id="cr-form" novalidate>
                <fieldset id="cr-filtros" disabled>
                    <div class="srv-costo-filtros">
                        <label>Desde<input type="date" id="cr-desde" class="form-control" required></label>
                        <label>Hasta<input type="date" id="cr-hasta" class="form-control" required></label>
                        <label>Planta<select id="cr-planta" class="form-select"></select></label>
                        <label>Tipo de servicio<select id="cr-tipo" class="form-select"></select></label>
                        <label>Modelo<select id="cr-modelo" class="form-select"></select></label>
                    </div>
                    <div class="srv-costo-opciones">
                        <label><input type="checkbox" id="cr-canceladas" class="form-check-input" checked> Incluir canceladas</label>
                        <fieldset class="srv-costo-rubros">
                            <legend class="srv-captura-titulo">Rubros</legend>
                            <label><input type="checkbox" class="form-check-input" name="rubros" value="materiales"> Materiales</label>
                            <label><input type="checkbox" class="form-check-input" name="rubros" value="mano_obra"
                                aria-describedby="cr-tarifas"> Mano de obra interna</label>
                            <span id="cr-tarifas" class="srv-tenue" hidden>Requiere permiso de Tarifas</span>
                            <label><input type="checkbox" class="form-check-input" name="rubros" value="servicios_externos"> Servicios externos</label>
                        </fieldset>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <button type="submit" class="btn srv-btn srv-btn-primario">Consultar</button>
                        <button type="button" id="cr-excel" class="btn srv-btn" disabled>
                            <i class="ri-file-excel-2-line me-1" aria-hidden="true"></i>Exportar a Excel
                        </button>
                        <span class="srv-tenue">Materiales a costo promedio ponderado</span>
                    </div>
                </fieldset>
            </form>
            <p id="cr-mensaje" role="status" class="srv-costo-mensaje">Cargando filtros…</p>
        </div>
    </section>
    <section id="cr-resultados" aria-label="Resultados de costo real" hidden>
        <div class="srv-indicadores">
            <?php foreach (['total' => 'Total de rubros elegidos', 'ot' => 'Número de OT', 'promedio' => 'Costo promedio por OT'] as $id => $label): ?>
                <div class="srv-indicador">
                    <p class="srv-indicador-etiqueta"><?= $label; ?></p>
                    <p class="srv-indicador-valor" id="cr-<?= $id; ?>"></p>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="srv-card"><div class="srv-card-body">
            <label class="srv-costo-grupo">Agrupar por
                <select id="cr-grupo" class="form-select">
                    <option value="ot">OT</option>
                    <option value="tipo_servicio">Tipo de servicio</option>
                    <option value="modelo">Modelo</option>
                </select>
            </label>
            <div class="table-responsive srv-tabla-marco">
                <table class="table srv-tabla" aria-label="Costo real">
                    <thead><tr id="cr-columnas"></tr></thead>
                    <tbody id="cr-filas"></tbody>
                </table>
            </div>
            <nav class="srv-costo-paginas" aria-label="Paginación de resultados">
                <button type="button" class="btn srv-btn" id="cr-anterior">Anterior</button>
                <span id="cr-pagina" aria-live="polite"></span>
                <button type="button" class="btn srv-btn" id="cr-siguiente">Siguiente</button>
            </nav>
        </div></div>
    </section>
</div></div></div>
<?php footerAdmin($data); ?>
