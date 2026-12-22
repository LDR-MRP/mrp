<?php
// Routes/api.php

use Controllers\Api\V1\AccountsPayableInvoiceController;
use Controllers\Api\V1\AccountsPayablePaymentController;
use Libraries\Core\Route;
use Controllers\Api\V1\AuthController;
use Controllers\Api\V1\CurrencyController;
use Controllers\Api\V1\DashboardController;
use Controllers\Api\V1\InventoryReceptionController;
use Controllers\Api\V1\SupplierController;
use Controllers\Api\V1\RequisitionController;
use Controllers\Api\V1\Srv_ordenesController;
use Controllers\Api\V1\Srv_catalogosController;
use Controllers\Api\V1\Srv_tarifasController;
use Controllers\Api\V1\Srv_inventarioController;
use Controllers\Api\V1\Srv_movimientosController;
use Controllers\Api\V1\Srv_agendaController;
use Controllers\Api\V1\Srv_bandejaController;
use Controllers\Api\V1\PurchaseOrderController;
use Controllers\Api\V1\SourcingController;
use Controllers\Api\V1\SrmController;
use Controllers\Api\V1\SrmInvoiceController;
use Controllers\Api\V1\SrmPurchaseOrderController;
use Controllers\Api\V1\WarehouseController;
use Middlewares\AuthMiddleware;

// Rutas Públicas
// Endpoint público para obtener el token
Route::post('api/v1/login', [AuthController::class, 'login']);

// Rutas Protegidas
/**
 * ==============================================================================
 * DASHBOARD
 * ==============================================================================
 */
Route::get('api/v1/admin/dashboard/summary', [DashboardController::class, 'getSummary'])->middleware([AuthMiddleware::class]);

/**
 * ==============================================================================
 * RUTAS DE SUPPLIERS
 * ==============================================================================
 */
