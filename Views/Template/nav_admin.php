<div class="app-menu navbar-menu">
    <!-- LOGO -->
    <div class="navbar-brand-box">
        <!-- Dark Logo-->
        <a href="index.html" class="logo logo-dark">
            <span class="logo-sm">
                <img src="<?= media(); ?>/minimal/images/logo-sm.png" alt="" height="22">
            </span>
            <span class="logo-lg">
                <img src="<?= media(); ?>/minimal/images/logo-dark.png" alt="" height="17">
            </span>
        </a>
        <!-- Light Logo-->
        <a href="index.html" class="logo logo-light">
            <span class="logo-sm">
                <img src="<?= media(); ?>/minimal/images/logo-sm.png" alt="" height="22">
            </span>
            <span class="logo-lg">
                <img src="<?= media(); ?>/minimal/images/logo-light.png" alt="" height="17">
            </span>
        </a>
        <button type="button" class="btn btn-sm p-0 fs-20 header-item float-end btn-vertical-sm-hover"
            id="vertical-hover">
            <i class="ri-record-circle-line"></i>
        </button>
    </div>

    <div id="scrollbar">
        <div class="container-fluid">

            <div id="two-column-menu">
            </div>
            <ul class="navbar-nav" id="navbar-nav">
                <li class="menu-title"><span data-key="t-menu">Menu</span></li>
                <?php if (!empty($_SESSION['permisos'][1]['r'])) { ?>
                    <li class="nav-item">
                        <a class="nav-link menu-link" href="#sidebarDashboards" data-bs-toggle="collapse" role="button"
                            aria-expanded="false" aria-controls="sidebarDashboards">
                            <i data-feather="home" class="icon-dual"></i> <span data-key="t-dashboards">Dashboard</span>
                        </a>

                        <div class="collapse menu-dropdown" id="sidebarDashboards">
                            <ul class="nav nav-sm flex-column">
                                <li class="nav-item">
                                    <a href="#" class="nav-link" data-key="t-analytics"> Analytics </a>
                                </li>
                                <li class="nav-item">
                                    <a href="#" class="nav-link" data-key="t-crm"> CRM </a>
                                </li>
                                <li class="nav-item">
                                    <a href="#" class="nav-link" data-key="t-ecommerce"> Ecommerce </a>
                                </li>
                                <li class="nav-item">
                                    <a href="#" class="nav-link" data-key="t-crypto"> Crypto </a>
                                </li>
                                <li class="nav-item">
                                    <a href="#" class="nav-link" data-key="t-projects"> Projects </a>
                                </li>
                                <li class="nav-item">
                                    <a href="#" class="nav-link" data-key="t-nft"> NFT</a>
                                </li>
                                <li class="nav-item">
                                    <a href="#" class="nav-link" data-key="t-job">Job</a>
                                </li>
                            </ul>
                        </div>
                    </li> <!-- end Dashboard Menu -->
                <?php } ?>

                <?php if (!empty($_SESSION['permisos'][2]['r'])) { ?>
                    <li class="nav-item">
                        <a class="nav-link menu-link" href="#sidebarApps" data-bs-toggle="collapse" role="button"
                            aria-expanded="false" aria-controls="sidebarApps">
                            <i data-feather="grid" class="icon-dual"></i> <span data-key="t-apps">Agentes</span>
                        </a>
                        <div class="collapse menu-dropdown" id="sidebarApps">
                            <ul class="nav nav-sm flex-column">

                                <li class="nav-item">
                                    <a href="<?= base_url(); ?>/usuarios" class="nav-link" data-key="t-calendar"> Usuarios
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a href="<?= base_url(); ?>/roles" class="nav-link" data-key="t-chat"> Roles </a>
                                </li>


                                <!-- <li class="nav-item">
                                        <a href="#sidebarTickets" class="nav-link" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="sidebarTickets" data-key="t-supprt-tickets"> Tickets
                                        </a>
                                        <div class="collapse menu-dropdown" id="sidebarTickets">
                                            <ul class="nav nav-sm flex-column">
                                                <li class="nav-item">
                                                    <a href="#" class="nav-link" data-key="t-list-view"> Listado</a>
                                                </li>
                                                <li class="nav-item">
                                                    <a href="#" class="nav-link" data-key="t-ticket-details"> Tickets de soporte </a>
                                                </li>
                                            </ul>
                                        </div>
                                    </li> -->


                            </ul>
                        </div>
                    </li>

                <?php } ?>
                <?php if (!empty($_SESSION['permisos'][6]['r']) || !empty($_SESSION['permisos'][7]['r']) || !empty($_SESSION['permisos'][8]['r']) || !empty($_SESSION['permisos'][9]['r']) || !empty($_SESSION['permisos'][10]['r'])) { ?>
                    <li class="nav-item">
                        <a class="nav-link menu-link" href="#sidebarPlaneacion" data-bs-toggle="collapse" role="button"
                            aria-expanded="false" aria-controls="sidebarPlaneacion">
                            <i data-feather="layout" class="icon-dual"></i> <span data-key="t-layouts">Planeación</span>
                        </a>
                        <div class="collapse menu-dropdown" id="sidebarPlaneacion">
                            <ul class="nav nav-sm flex-column">
                                <?php if (!empty($_SESSION['permisos'][6]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/plan_confproductosv1" class="nav-link"
                                            data-key="t-horizontal">Configuración de productos</a>
                                    </li>
                                <?php } ?>
                                <!-- <?php if (!empty($_SESSION['permisos'][7]['r'])) { ?>
                                          <li class="nav-item">
                                              <a href="<?= base_url(); ?>/pbom" class="nav-link" data-key="t-horizontal">BOM - Control</a>
                                          </li>
                                      <?php } ?> -->
                                <?php if (!empty($_SESSION['permisos'][9]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/plan_planeacionv1" class="nav-link"
                                            data-key="t-two-column">Plan de producción</a>

                                    </li>
                                <?php } ?>

                                <?php if (!empty($_SESSION['permisos'][8]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/pla_productost" class="nav-link"
                                            data-key="t-detached">Productos Terminados - PT</a>
                                    </li>
                                <?php } ?>


                                <!-- <?php if (!empty($_SESSION['permisos'][10]['r'])) { ?>
                                          <li class="nav-item">
                                              <a href="<?= base_url(); ?>/pordenes" class="nav-link" data-key="t-hovered">Ordenes</a>
                                          </li>
                                      <?php } ?> -->

                                <?php if (!empty($_SESSION['permisos'][11]['r'])) { ?>

                                    <li class="nav-item">
                                        <a href="#sidebarTickets" class="nav-link" data-bs-toggle="collapse" role="button"
                                            aria-expanded="false" aria-controls="sidebarTickets" data-key="t-supprt-tickets">
                                            Reportes
                                        </a>
                                        <div class="collapse menu-dropdown" id="sidebarTickets">
                                            <ul class="nav nav-sm flex-column">

                                                <?php if (!empty($_SESSION['permisos'][11]['r'])) { ?>
                                                    <li class="nav-item">
                                                        <a href="<?= base_url(); ?>/rpt_mrp_planeacion" class="nav-link"
                                                            data-key="t-list-view"> Indicadores OT </a>
                                                    </li>
                                                <?php } ?>
                                            </ul>
                                        </div>
                                    </li>

                                <?php } ?>
                            </ul>
                        </div>
                    </li> <!-- end plan maestro Menu -->
                <?php } ?>

                <?php if (
                    !empty($_SESSION['permisos'][16]['r']) || !empty($_SESSION['permisos'][17]['r']) || !empty($_SESSION['permisos'][18]['r']) || !empty($_SESSION['permisos'][19]['r']) || !empty($_SESSION['permisos'][20]['r']) || !empty($_SESSION['permisos'][21]['r'])
                    || !empty($_SESSION['permisos'][22]['r']) || !empty($_SESSION['permisos'][23]['r']) || !empty($_SESSION['permisos'][24]['r']) || !empty($_SESSION['permisos'][25]['r']) || !empty($_SESSION['permisos'][26]['r']) || !empty($_SESSION['permisos'][70]['r'])
                    || !empty($_SESSION['permisos'][72]['r']) || !empty($_SESSION['permisos'][73]['r']) || !empty($_SESSION['permisos'][67]['r']) || !empty($_SESSION['permisos'][68]['r']) || !empty($_SESSION['permisos'][69]['r'])
                    || !empty($_SESSION['permisos'][74]['r']) || !empty($_SESSION['permisos'][66]['r']) || !empty($_SESSION['permisos'][64]['r']) || !empty($_SESSION['permisos'][63]['r']) || !empty($_SESSION['permisos'][75]['r']) || !empty($_SESSION['permisos'][76]['r']) || !empty($_SESSION['permisos'][MIINVDISTRIBUIDORES]['r']) || !empty($_SESSION['permisos'][MICOLORESUNIDAD]['r']) || !empty($_SESSION['permisos'][MICOBRANZAUNIDADES]['r']) || !empty($_SESSION['permisos'][88]['r']) || !empty($_SESSION['permisos'][83]['r'])
                ) { ?>
                    <li class="nav-item">
                        <a class="nav-link menu-link" href="#sidebarRequerimientos" data-bs-toggle="collapse" role="button"
                            aria-expanded="false" aria-controls="sidebarRequerimientos">
                            <i data-feather="layout" class="icon-dual"></i> <span data-key="t-layouts">Inventario</span>
                        </a>
                        <div class="collapse menu-dropdown" id="sidebarRequerimientos">
                            <ul class="nav nav-sm flex-column">
                                <?php
                                /*
                            if(!empty($_SESSION['permisos'][7]['r'])){ ?>
                            <li class="nav-item">
                                <a href="<?= base_url(); ?>/rforecast"  class="nav-link" data-key="t-horizontal">Forecast</a>
                            </li>
                               <?php } 
                               */
                                ?>

                                <?php if (!empty($_SESSION['permisos'][18]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/inv_inventario" class="nav-link" data-key="t-detached">Alta
                                            de inventario</a>
                                    </li>
                                <?php } ?>

                                <?php if (!empty($_SESSION['permisos'][19]['r']) || !empty($_SESSION['permisos'][23]['r']) || !empty($_SESSION['permisos'][21]['r']) || !empty($_SESSION['permisos'][16]['r']) || !empty($_SESSION['permisos'][70]['r']) || !empty($_SESSION['permisos'][17]['r']) || !empty($_SESSION['permisos'][40]['r']) || !empty($_SESSION['permisos'][63]['r']) || !empty($_SESSION['permisos'][MICOLORESUNIDAD]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="javascript:void(0)" class="nav-link flex-grow-1" data-key="t-detached"
                                            data-bs-toggle="collapse" data-bs-target="#subCatalogos" aria-expanded="false"
                                            aria-controls="subCatalogos">
                                            Catálogos
                                        </a>
                                        <div class="collapse ms-3" id="subCatalogos">
                                            <ul class="nav nav-sm flex-column">
                                                <?php if (!empty($_SESSION['permisos'][19]['r'])) { ?>
                                                    <li class="nav-item">
                                                        <a href="<?= base_url(); ?>/inv_almacenes" class="nav-link"
                                                            data-key="t-detached">Almacenes</a>
                                                    </li>
                                                <?php } ?>

                                                <?php if (!empty($_SESSION['permisos'][MICOLORESUNIDAD]['r'])) { ?>
                                                    <li class="nav-item">
                                                        <a href="<?= base_url(); ?>/inv_coloresunidad" class="nav-link"
                                                            data-key="t-detached">Colores de unidad</a>
                                                    </li>
                                                <?php } ?>

                                                <?php if (!empty($_SESSION['permisos'][23]['r'])) { ?>
                                                    <li class="nav-item">
                                                        <a href="<?= base_url(); ?>/inv_concepmovinventarios" class="nav-link"
                                                            data-key="t-detached">Conceptos de movimientos</a>
                                                    </li>
                                                <?php } ?>

                                                <?php if (!empty($_SESSION['permisos'][63]['r'])) { ?>
                                                    <li class="nav-item">
                                                        <a href="<?= base_url(); ?>/inv_descuentos" class="nav-link"
                                                            data-key="t-detached">Descuentos</a>
                                                    </li>
                                                <?php } ?>

                                                <?php if (!empty($_SESSION['permisos'][21]['r'])) { ?>
                                                    <li class="nav-item">
                                                        <a href="<?= base_url(); ?>/inv_esquemaimpuestos" class="nav-link"
                                                            data-key="t-detached">Impuestos</a>
                                                    </li>
                                                <?php } ?>

                                                <?php if (!empty($_SESSION['permisos'][16]['r'])) { ?>
                                                    <li class="nav-item">
                                                        <a href="<?= base_url(); ?>/inv_lineasdproducto" class="nav-link"
                                                            data-key="t-detached">Líneas de producto</a>
                                                    </li>
                                                <?php } ?>

                                                <?php if (!empty($_SESSION['permisos'][40]['r'])) { ?>
                                                    <li class="nav-item">
                                                        <a href="<?= base_url(); ?>/cli_marcas" class="nav-link"
                                                            data-key="t-detached">Marcas</a>
                                                    </li>
                                                <?php } ?>

                                                <?php if (!empty($_SESSION['permisos'][70]['r'])) { ?>
                                                    <li class="nav-item">
                                                        <a href="<?= base_url(); ?>/inv_moneda" class="nav-link"
                                                            data-key="t-detached">Moneda</a>
                                                    </li>
                                                <?php } ?>

                                                <?php if (!empty($_SESSION['permisos'][17]['r'])) { ?>
                                                    <li class="nav-item">
                                                        <a href="<?= base_url(); ?>/inv_precios" class="nav-link"
                                                            data-key="t-detached">Precios</a>
                                                    </li>
                                                <?php } ?>

                                            </ul>
                                        </div>
                                    </li>
                                <?php } ?>

                                <?php if (!empty($_SESSION['permisos'][67]['r']) || !empty($_SESSION['permisos'][68]['r']) || !empty($_SESSION['permisos'][69]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="javascript:void(0)" class="nav-link flex-grow-1" data-key="t-detached"
                                            data-bs-toggle="collapse" data-bs-target="#subControlAlmacen" aria-expanded="false"
                                            aria-controls="subControlAlmacen">
                                            Control almacén
                                        </a>
                                        <div class="collapse ms-3" id="subControlAlmacen">
                                            <ul class="nav nav-sm flex-column">
                                                <?php if (!empty($_SESSION['permisos'][67]['r'])) { ?>
                                                    <li class="nav-item">
                                                        <a href="<?= base_url(); ?>/inv_sedes" class="nav-link"
                                                            data-key="t-detached">Sedes</a>
                                                    </li>
                                                <?php } ?>

                                                <?php if (!empty($_SESSION['permisos'][68]['r'])) { ?>
                                                    <li class="nav-item">
                                                        <a href="<?= base_url(); ?>/inv_zonas" class="nav-link"
                                                            data-key="t-detached">Zonas</a>
                                                    </li>
                                                <?php } ?>

                                                <?php if (!empty($_SESSION['permisos'][69]['r'])) { ?>
                                                    <li class="nav-item">
                                                        <a href="<?= base_url(); ?>/inv_ubicaciones" class="nav-link"
                                                            data-key="t-detached">Ubicaciones</a>
                                                    </li>
                                                <?php } ?>

                                            </ul>
                                        </div>
                                    </li>
                                <?php } ?>

                                <?php /* if (!empty($_SESSION['permisos'][71]['r'])) { ?>
                                         <li class="nav-item">
                                             <a href="<?= base_url(); ?>/inv_asignacionesinventario" class="nav-link" data-key="t-detached">Asignaciones de inventario</a>
                                         </li>
                                     <?php } */ ?>

                                <?php if (!empty($_SESSION['permisos'][24]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/inv_kardex" class="nav-link"
                                            data-key="t-detached">Kardex</a>
                                    </li>
                                <?php } ?>

                                <?php if (!empty($_SESSION['permisos'][25]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/inv_lotespedimentos" class="nav-link"
                                            data-key="t-detached">Lotes y pedimentos</a>
                                    </li>
                                <?php } ?>

                                <?php if (!empty($_SESSION['permisos'][22]['r']) || !empty($_SESSION['permisos'][73]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="javascript:void(0)" class="nav-link flex-grow-1" data-key="t-detached"
                                            data-bs-toggle="collapse" data-bs-target="#subMovimientos" aria-expanded="false"
                                            aria-controls="subMovimientos">
                                            Movimientos
                                        </a>
                                        <div class="collapse ms-3" id="subMovimientos">
                                            <ul class="nav nav-sm flex-column">
                                                <?php if (!empty($_SESSION['permisos'][22]['r'])) { ?>
                                                    <li class="nav-item">
                                                        <a href="<?= base_url(); ?>/inv_movimientosinventario" class="nav-link"
                                                            data-key="t-detached">Movimientos al inventario</a>
                                                    </li>
                                                <?php } ?>
                                                <?php if (!empty($_SESSION['permisos'][73]['r'])) { ?>
                                                    <li class="nav-item">
                                                        <a href="<?= base_url(); ?>/inv_movimientosalmacenes" class="nav-link"
                                                            data-key="t-detached">Traspaso entre almacenes</a>
                                                    </li>
                                                <?php } ?>
                                            </ul>
                                        </div>
                                    </li>
                                <?php } ?>

                                <?php if (!empty($_SESSION['permisos'][26]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/inv_multialmacenes" class="nav-link"
                                            data-key="t-detached">Multialmacenes</a>
                                    </li>
                                <?php } ?>

                                <?php if (!empty($_SESSION['permisos'][83]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/inv_unidades" class="nav-link"
                                            data-key="t-detached">Unidades PT</a>
                                    </li>
                                <?php } ?>

                                <?php if (!empty($_SESSION['permisos'][MIINVDISTRIBUIDORES]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/inv_invdistribuidores" class="nav-link"
                                            data-key="t-detached">Retail e inventario distribuidores</a>
                                    </li>
                                <?php } ?>

                                <?php if (!empty($_SESSION['permisos'][MICOBRANZAUNIDADES]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/inv_cobranzaunidades" class="nav-link"
                                            data-key="t-detached">Cobranza de unidades</a>
                                    </li>
                                <?php } ?>

                                <?php if (!empty($_SESSION['permisos'][88]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/inv_orderdelivery" class="nav-link"
                                            data-key="t-detached">Order delivery plan</a>
                                    </li>
                                <?php } ?>

                                <?php if (!empty($_SESSION['permisos'][74]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/inv_picking" class="nav-link"
                                            data-key="t-detached">Picking</a>
                                    </li>
                                <?php } ?>

                                <?php if (!empty($_SESSION['permisos'][20]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/inv_productossustitutos" class="nav-link"
                                            data-key="t-detached">Productos sustitutos</a>
                                    </li>
                                <?php } ?>

                                <?php if (!empty($_SESSION['permisos'][64]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/inv_recepcion" class="nav-link"
                                            data-key="t-detached">Recepciones</a>
                                    </li>
                                <?php } ?>

                                <?php /* if (!empty($_SESSION['permisos'][72]['r'])) { ?>
                                         <li class="nav-item">
                                             <a href="<?= base_url(); ?>/inv_reportes" class="nav-link" data-key="t-detached">Reportes</a>
                                         </li>
                                     <?php } */ ?>

                                <?php if (!empty($_SESSION['permisos'][66]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/inv_tipo_cambio_moneda" class="nav-link"
                                            data-key="t-detached">Tipo de cambio</a>
                                    </li>
                                <?php } ?>

                                <?php if (!empty($_SESSION['permisos'][75]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/inv_traslados" class="nav-link"
                                            data-key="t-detached">Traslados de unidades</a>
                                    </li>
                                <?php } ?>

                                <?php if (!empty($_SESSION['permisos'][76]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/inv_operaciones_traslados" class="nav-link"
                                            data-key="t-detached">Operaciones traslado unidades</a>
                                    </li>
                                <?php } ?>

                            </ul>
                        </div>
                    </li> <!-- end plan maestro Menu -->
                <?php } ?>

                <?php if (!empty($_SESSION['permisos'][89]['r'])) { ?>
                    <li class="nav-item">
                        <a class="nav-link menu-link" href="#sidebarImportaciones" data-bs-toggle="collapse" role="button"
                            aria-expanded="false" aria-controls="sidebarImportaciones">
                            <i class="ri-ship-2-line icon-dual"></i> <span data-key="t-importaciones">Importaciones</span>
                        </a>
                        <div class="collapse menu-dropdown" id="sidebarImportaciones">
                            <ul class="nav nav-sm flex-column">
                                <?php if (!empty($_SESSION['permisos'][89]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/imp_contenedores" class="nav-link"
                                            data-key="t-detached">Recepción de contenedores</a>
                                    </li>
                                <?php } ?>
                            </ul>
                        </div>
                    </li> <!-- end Importaciones Menu -->
                <?php } ?>

                <?php if (!empty($_SESSION['permisos'][65]['r']) || !empty($_SESSION['permisos'][71]['r'])) { ?>
                    <li class="nav-item">
                        <a class="nav-link menu-link" href="#sidebarVIN" data-bs-toggle="collapse" role="button"
                            aria-expanded="false" aria-controls="sidebarVIN">
                            <i class="ri-barcode-line icon-dual"></i> <span data-key="t-vin">VIN/NIV</span>
                        </a>
                        <div class="collapse menu-dropdown" id="sidebarVIN">
                            <ul class="nav nav-sm flex-column">
                                <?php if (!empty($_SESSION['permisos'][65]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/inv_captura_vin" class="nav-link"
                                            data-key="t-detached">Captura glosario VIN</a>
                                    </li>
                                <?php } ?>
                                <?php if (!empty($_SESSION['permisos'][71]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/inv_series" class="nav-link"
                                            data-key="t-detached">Generar VIN</a>
                                    </li>
                                <?php } ?>
                                <?php if (!empty($_SESSION['permisos'][65]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/inv_retatuado_vin" class="nav-link"
                                            data-key="t-detached">Retatuado de VIN <span class="badge bg-warning-subtle text-warning ms-1">Maqueta</span></a>
                                    </li>
                                <?php } ?>
                            </ul>
                        </div>
                    </li> <!-- end VIN Menu -->
                <?php } ?>

                <?php if (!empty($_SESSION['permisos'][27]['r']) || !empty($_SESSION['permisos'][28]['r']) || !empty($_SESSION['permisos'][29]['r'])) { ?>
                    <li class="nav-item">
                        <a class="nav-link menu-link" href="#sidebarCapacidad" data-bs-toggle="collapse" role="button"
                            aria-expanded="false" aria-controls="sidebarCapacidad">
                            <i data-feather="layout" class="icon-dual"></i> <span data-key="t-layouts">Capacidad</span>
                        </a>
                        <div class="collapse menu-dropdown" id="sidebarCapacidad">
                            <ul class="nav nav-sm flex-column">


                                <?php if (!empty($_SESSION['permisos'][27]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/cap_estaciones" class="nav-link"
                                            data-key="t-detached">Estaciones</a>
                                    </li>
                                <?php } ?>



                                <?php if (!empty($_SESSION['permisos'][28]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/cap_lineasdtrabajo" class="nav-link"
                                            data-key="t-detached">Líneas de producción</a>
                                    </li>
                                <?php } ?>

                                <?php if (!empty($_SESSION['permisos'][29]['r'])) { ?>
                                    <li class="nav-item">
                                        <a href="<?= base_url(); ?>/cap_plantas" class="nav-link"
                                            data-key="t-detached">Plantas</a>
                                    </li>
                                <?php } ?>
                            </ul>
                        </div>
                    </li>
                <?php } ?>

                <!-- ==============================================================================
                        CATEGORÍA 1: COMPRAS (OPERATIVO)
                        ============================================================================== -->
                <li class="nav-item" data-permiso="COM_COMPRAS|r">
                    <a class="nav-link menu-link" href="#sidebarCompras" data-bs-toggle="collapse" role="button"
                        aria-expanded="false" aria-controls="sidebarCompras">
                        <i class="ri-shopping-cart-2-line icon-dual"></i> <span data-key="t-layouts">Compras</span>
                    </a>
                    <div class="collapse menu-dropdown" id="sidebarCompras">
                        <ul class="nav nav-sm flex-column">

                            <!-- Requisiciones (Bandeja actual) -->
                            <li class="nav-item" data-permiso="COM_REQUISICIONES|r">
                                <a href="<?= base_url(); ?>/com_requisicion" class="nav-link" data-key="t-reqs">
                                    <i class="ri-file-list-3-line align-bottom me-1"></i> Requisiciones
                                    <span class="badge badge-pill bg-danger" data-key="t-hot">Hot</span>
                                </a>
                            </li>

                            <!-- Cotizaciones -->
                            <li class="nav-item" data-permiso="COM_NEGOCIACIONES|r">
                                <a href="<?= base_url(); ?>/com_sourcing" class="nav-link" data-key="t-reqs">
                                    <i class="ri-file-list-3-line align-bottom me-1"></i> Negociaciones
                                </a>
                            </li>

                            <!-- Órdenes de Compra -->
                            <li class="nav-item" data-permiso="COM_ORDENES|r">
                                <a href="<?= base_url(); ?>/com_orden" class="nav-link" data-key="t-ordenes">
                                    <i class="ri-shopping-bag-3-line align-bottom me-1"></i> Órdenes de Compra
                                </a>
                            </li>

                        </ul>
                    </div>
                </li>

                <!-- ==============================================================================
                        CATEGORÍA: SERVICIOS (OPERATIVO)
                        ============================================================================== -->
                <li class="nav-item" data-permiso="SRV_SERVICIOS|r">
                    <a class="nav-link menu-link" href="#sidebarServicios" data-bs-toggle="collapse" role="button"
                        aria-expanded="false" aria-controls="sidebarServicios">
                        <i class="ri-tools-line icon-dual"></i> <span data-key="t-servicios">Servicios</span>
                    </a>
                    <div class="collapse menu-dropdown" id="sidebarServicios">
                        <ul class="nav nav-sm flex-column">

                            <!-- Órdenes de servicio -->
                            <li class="nav-item" data-permiso="SRV_ORDENES|r">
                                <a href="<?= base_url(); ?>/srv_ordenes" class="nav-link" data-key="t-srv-ordenes">
                                    <i class="ri-file-list-3-line align-bottom me-1"></i> Órdenes de servicio
                                </a>
                            </li>

                            <!-- Indicadores -->
                            <li class="nav-item" data-permiso="SRV_TARIFAS|r">
                                <a href="<?= base_url(); ?>/srv_indicadores" class="nav-link" data-key="t-srv-indicadores">
                                    <i class="ri-bar-chart-line align-bottom me-1"></i> Indicadores
                                </a>
                            </li>

                            <!-- Catálogos -->
                            <li class="nav-item" data-permiso="SRV_CATALOGOS|r">
                                <a href="<?= base_url(); ?>/srv_catalogos" class="nav-link" data-key="t-srv-catalogos">
                                    <i class="ri-list-settings-line align-bottom me-1"></i> Catálogos
                                </a>
                            </li>

                            <!-- Tarifas -->
                            <li class="nav-item" data-permiso="SRV_TARIFAS|r">
                                <a href="<?= base_url(); ?>/srv_tarifas" class="nav-link" data-key="t-srv-tarifas">
                                    <i class="ri-money-dollar-circle-line align-bottom me-1"></i> Tarifas
                                </a>
                            </li>

                            <!-- Almacén -->
                            <li class="nav-item" data-permiso="SRV_ALMACEN|r">
                                <a href="<?= base_url(); ?>/srv_inventario" class="nav-link" data-key="t-srv-inventario">
                                    <i class="ri-store-2-line align-bottom me-1"></i> Almacén
                                </a>
                            </li>

                            <!-- Agenda del taller -->
                            <li class="nav-item" data-permiso="SRV_AGENDA|r">
                                <a href="<?= base_url(); ?>/srv_agenda" class="nav-link" data-key="t-srv-agenda">
                                    <i class="ri-calendar-todo-line align-bottom me-1"></i> Agenda del taller
                                </a>
                            </li>

                            <!-- Bandeja del técnico -->
                            <li class="nav-item" data-permiso="SRV_BANDEJA|r">
                                <a href="<?= base_url(); ?>/srv_bandeja" class="nav-link" data-key="t-srv-bandeja">
                                    <i class="ri-task-line align-bottom me-1"></i> Bandeja del técnico
                                </a>
                            </li>

                        </ul>
                    </div>
                </li>

                <!-- ==============================================================================
                        CATEGORÍA: LOGÍSTICA (TRASLADISTAS, MADRINAS, CHOFERES)
                        ============================================================================== -->
                <?php if (!empty($_SESSION['permisos'][LGS_BANDEJA]['r']) || !empty($_SESSION['permisos'][LGS_COSTOS]['r']) || !empty($_SESSION['permisos'][LGS_MADRINAS]['r']) || !empty($_SESSION['permisos'][LGS_CHOFERES]['r']) || !empty($_SESSION['permisos'][LGS_PLATAFORMAS]['r']) || !empty($_SESSION['permisos'][LGS_ENVIOS]['r']) || !empty($_SESSION['permisos'][LGS_PLANEACIONES]['r']) || !empty($_SESSION['permisos'][LGS_APROBACIONES]['r']) || !empty($_SESSION['permisos'][LGS_EJECUCION]['r']) || !empty($_SESSION['permisos'][LGS_EVIDENCIAS]['r']) || !empty($_SESSION['permisos'][LGS_PANELRUTAS]['r']) || !empty($_SESSION['permisos'][LGS_INCIDENCIAS]['r']) || !empty($_SESSION['permisos'][LGS_GASTOSADICIONALES]['r'])) { ?>
                <li class="nav-item">
                    <a class="nav-link menu-link" href="#sidebarLogistica" data-bs-toggle="collapse" role="button" 
                        aria-expanded="false" aria-controls="sidebarLogistica">
                        <i class="ri-truck-line icon-dual"></i> <span data-key="t-logistica">Logística</span>
                    </a>
                    <div class="collapse menu-dropdown" id="sidebarLogistica">
                        <ul class="nav nav-sm flex-column">

                            <?php if (!empty($_SESSION['permisos'][LGS_BANDEJA]['r'])) { ?>
                            <!-- Bandeja de Logística -->
                            <li class="nav-item">
                                <a href="<?= base_url(); ?>/Lgs_bandeja" class="nav-link" data-key="t-lgs-bandeja">
                                    <i class="ri-inbox-archive-line align-bottom me-1"></i> Bandeja de Unidades
                                </a>
                            </li>
                            <?php } ?>

                            <?php if (!empty($_SESSION['permisos'][LGS_COSTOS]['r'])) { ?>
                            <!-- Tarifas y Costos -->
                            <li class="nav-item">
                                <a href="<?= base_url(); ?>/Lgs_costos" class="nav-link" data-key="t-lgs-costos">
                                    <i class="ri-money-dollar-circle-line align-bottom me-1"></i> Tarifas y Costos
                                </a>
                            </li>
                            <?php } ?>

                            <?php if (!empty($_SESSION['permisos'][LGS_MADRINAS]['r']) || !empty($_SESSION['permisos'][LGS_CHOFERES]['r']) || !empty($_SESSION['permisos'][LGS_PLATAFORMAS]['r'])) { ?>
                            <!-- Catálogos \(Madrinas, Choferes, Plataformas\) -->
                            <li class="nav-item">
                                <a href="#sidebarLogisticaCatalogos" class="nav-link" data-bs-toggle="collapse" role="button" 
                                    aria-expanded="false" aria-controls="sidebarLogisticaCatalogos" data-key="t-lgs-catalogos">
                                    <i class="ri-folder-2-line align-bottom me-1"></i> Catálogos
                                </a>
                                <div class="collapse menu-dropdown" id="sidebarLogisticaCatalogos">
                                    <ul class="nav nav-sm flex-column">

                                        <?php if (!empty($_SESSION['permisos'][LGS_MADRINAS]['r'])) { ?>
                            <!-- Madrinas -->
                                        <li class="nav-item">
                                            <a href="<?= base_url(); ?>/prv_madrinas" class="nav-link" data-key="t-madrinas">
                                                <i class="ri-truck-fill align-bottom me-1"></i> Madrinas
                                            </a>
                                        </li>
                            <?php } ?>

                                        <?php if (!empty($_SESSION['permisos'][LGS_CHOFERES]['r'])) { ?>
                            <!-- Choferes -->
                                        <li class="nav-item">
                                            <a href="<?= base_url(); ?>/prv_choferes" class="nav-link" data-key="t-choferes">
                                                <i class="ri-steering-2-line align-bottom me-1"></i> Choferes
                                            </a>
                                        </li>
                            <?php } ?>

                                        <?php if (!empty($_SESSION['permisos'][LGS_PLATAFORMAS]['r'])) { ?>
                            <!-- Plataformas -->
                                        <li class="nav-item">
                                            <a href="<?= base_url(); ?>/prv_plataformas" class="nav-link" data-key="t-plataformas">
                                                <i class="ri-truck-line align-bottom me-1"></i> Plataformas
                                            </a>
                                        </li>
                            <?php } ?>

                                    </ul>
                                </div>
                            </li>
                            <?php } ?>

                            <?php if (!empty($_SESSION['permisos'][LGS_ENVIOS]['r'])) { ?>
                            <!-- Mis Envíos -->
                            <li class="nav-item">
                                <a href="<?= base_url(); ?>/Lgs_envios" class="nav-link" data-key="t-lgs-envios">
                                    <i class="ri-route-line align-bottom me-1"></i> Mis Envíos
                                </a>
                            </li>
                            <?php } ?>

                            <?php if (!empty($_SESSION['permisos'][LGS_PLANEACIONES]['r'])) { ?>
                            <!-- Preplaneaciones para Planta -->
                            <li class="nav-item">
                                <a href="<?= base_url(); ?>/Lgs_preplaneaciones" class="nav-link"
                                    data-key="t-lgs-preplaneaciones">
                                    <i class="ri-calendar-check-line align-bottom me-1"></i> Preplaneación Planta
                                </a>
                            </li>
                            <!-- Mis Planeaciones -->
                            <li class="nav-item">
                                <a href="<?= base_url(); ?>/Lgs_planeaciones" class="nav-link"
                                    data-key="t-lgs-planeaciones">
                                    <i class="ri-file-list-3-line align-bottom me-1"></i> Mis Planeaciones
                                </a>
                            </li>
                            <?php } ?>

                            <?php if (!empty($_SESSION['permisos'][LGS_APROBACIONES]['r'])) { ?>
                            <!-- Aprobaciones -->
                            <li class="nav-item">
                                <a href="<?= base_url(); ?>/Lgs_aprobaciones" class="nav-link"
                                    data-key="t-lgs-aprobaciones">
                                    <i class="ri-checkbox-circle-line align-bottom me-1"></i> Aprobaciones
                                </a>
                            </li>
                            <?php } ?>

                            <?php if (!empty($_SESSION['permisos'][LGS_EJECUCION]['r'])) { ?>
                            <!-- Mesa de Despacho -->
                            <li class="nav-item">
                                <a href="<?= base_url(); ?>/Lgs_ejecucion" class="nav-link" data-key="t-lgs-ejecucion">
                                    <i class="ri-ship-line align-bottom me-1"></i> Mesa de Despacho
                                </a>
                            </li>
                            <?php } ?>

                            <?php if (!empty($_SESSION['permisos'][LGS_EVIDENCIAS]['r'])) { ?>
                            <!-- Evidencias y Cierre -->
                            <li class="nav-item">
                                <a href="<?= base_url(); ?>/Lgs_evidencias" class="nav-link"
                                    data-key="t-lgs-evidencias">
                                    <i class="ri-camera-lens-line align-bottom me-1"></i> Evidencias y Cierre
                                </a>
                            </li>
                            <?php } ?>

                            <?php if (!empty($_SESSION['permisos'][LGS_PANELRUTAS]['r'])) { ?>
                            <!-- Monitoreo GPS -->
                            <li class="nav-item">
                                <a href="<?= base_url(); ?>/Lgs_panelrutas" class="nav-link"
                                    data-key="t-lgs-panelrutas">
                                    <i class="ri-map-pin-user-line align-bottom me-1"></i> Monitoreo GPS
                                </a>
                            </li>
                            <?php } ?>

                            <?php if (!empty($_SESSION['permisos'][LGS_INCIDENCIAS]['r'])) { ?>
                            <!-- Incidencias Operativas -->
                            <li class="nav-item">
                                <a href="<?= base_url(); ?>/Lgs_incidencias" class="nav-link"
                                    data-key="t-lgs-incidencias">
                                    <i class="ri-alert-line align-bottom me-1 text-danger"></i> Incidencias en Ruta
                                </a>
                            </li>
                            <?php } ?>

                            <?php if (!empty($_SESSION['permisos'][LGS_GASTOSADICIONALES]['r'])) { ?>
                            <!-- Gastos Adicionales -->
                            <li class="nav-item">
                                <a href="<?= base_url(); ?>/Lgs_gastosadicionales" class="nav-link"
                                    data-key="t-lgs-gastosadicionales">
                                    <i class="ri-money-dollar-circle-line align-bottom me-1 text-warning"></i> Gastos Adicionales
                                </a>
                            </li>
                            <?php } ?>

                            <?php if (!empty($_SESSION['permisos'][LGS_EJECUCION]['r'])) { ?>
                            <!-- Portal Trasladista (Móvil) -->
                            <li class="nav-item">
                                <a href="<?= base_url(); ?>/Lgs_ejecucion/chofer_movil" target="_blank"
                                    class="nav-link text-warning" data-key="t-lgs-chofer-movil">
                                    <i class="ri-smartphone-line align-bottom me-1"></i> Portal Trasladista
                                </a>
                            </li>
                            <?php } ?>

                            <?php if (!empty($_SESSION['permisos'][LGS_EJECUCION]['r'])) { ?>
                            <!-- Entrega en Destino (QR) -->
                            <li class="nav-item">
                                <a href="<?= base_url(); ?>/Lgs_ejecucion/entrega_destino" target="_blank"
                                    class="nav-link text-success" data-key="t-lgs-entrega-qr">
                                    <i class="ri-qr-code-line align-bottom me-1"></i> Recepción Destino (QR)
                                </a>
                            </li>
                            <?php } ?>

                        </ul>
                    </div>
                </li>
                <?php } ?>

                <!-- ==============================================================================
                        CATEGORÍA 2: PROVEEDORES (CATÁLOGOS / ONBOARDING)
                        ============================================================================== -->
                <li class="nav-item" data-permiso="PRV_PROVEEDORES|r">
                    <a class="nav-link menu-link" href="#sidebarProveedores" data-bs-toggle="collapse" role="button"
                        aria-expanded="false" aria-controls="sidebarProveedores">
                        <i class="ri-building-line icon-dual"></i> <span>Proveedores</span>
                    </a>
                    <div class="collapse menu-dropdown" id="sidebarProveedores">
                        <ul class="nav nav-sm flex-column">

                            <!-- Directorio de Proveedores (Acceso a la bandeja maestra con sus pestañas) -->
                            <li class="nav-item" data-permiso="PRV_PROVEEDORES|r">
                                <a href="<?= base_url(); ?>/prv_proveedor" class="nav-link">
                                    <i class="ri-truck-line align-bottom me-1"></i> Directorio de Proveedores
                                </a>
                            </li>

                            <!-- Reporte Ejecutivo de Proveedores -->
                            <li class="nav-item" data-permiso="PRV_PROVEEDORES|r">
                                <a href="<?= base_url(); ?>/prv_proveedor/reporte" class="nav-link">
                                    <i class="ri-shield-check-line align-bottom me-1"></i> Reporte Análitico de
                                    Onboarding
                                </a>
                            </li>

                        </ul>
                    </div>
                </li>

                <!-- ==============================================================================
                        CATEGORÍA 3: CUENTAS POR PAGAR - CXP (FINANZAS)
                        ============================================================================== -->
                <li class="nav-item" data-permiso="CXP_FACTURAS|r">
                    <a class="nav-link menu-link" href="#sidebarCxP" data-bs-toggle="collapse" role="button"
                        aria-expanded="false" aria-controls="sidebarCxP">
                        <i class="ri-bank-card-2-line icon-dual"></i> <span>Cuentas por Pagar</span>
                    </a>
                    <div class="collapse menu-dropdown" id="sidebarCxP">
                        <ul class="nav nav-sm flex-column">

                            <!-- Bandeja de Facturas (Conciliación) -->
                            <li class="nav-item" data-permiso="CXP_FACTURAS|r">
                                <a href="<?= base_url(); ?>/accountspayableinvoice/index" class="nav-link">
                                    <i class="ri-calculator-line align-bottom me-1"></i> Bandeja de Facturas
                                </a>
                            </li>

                            <!-- Programación de Pagos (Dispersión #153) -->
                            <li class="nav-item" data-permiso="CXP_PAGOS|r">
                                <a href="<?= base_url(); ?>/accountspayablepayment/index" class="nav-link">
                                    <i class="ri-refund-2-line align-bottom me-1"></i> Programación de Pagos
                                </a>
                            </li>

                        </ul>
                    </div>
                </li> 
 



   <?php if (!empty($_SESSION['permisos'][MCLIENTES_CLIENTES]['r']) || !empty($_SESSION['permisos'][MCLIENTES_PEDIDOS]['r']) || !empty($_SESSION['permisos'][MCLIENTES_PROPUESTAS_COMERCIALES]['r']) || !empty($_SESSION['permisos'][MCLIENTES_AUTORIZACIONES]['r']) || !empty($_SESSION['permisos'][MCLIENTES_ASIGNACION_UNIDADES]['r']) || !empty($_SESSION['permisos'][MCLIENTES_BACKORDERS]['r']) || !empty($_SESSION['permisos'][MCLIENTES_FACTURAS]['r']) || !empty($_SESSION['permisos'][MCLIENTES_ENTREGAS]['r']) || !empty($_SESSION['permisos'][MCLIENTES_CANCELACIONES]['r']) || !empty($_SESSION['permisos'][MCLIENTES_DEVOLUCIONES]['r']) || !empty($_SESSION['permisos'][MCLIENTES_SEGUIMIENTO]['r']) || !empty($_SESSION['permisos'][MCLIENTES_REPORTES]['r']) || !empty($_SESSION['permisos'][MCLIENTES_BITACORA]['r'])) { ?>


    <li class="nav-item">

        <!-- =====================================================
             MENÚ PRINCIPAL: GESTIÓN DE PEDIDOS
        ====================================================== -->
        <a class="nav-link menu-link"
            href="#sidebarGestionPedidos"
            data-bs-toggle="collapse"
            role="button"
            aria-expanded="false"
            aria-controls="sidebarGestionPedidos">

            <i data-feather="shopping-cart" class="icon-dual"></i>

            <span>Gestión de Pedidos</span>

        </a>

        <div class="collapse menu-dropdown" id="sidebarGestionPedidos">

            <ul class="nav nav-sm flex-column">


                <!-- =================================================
                     CLIENTES
                ================================================== -->
        <?php if (!empty($_SESSION['permisos'][MCLIENTES_CLIENTES]['r'])) { ?>

                    <li class="nav-item">

                        <a href="<?= base_url(); ?>/cli_clientes"
                            class="nav-link d-flex align-items-center">

                            <i class="ri-user-3-line me-2"></i>

                            <span>Clientes</span>

                        </a>

                    </li>

               <?php } ?>


                <!-- =================================================
                     COTIZACIONES
                ================================================== -->
                    <?php if (!empty($_SESSION['permisos'][MCLIENTES_PROPUESTAS_COMERCIALES]['r'])) { ?>
                <li class="nav-item">

                    <a href="<?= base_url(); ?>/ped_cotizaciones"
                        class="nav-link d-flex align-items-center">

                        <i class="ri-file-edit-line me-2"></i>

                        <span>Propuestas comerciales</span>

                    </a>

                </li>
<?php } ?>

                <!-- =================================================
                     PEDIDOS
                ================================================== -->
                     <?php if (!empty($_SESSION['permisos'][MCLIENTES_PEDIDOS]['r'])) { ?>
                <li class="nav-item">

                    <a href="<?= base_url(); ?>/ped_pedidos"
                        class="nav-link d-flex align-items-center">

                        <i class="ri-shopping-bag-3-line me-2"></i>

                        <span>Pedidos</span>

                    </a>

                </li>

<?php } ?>
                <!-- =================================================
                     AUTORIZACIONES
                ================================================== -->
                 <?php if (!empty($_SESSION['permisos'][MCLIENTES_AUTORIZACIONES]['r'])) { ?>
                <li class="nav-item">

                    <a href="<?= base_url(); ?>/ped_autorizaciones"
                        class="nav-link d-flex align-items-center">

                        <i class="ri-checkbox-circle-line me-2"></i>

                        <span>Autorizaciones</span>

                    </a>

                </li>
                <?php } ?>


                <!-- =================================================
                     ASIGNACIÓN DE UNIDADES
                ================================================== -->
                   <?php if (!empty($_SESSION['permisos'][MCLIENTES_ASIGNACION_UNIDADES]['r'])) { ?>
                <li class="nav-item">

                    <a href="<?= base_url(); ?>/ped_asignacion_unidades"
                        class="nav-link d-flex align-items-center">

                        <i class="ri-car-line me-2"></i>

                        <span>Asignación de unidades</span>

                    </a>

                </li>
                     <?php } ?>


                <!-- =================================================
                     BACKORDERS
                ================================================== -->
                <?php if (!empty($_SESSION['permisos'][MCLIENTES_BACKORDERS]['r'])) { ?>
                <li class="nav-item">

                    <a href="<?= base_url(); ?>/ped_backorders"
                        class="nav-link d-flex align-items-center">

                        <i class="ri-time-line me-2"></i>

                        <span>Backorders</span>

                    </a>

                </li>
   <?php } ?>

                <!-- =================================================
                     FACTURAS
                ================================================== -->
                 <?php if (!empty($_SESSION['permisos'][MCLIENTES_FACTURAS]['r'])) { ?>
                <li class="nav-item">

                    <a href="<?= base_url(); ?>/ped_facturas"
                        class="nav-link d-flex align-items-center">

                        <i class="ri-file-list-3-line me-2"></i>

                        <span>Facturas</span>

                    </a>

                </li>
   <?php } ?>

                <!-- =================================================
                     ENTREGAS
                ================================================== -->
                <?php if (!empty($_SESSION['permisos'][MCLIENTES_ENTREGAS]['r'])) { ?>
                <li class="nav-item">

                    <a href="<?= base_url(); ?>/ped_entregas"
                        class="nav-link d-flex align-items-center">

                        <i class="ri-truck-line me-2"></i>

                        <span>Entregas</span>

                    </a>

                </li>

   <?php } ?>
                <!-- =================================================
                     CANCELACIONES
                ================================================== -->
                <?php if (!empty($_SESSION['permisos'][MCLIENTES_CANCELACIONES]['r'])) { ?>
                <li class="nav-item">

                    <a href="<?= base_url(); ?>/ped_cancelaciones"
                        class="nav-link d-flex align-items-center">

                        <i class="ri-close-circle-line me-2"></i>

                        <span>Cancelaciones</span>

                    </a>

                </li>
   <?php } ?>

                <!-- =================================================
                     DEVOLUCIONES
                ================================================== -->
                <?php if (!empty($_SESSION['permisos'][MCLIENTES_DEVOLUCIONES]['r'])) { ?>
                <li class="nav-item">

                    <a href="<?= base_url(); ?>/ped_devoluciones"
                        class="nav-link d-flex align-items-center">

                        <i class="ri-arrow-go-back-line me-2"></i>

                        <span>Devoluciones</span>

                    </a>

                </li>
   <?php } ?>

                <!-- =================================================
                     SEGUIMIENTO
                ================================================== -->
                    <?php if (!empty($_SESSION['permisos'][MCLIENTES_SEGUIMIENTO]['r'])) { ?>
                <li class="nav-item">

                    <a href="<?= base_url(); ?>/ped_seguimiento"
                        class="nav-link d-flex align-items-center">

                        <i class="ri-route-line me-2"></i>

                        <span>Seguimiento</span>

                    </a>

                </li>
   <?php } ?>



                <!-- =================================================
                     REPORTES
                ================================================== -->
                       <?php if (!empty($_SESSION['permisos'][MCLIENTES_REPORTES]['r'])) { ?>
                <li class="nav-item">

                    <a href="<?= base_url(); ?>/ped_reportes"
                        class="nav-link d-flex align-items-center">

                        <i class="ri-bar-chart-box-line me-2"></i>

                        <span>Reportes</span>

                    </a>

                </li>
   <?php } ?>

                <!-- =================================================
                     BITÁCORA
                ================================================== -->
                    <?php if (!empty($_SESSION['permisos'][MCLIENTES_BITACORA]['r'])) { ?>
                <li class="nav-item">

                    <a href="<?= base_url(); ?>/ped_bitacora"
                        class="nav-link d-flex align-items-center">

                        <i class="ri-history-line me-2"></i>

                        <span>Bitácora</span>

                    </a>

                </li>
   <?php } ?>

            </ul>

        </div>

    </li>

<?php } ?>

                <!-- 
                        <li class="nav-item">
                            <a class="nav-link menu-link" href="#sidebarConfiguracion" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="sidebarConfiguracion">
                                <i data-feather="command" class="icon-dual"></i> <span data-key="t-pages">Configuración</span>
                            </a>http://localhost/mrp/dashboard
                            <div class="collapse menu-dropdown" id="sidebarConfiguracion">
                                <ul class="nav nav-sm flex-column">
                                    <li class="nav-item">
                                        <a href="pages-starter.html" class="nav-link" data-key="t-starter"> MRP </a>
                                    </li>
                                    <li class="nav-item">
                                        <a href="pages-team.html" class="nav-link" data-key="t-team"> Accesos </a>
                                    </li>

                                </ul>
                            </div>
                        </li> -->


                      
                      <!-- ==============================================================================
                        INGENIERÍA (CATÁLOGO MAESTRO DE VEHÍCULOS)
                        ============================================================================== -->
                      <li class="nav-item" data-permiso="ING_MODELOS|r,ING_JURIDICO|r">
                          <a class="nav-link menu-link" href="#sidebarIngenieria" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="sidebarIngenieria">
                              <i class="ri-settings-3-line icon-dual"></i> <span>Ingeniería</span>
                          </a>
                          <div class="collapse menu-dropdown" id="sidebarIngenieria">
                              <ul class="nav nav-sm flex-column">

                                  <li class="nav-item"><h6 class="dropdown-header py-1 mb-0">Configuración</h6></li>

                                  <li class="nav-item" data-permiso="ING_MODELOS|r">
                                      <a href="<?= base_url(); ?>/ing_modelos" class="nav-link">
                                          <i class="ri-car-line align-bottom me-1"></i> Modelos
                                      </a>
                                  </li>

                                  <li class="nav-item" data-permiso="ING_CONFIGURACIONES|r">
                                      <a href="<?= base_url(); ?>/ing_configuraciones" class="nav-link">
                                          <i class="ri-file-list-3-line align-bottom me-1"></i> Configuraciones
                                      </a>
                                  </li>

                                  <li class="nav-item" data-permiso="ING_JURIDICO|r">
                                      <a href="<?= base_url(); ?>/ing_juridico" class="nav-link">
                                          <i class="ri-award-line align-bottom me-1"></i> Certificaciones (Jurídico)
                                      </a>
                                  </li>

                                  <li class="nav-item" data-permiso="ING_MOTORES|r,ING_TRANSMISIONES|r,ING_CERTIFICACIONES|r,ING_ESPECIFICACIONES|r"><div class="dropdown-divider my-1"></div></li>
                                  <li class="nav-item" data-permiso="ING_MOTORES|r,ING_TRANSMISIONES|r,ING_CERTIFICACIONES|r,ING_ESPECIFICACIONES|r"><h6 class="dropdown-header py-1 mb-0">Catálogos</h6></li>

                                  <li class="nav-item" data-permiso="ING_MOTORES|r">
                                      <a href="<?= base_url(); ?>/ing_motores" class="nav-link">
                                          <i class="ri-gas-station-line align-bottom me-1"></i> Motores
                                      </a>
                                  </li>

                                  <li class="nav-item" data-permiso="ING_TRANSMISIONES|r">
                                      <a href="<?= base_url(); ?>/ing_transmisiones" class="nav-link">
                                          <i class="ri-settings-4-line align-bottom me-1"></i> Transmisiones
                                      </a>
                                  </li>

                                  <li class="nav-item" data-permiso="ING_CERTIFICACIONES|r">
                                      <a href="<?= base_url(); ?>/ing_certificaciones" class="nav-link">
                                          <i class="ri-award-line align-bottom me-1"></i> Certificaciones
                                      </a>
                                  </li>

                                  <li class="nav-item" data-permiso="ING_ESPECIFICACIONES|r">
                                      <a href="<?= base_url(); ?>/ing_especificaciones" class="nav-link">
                                          <i class="ri-list-check-2 align-bottom me-1"></i> Especificaciones
                                      </a>
                                  </li>

                                  <li class="nav-item" data-permiso="ING_MODELOS|r,ING_MOTORES|r,ING_TRANSMISIONES|r,ING_CERTIFICACIONES|r,ING_ESPECIFICACIONES|r,ING_CONFIGURACIONES|r"><div class="dropdown-divider my-1"></div></li>

                                  <li class="nav-item" data-permiso="ING_MODELOS|r,ING_MOTORES|r,ING_TRANSMISIONES|r,ING_CERTIFICACIONES|r,ING_ESPECIFICACIONES|r,ING_CONFIGURACIONES|r">
                                      <a href="<?= base_url(); ?>/ing_bitacora" class="nav-link">
                                          <i class="ri-history-line align-bottom me-1"></i> Bitácora
                                      </a>
                                  </li>

                              </ul>
                          </div>
                      </li>

                      <li class="menu-title"><i class="ri-more-fill"></i> <span data-key="t-components">Components</span></li>
                <li class="menu-title"><i class="ri-more-fill"></i> <span data-key="t-components">Components</span></li>




                <li class="nav-item">
                    <a class="nav-link menu-link" href="<?= base_url(); ?>/usuarios/perfil">
                        <i data-feather="copy" class="icon-dual"></i> <span data-key="t-widgets">Mi perfil</span>
                    </a>
                </li>






            </ul>
        </div>
        <!-- Sidebar -->
    </div>

    <div class="sidebar-background"></div>
</div>