// Registro y Actualización de Proveedor (Maestro + Satélites)
Route::post('api/v1/suppliers', [SupplierController::class, 'store'])->middleware([AuthMiddleware::class]);
// Listado y Detalle
Route::get('api/v1/suppliers', [SupplierController::class, 'index'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/suppliers/kpis', [SupplierController::class, 'kpis'])->middleware([AuthMiddleware::class]);

// Expediente Digital (Rutas específicas primero)
Route::post('api/v1/suppliers/documents', [SupplierController::class, 'uploadDocument'])->middleware([AuthMiddleware::class]);

// ->middleware([AuthMiddleware::class]);
Route::get('api/v1/suppliers/{id}/documents', [SupplierController::class, 'getDocuments'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/suppliers/audit-document', [SupplierController::class, 'auditDocument'])->middleware([AuthMiddleware::class]);

// Detalle de proveedor (Ruta general después)
Route::get('api/v1/suppliers/{id}', [SupplierController::class, 'show'])->middleware([AuthMiddleware::class]);

// --- GESTIÓN BANCARIA DE PROVEEDORES ---
// Listar cuentas de un proveedor específico
Route::get('api/v1/suppliers/{id}/banks', [SupplierController::class, 'getBanks'])->middleware([AuthMiddleware::class]);
// Registrar nueva cuenta
Route::post('api/v1/suppliers/store-bank', [SupplierController::class, 'storeBank'])->middleware([AuthMiddleware::class]);
// Verificar estado de CLABE (para reactivación)
Route::get('api/v1/suppliers/check-clabe/{clabe}', [SupplierController::class, 'checkClabe'])->middleware([AuthMiddleware::class]);
// Reactivar cuenta bancaria
Route::post('api/v1/suppliers/reactivate-bank', [SupplierController::class, 'reactivateBank'])->middleware([AuthMiddleware::class]);
// Aprobar o Rechazar cuenta (Compliance L2)
Route::post('api/v1/suppliers/audit-bank', [SupplierController::class, 'auditBankAccount'])->middleware([AuthMiddleware::class]);
// Eliminar cuenta (Soft Delete)
Route::delete('api/v1/suppliers/banks/{id}', [SupplierController::class, 'deleteBank'])->middleware([AuthMiddleware::class]);
// Onboarding
Route::get('api/v1/suppliers/{id}/onboarding-timeline', [SupplierController::class, 'getOnboardingTimeline'])->middleware([AuthMiddleware::class]);
/**
 * Reporte Ejecutivo de Onboarding (CEO)
 * GET /api/v1/suppliers/reports/onboarding
 */
Route::get('api/v1/suppliers/reports/onboarding', [SupplierController::class, 'getOnboardingReport'])
    ->middleware([AuthMiddleware::class]);

/**
 * ==============================================================================
 * RUTAS DE DISPERSIÓN DE PAGOS (ACCOUNTS PAYABLE V1)
 * ==============================================================================
 */
Route::get('api/v1/accounts-payable/payments/pending', [AccountsPayablePaymentController::class, 'index'])->middleware([AuthMiddleware::class]);

Route::post('api/v1/accounts-payable/payments/generate-layout', [AccountsPayablePaymentController::class, 'generateLayout'])->middleware([AuthMiddleware::class]);

/**
 * ==============================================================================
 * RUTAS DE REQUISICIONES
 * ==============================================================================
 */
Route::get('api/v1/requisitions', [RequisitionController::class, 'index'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/requisitions/kpis', [RequisitionController::class, 'kpis'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/requisitions/{id}', [RequisitionController::class, 'show'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/requisitions', [RequisitionController::class, 'store'])->middleware([AuthMiddleware::class]);
Route::put('api/v1/requisitions/{id}', [RequisitionController::class, 'update'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/requisitions/{id}/items', [RequisitionController::class, 'createItem'])->middleware([AuthMiddleware::class]);
Route::delete('api/v1/requisitions/{id}/items/{item_id}', [RequisitionController::class, 'deleteItem'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/requisitions/{id}/items/move', [RequisitionController::class, 'moveItems'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/requisitions/{id}/submit', [RequisitionController::class, 'submit'])->middleware([AuthMiddleware::class]);
// Rutas de cambio de estado (Máquina de Estados)
Route::post('api/v1/requisitions/{id}/approve', [RequisitionController::class, 'approve'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/requisitions/{id}/reject', [RequisitionController::class, 'reject'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/requisitions/{id}/cancel', [RequisitionController::class, 'cancel'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/requisitions/{id}/return-to-draft', [RequisitionController::class, 'returnToDraft'])->middleware([AuthMiddleware::class]);
// Ruta de eliminación
Route::delete('api/v1/requisitions/{id}', [RequisitionController::class, 'destroy'])->middleware([AuthMiddleware::class]);
// Ruta de PDF
Route::get('api/v1/requisitions/{id}/pdf', [RequisitionController::class, 'generatePdf'])->middleware([AuthMiddleware::class]);
// Obtener las partidas pendientes de compra de una requisición
Route::get('api/v1/requisitions/{id}/pending-items', [RequisitionController::class, 'getPendingItems'])->middleware([AuthMiddleware::class]);
// Guarda o actualiza la ficha técnica y precio objetivo de una partida que no existe en el catálogo maestro.
Route::post('api/v1/requisitions/special-specs', [RequisitionController::class, 'storeSpecialSpecs'])->middleware([AuthMiddleware::class]);

/**
 * ==============================================================================
 * RUTAS DE SOURCING
 * ==============================================================================
 */
// Lista principal de Negociaciones (Eventos)
Route::get('api/v1/sourcing/events', [SourcingController::class, 'index'])->middleware([AuthMiddleware::class]);
// Listar partidas aprobadas que no tienen evento (Para el Hub Inbox)
Route::get('api/v1/sourcing/pending-items', [SourcingController::class, 'getPendingItems'])->middleware([AuthMiddleware::class]);
// Crear evento
Route::post('api/v1/sourcing/events', [SourcingController::class, 'createEvent'])->middleware([AuthMiddleware::class]);
// Subir o reemplazar el PDF de referencia del evento
Route::post('api/v1/sourcing/events/{id}/document', [SourcingController::class, 'updateEventDocument'])->middleware([AuthMiddleware::class]);
// Obtener el Workspace completo del evento (Para la carga inicial de la pantalla de detalle)
Route::get('api/v1/sourcing/events/{id}/workspace', [SourcingController::class, 'showWorkspace'])->middleware([AuthMiddleware::class]);
// Obtener tabla comparativa
Route::get('api/v1/sourcing/comparison/{id}', [SourcingController::class, 'getComparison'])->middleware([AuthMiddleware::class]);
// Guardar nueva cotización (Inyecta archivo PDF)
Route::post('api/v1/sourcing/quotations', [SourcingController::class, 'addQuotation'])->middleware([AuthMiddleware::class]);
// Marca una cotización específica como la ganadora para una partida de sourcing. Actualiza automáticamente el precio negociado en la requisición original.
Route::post('api/v1/sourcing/quotations/{id}/select-winner', [SourcingController::class, 'selectWinner'])->middleware([AuthMiddleware::class]);
// Realiza el borrado lógico de una cotización de sourcing. DELETE /api/v1/sourcing/quotations/{id}
Route::delete('api/v1/sourcing/quotations/{id}', [SourcingController::class, 'deleteQuotation'])->middleware([AuthMiddleware::class]);
// Reemplaza los documentos (PDF / foto) de una cotización existente
Route::post('api/v1/sourcing/quotations/{id}/documents', [SourcingController::class, 'updateQuotationDocuments'])->middleware([AuthMiddleware::class]);
// Convierte una partida de sourcing en un artículo oficial del catálogo maestro. Requiere que previamente se haya seleccionado una cotización ganadora.
Route::post('api/v1/sourcing/promote-to-catalog', [SourcingController::class, 'promoteToCatalog'])->middleware([AuthMiddleware::class]);

/**
 * ==============================================================================
 * RUTAS DE ORDENES DE COMPRA
 * ==============================================================================
 */
// Crear Orden de Compra (a partir de una requisición)
Route::post('api/v1/purchase-orders', [PurchaseOrderController::class, 'store'])->middleware([AuthMiddleware::class]);
// Obtiene KPIs
Route::get('api/v1/purchase-orders/kpis', [PurchaseOrderController::class, 'getKpis'])->middleware([AuthMiddleware::class]);
// Obtener detalle de una OC específica
Route::get('api/v1/purchase-orders/{id}', [PurchaseOrderController::class, 'show'])->middleware([AuthMiddleware::class]);
// Listado de Órdenes de Compra con filtros
Route::get('api/v1/purchase-orders', [PurchaseOrderController::class, 'index'])->middleware([AuthMiddleware::class]);
// Rutas de cambio de estado (Máquina de Estados)
Route::post('api/v1/purchase-orders/{id}/transit', [PurchaseOrderController::class, 'transit'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/purchase-orders/{id}/cancel', [PurchaseOrderController::class, 'cancel'])->middleware([AuthMiddleware::class]);
// Ruta de PDF
Route::get('api/v1/purchase-orders/{id}/pdf', [PurchaseOrderController::class, 'generatePdf'])->middleware([AuthMiddleware::class]);

/**
 * ==============================================================================
 * RUTAS DE RECEPCIÓN DE INVENTARIO
 * ==============================================================================
 */
// Pendiente de recepción
Route::get('api/v1/purchase-orders/{id}/pending-reception', [InventoryReceptionController::class, 'getPendingItems'])->middleware([AuthMiddleware::class]);
// Recepción de mercancía
Route::post('api/v1/inventory-receptions', [InventoryReceptionController::class, 'store'])->middleware([AuthMiddleware::class]);

/**
 * ==============================================================================
 * RUTAS DE CUENTAS POR PAGAR
 * ==============================================================================
 */
// Listado de facturas
Route::get('api/v1/accounts-payable/invoices', [AccountsPayableInvoiceController::class, 'index'])->middleware([AuthMiddleware::class]);
// KPIs del Dashboard
Route::get('api/v1/accounts-payable/invoices/kpis', [AccountsPayableInvoiceController::class, 'getKpis'])->middleware([AuthMiddleware::class]);
// Liberación Manual de Factura
Route::get('api/v1/accounts-payable/invoices/override', [AccountsPayableInvoiceController::class, 'getKpis'])->middleware([AuthMiddleware::class]);

/**
 * ==============================================================================
 * RUTAS DE CATÁLOGOS
 * ==============================================================================
 */
// --- WAREHOUSE ---
// Almacenes
Route::get('api/v1/warehouses', [WarehouseController::class, 'index'])->middleware([AuthMiddleware::class]);

// --- CURRENCY ---
// Monedas
Route::get('api/v1/currencies', [CurrencyController::class, 'index'])->middleware([AuthMiddleware::class]);

// --- PRODUCT LINES ---
Route::get('api/v1/catalogs/product-lines', [Catalogo::class, 'productLines'])->middleware([AuthMiddleware::class]);

// -- PAYMENT METHODS --
Route::get('api/v1/catalogs/payment-methods', ['Catalogo', 'paymentMethods'])->middleware([AuthMiddleware::class]);

// -- BANCOS --
Route::get('api/v1/catalogs/bancos', ['Catalogo', 'bancos'])->middleware([AuthMiddleware::class]);

// -- Plantas
Route::get('api/v1/catalogs/plants', [Catalogo::class, 'plants'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/suppliers/{id}/plantas', [SupplierController::class, 'getPlantas'])->middleware([AuthMiddleware::class]);


/**
 * ==============================================================================
 * RUTAS DEL API RESTFUL SRM V1 (SERVICIOS JSON)
 * ==============================================================================
 */
// 1. RESUMEN / DASHBOARD
Route::get('api/v1/srm/dashboard/summary', [SrmController::class, 'getSummary'])->middleware([AuthMiddleware::class]);

// 2. EXPEDIENTE DIGITAL
Route::get('api/v1/srm/dossier', [SrmController::class, 'getDossier'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/srm/dossier/upload', [SrmController::class, 'uploadDocument'])->middleware([AuthMiddleware::class]);

// 3. ÓRDENES DE COMPRA
Route::get('api/v1/srm/purchase-orders', [SrmPurchaseOrderController::class, 'index'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/srm/purchase-orders/{id_oc}', [SrmPurchaseOrderController::class, 'show'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/srm/purchase-orders/{id}/pdf', [SrmPurchaseOrderController::class, 'generatePdf'])->middleware([AuthMiddleware::class]);

// 4. BUZÓN DE FACTURAS (XML/PDF)
Route::get('api/v1/srm/invoices', [SrmInvoiceController::class, 'index'])->middleware([AuthMiddleware::class]); // Historial de facturas subidas
Route::post('api/v1/srm/invoices/upload', [SrmInvoiceController::class, 'uploadInvoice'])->middleware([AuthMiddleware::class]); // Validación y carga de XML + PDF
// 5. GESTIÓN BANCARIA AUTOGESTIONABLE
Route::get('api/v1/srm/bank-accounts', [SrmController::class, 'getBankAccounts'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/srm/bank-accounts', [SrmController::class, 'storeBankAccount'])->middleware([AuthMiddleware::class]);
// Servicios
Route::get('api/v1/service-orders', [Srv_ordenesController::class, 'index'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-orders/kpis', [Srv_ordenesController::class, 'kpis'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-orders/catalogs', [Srv_ordenesController::class, 'catalogs'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-orders/supplies', [Srv_ordenesController::class, 'supplies'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-orders/vin-lookup/{vin}', [Srv_ordenesController::class, 'vinLookup'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-orders/by-vin/{vin}', [Srv_ordenesController::class, 'byVin'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-orders/checklists/{tipo}', [Srv_ordenesController::class, 'checklists'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-orders/evidences/{evId}/file', [Srv_ordenesController::class, 'downloadEvidence'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-orders', [Srv_ordenesController::class, 'store'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-orders/{id}', [Srv_ordenesController::class, 'show'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-orders/{id}/consumption', [Srv_ordenesController::class, 'consumption'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-orders/{id}/providers', [Srv_ordenesController::class, 'providers'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-orders/{id}/providers/{providerId}', [Srv_ordenesController::class, 'providerDetail'])->middleware([AuthMiddleware::class]);
Route::put('api/v1/service-orders/{id}', [Srv_ordenesController::class, 'update'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-orders/{id}/inspection', [Srv_ordenesController::class, 'inspect'])->middleware([AuthMiddleware::class]);
Route::put('api/v1/service-orders/{id}/scope', [Srv_ordenesController::class, 'saveScope'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-orders/{id}/submit', [Srv_ordenesController::class, 'submit'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-orders/{id}/approve', [Srv_ordenesController::class, 'approve'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-orders/{id}/reject', [Srv_ordenesController::class, 'reject'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-orders/{id}/start', [Srv_ordenesController::class, 'start'])->middleware([AuthMiddleware::class]);
Route::put('api/v1/service-orders/{id}/execution', [Srv_ordenesController::class, 'saveExecution'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-orders/{id}/extras', [Srv_ordenesController::class, 'requestExtra'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-orders/{id}/extras/{extraId}/approve', [Srv_ordenesController::class, 'approveExtra'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-orders/{id}/extras/{extraId}/reject', [Srv_ordenesController::class, 'rejectExtra'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-orders/{id}/send-to-quality', [Srv_ordenesController::class, 'sendToQuality'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-orders/{id}/quality', [Srv_ordenesController::class, 'qualityVerdict'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-orders/{id}/close', [Srv_ordenesController::class, 'close'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-orders/{id}/cancel', [Srv_ordenesController::class, 'cancel'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-orders/{id}/evidences', [Srv_ordenesController::class, 'storeEvidence'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-orders/{id}/evidences', [Srv_ordenesController::class, 'listEvidence'])->middleware([AuthMiddleware::class]);
// Servicios: catálogos
Route::get('api/v1/service-catalogs/types', [Srv_catalogosController::class, 'index'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-catalogs/types', [Srv_catalogosController::class, 'storeType'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-catalogs/types/{id}', [Srv_catalogosController::class, 'show'])->middleware([AuthMiddleware::class]);
Route::put('api/v1/service-catalogs/types/{id}', [Srv_catalogosController::class, 'updateType'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-catalogs/types/{id}/status', [Srv_catalogosController::class, 'typeStatus'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-catalogs/types/{id}/fields', [Srv_catalogosController::class, 'storeField'])->middleware([AuthMiddleware::class]);
Route::put('api/v1/service-catalogs/fields/{id}', [Srv_catalogosController::class, 'updateField'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-catalogs/fields/{id}/status', [Srv_catalogosController::class, 'fieldStatus'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-catalogs/types/{id}/checklist', [Srv_catalogosController::class, 'storeChecklistItem'])->middleware([AuthMiddleware::class]);
Route::put('api/v1/service-catalogs/checklist/{id}', [Srv_catalogosController::class, 'updateChecklistItem'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-catalogs/checklist/{id}/status', [Srv_catalogosController::class, 'checklistStatus'])->middleware([AuthMiddleware::class]);
// Servicios: proveedores
Route::get('api/v1/service-catalogs/provider-types', [Srv_catalogosController::class, 'providerTypes'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-catalogs/provider-types/{id}', [Srv_catalogosController::class, 'showProviderType'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-catalogs/provider-types', [Srv_catalogosController::class, 'storeProviderType'])->middleware([AuthMiddleware::class]);
Route::put('api/v1/service-catalogs/provider-types/{id}', [Srv_catalogosController::class, 'updateProviderType'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-catalogs/provider-types/{id}/status', [Srv_catalogosController::class, 'providerTypeStatus'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-catalogs/providers', [Srv_catalogosController::class, 'providers'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-catalogs/providers/{id}', [Srv_catalogosController::class, 'showProvider'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-catalogs/providers', [Srv_catalogosController::class, 'storeProvider'])->middleware([AuthMiddleware::class]);
Route::put('api/v1/service-catalogs/providers/{id}', [Srv_catalogosController::class, 'updateProvider'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-catalogs/providers/{id}/status', [Srv_catalogosController::class, 'providerStatus'])->middleware([AuthMiddleware::class]);
// Servicios: tarifas
Route::get('api/v1/service-rates/technicians', [Srv_tarifasController::class, 'index'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-rates/technicians/{id}/history', [Srv_tarifasController::class, 'history'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-rates/technicians', [Srv_tarifasController::class, 'store'])->middleware([AuthMiddleware::class]);
Route::put('api/v1/service-rates/technicians/{id}', [Srv_tarifasController::class, 'update'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-rates/technicians/{id}/status', [Srv_tarifasController::class, 'status'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-rates/periods', [Srv_tarifasController::class, 'periods'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-rates/periods/{id}/preview', [Srv_tarifasController::class, 'preview'])->middleware([AuthMiddleware::class]);
Route::put('api/v1/service-rates/periods/{id}', [Srv_tarifasController::class, 'updatePeriod'])->middleware([AuthMiddleware::class]);
// Servicios: catálogos de almacén
Route::get('api/v1/service-inventory/users', [Srv_inventarioController::class, 'users'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-inventory/warehouses', [Srv_inventarioController::class, 'warehouses'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-inventory/warehouses', [Srv_inventarioController::class, 'storeWarehouse'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-inventory/warehouses/{id}', [Srv_inventarioController::class, 'showWarehouse'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-inventory/warehouses/{id}/providers', [Srv_movimientosController::class, 'providers'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-inventory/warehouses/{id}/providers/{providerId}', [Srv_movimientosController::class, 'providerDetail'])->middleware([AuthMiddleware::class]);
Route::put('api/v1/service-inventory/warehouses/{id}', [Srv_inventarioController::class, 'updateWarehouse'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-inventory/warehouses/{id}/status', [Srv_inventarioController::class, 'warehouseStatus'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-inventory/warehouses/{id}/levels', [Srv_inventarioController::class, 'levels'])->middleware([AuthMiddleware::class]);
Route::put('api/v1/service-inventory/warehouses/{id}/levels/{insumoid}', [Srv_inventarioController::class, 'updateLevel'])->middleware([AuthMiddleware::class]);

Route::get('api/v1/service-inventory/units', [Srv_inventarioController::class, 'units'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-inventory/units', [Srv_inventarioController::class, 'storeUnit'])->middleware([AuthMiddleware::class]);
Route::put('api/v1/service-inventory/units/{id}', [Srv_inventarioController::class, 'updateUnit'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-inventory/units/{id}/status', [Srv_inventarioController::class, 'unitStatus'])->middleware([AuthMiddleware::class]);

Route::get('api/v1/service-inventory/supplies', [Srv_inventarioController::class, 'supplies'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-inventory/supplies', [Srv_inventarioController::class, 'storeSupply'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-inventory/supplies/{id}', [Srv_inventarioController::class, 'showSupply'])->middleware([AuthMiddleware::class]);
Route::put('api/v1/service-inventory/supplies/{id}', [Srv_inventarioController::class, 'updateSupply'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-inventory/supplies/{id}/status', [Srv_inventarioController::class, 'supplyStatus'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-inventory/supplies/{id}/conversions', [Srv_inventarioController::class, 'conversions'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-inventory/supplies/{id}/conversions', [Srv_inventarioController::class, 'storeConversion'])->middleware([AuthMiddleware::class]);
Route::put('api/v1/service-inventory/supplies/{id}/conversions/{unidadid}', [Srv_inventarioController::class, 'updateConversion'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-inventory/supplies/{id}/conversions/{unidadid}/status', [Srv_inventarioController::class, 'conversionStatus'])->middleware([AuthMiddleware::class]);

Route::get('api/v1/service-inventory/consumption-centers', [Srv_inventarioController::class, 'consumptionCenters'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-inventory/consumption-centers', [Srv_inventarioController::class, 'storeConsumptionCenter'])->middleware([AuthMiddleware::class]);
Route::put('api/v1/service-inventory/consumption-centers/{id}', [Srv_inventarioController::class, 'updateConsumptionCenter'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-inventory/consumption-centers/{id}/status', [Srv_inventarioController::class, 'consumptionCenterStatus'])->middleware([AuthMiddleware::class]);

Route::get('api/v1/service-inventory/reasons', [Srv_inventarioController::class, 'reasons'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-inventory/reasons', [Srv_inventarioController::class, 'storeReason'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-inventory/reasons/{id}/status', [Srv_inventarioController::class, 'reasonStatus'])->middleware([AuthMiddleware::class]);

Route::get('api/v1/service-inventory/parameters', [Srv_inventarioController::class, 'parameters'])->middleware([AuthMiddleware::class]);
Route::put('api/v1/service-inventory/parameters/{clave}', [Srv_inventarioController::class, 'updateParameter'])->middleware([AuthMiddleware::class]);

Route::get('api/v1/service-inventory/movements', [Srv_movimientosController::class, 'index'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-inventory/movements', [Srv_movimientosController::class, 'store'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-inventory/movements/{id}', [Srv_movimientosController::class, 'show'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-inventory/movements/{id}/reverse', [Srv_movimientosController::class, 'reverse'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-inventory/stock', [Srv_movimientosController::class, 'stock'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-inventory/kardex', [Srv_movimientosController::class, 'kardex'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-inventory/orders/{id}/outputs', [Srv_movimientosController::class, 'orderOutputs'])->middleware([AuthMiddleware::class]);

// Servicios: agenda del taller
Route::get('api/v1/service-schedule', [Srv_agendaController::class, 'index'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-schedule/pending', [Srv_agendaController::class, 'pending'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-schedule/catalogs', [Srv_agendaController::class, 'catalogs'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-schedule/activities/{id}/history', [Srv_agendaController::class, 'history'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-schedule/places', [Srv_agendaController::class, 'places'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-schedule/places', [Srv_agendaController::class, 'storePlace'])->middleware([AuthMiddleware::class]);
Route::put('api/v1/service-schedule/places/{id}', [Srv_agendaController::class, 'updatePlace'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-schedule/places/{id}/status', [Srv_agendaController::class, 'placeStatus'])->middleware([AuthMiddleware::class]);
Route::get('api/v1/service-schedule/segments/review', [Srv_agendaController::class, 'segments'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-schedule/segments/{id}/approve', [Srv_agendaController::class, 'approveSegment'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-schedule/segments/{id}/close', [Srv_agendaController::class, 'closeSegment'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-schedule/segments/{id}/correct', [Srv_agendaController::class, 'correctSegment'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-schedule', [Srv_agendaController::class, 'store'])->middleware([AuthMiddleware::class]);
Route::put('api/v1/service-schedule/{id}', [Srv_agendaController::class, 'update'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-schedule/{id}/remove', [Srv_agendaController::class, 'remove'])->middleware([AuthMiddleware::class]);
// Servicios: bandeja del técnico
Route::get('api/v1/service-tasks', [Srv_bandejaController::class, 'index'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-tasks/{id}/start', [Srv_bandejaController::class, 'start'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-tasks/{id}/pause', [Srv_bandejaController::class, 'pause'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-tasks/{id}/hold', [Srv_bandejaController::class, 'hold'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-tasks/{id}/resume', [Srv_bandejaController::class, 'resume'])->middleware([AuthMiddleware::class]);
Route::post('api/v1/service-tasks/{id}/finish', [Srv_bandejaController::class, 'finish'])->middleware([AuthMiddleware::class]);
?>