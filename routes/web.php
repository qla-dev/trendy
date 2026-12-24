<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AiInboxController;
use App\Http\Controllers\AiInboxWhitelistController;
use App\Http\Controllers\AiTokenHistoryController;
use App\Http\Controllers\SaraAiController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\AppsController;
use App\Http\Controllers\MaterialsController;
use App\Http\Controllers\OperationsController;
use App\Http\Controllers\ProductsController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderAiScanController;
use App\Http\Controllers\OrderItemController;
use App\Http\Controllers\ReleasedMaterialDocumentController;
use App\Http\Controllers\WipReleaseDocumentController;
use App\Http\Controllers\ReleasedOperationDocumentController;
use App\Http\Controllers\FinishedGoodsReceiptDocumentController;
use App\Http\Controllers\WorkOrderController;
use App\Http\Controllers\WorkOrderClosingController;
use App\Http\Controllers\ScrapReceiptDocumentController;
use App\Http\Controllers\WorkOrderOrderItemLinkController;
use App\Http\Controllers\UserInterfaceController;
use App\Http\Controllers\CardsController;
use App\Http\Controllers\ComponentsController;
use App\Http\Controllers\ExtensionController;
use App\Http\Controllers\ExportPaymentDocumentController;
use App\Http\Controllers\PageLayoutController;
use App\Http\Controllers\FormsController;
use App\Http\Controllers\TableController;
use App\Http\Controllers\PagesController;
use App\Http\Controllers\MiscellaneousController;
use App\Http\Controllers\AuthenticationController;
use App\Http\Controllers\ChartsController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\CustomRoleController;
use App\Http\Controllers\ProductionPlanController;
use App\Http\Controllers\NfcCardController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

foreach (['about', 'privacy', 'terms', 'support', 'delete-account'] as $page) {
    Route::view('/'.$page, 'enalog.info', ['page' => $page])->name('enalog.'.$page);
}

require __DIR__ . '/cnc.php';

Route::get('ponude/{any?}', function () {
    $html = \Illuminate\Support\Facades\File::get(public_path('ponude/index.html'));
    $base = '<base href="'.e(url('ponude').'/').'">';

    return str_replace('<head>', '<head>'.$base, $html);
})->where('any', '.*');

Route::middleware('auth:web')->group(function () {
    Route::get('moj-profil', [UserController::class, 'profile'])->name('profile.show');
    Route::put('moj-profil', [UserController::class, 'updateProfile'])->name('profile.update');
    Route::post('moj-profil/povezivanje/{provider}', [\App\Http\Controllers\Api\AuthController::class, 'linkProfileMethod'])
        ->whereIn('provider', ['google', 'apple'])->middleware('throttle:10,1')->name('profile.social.link');
    Route::post('moj-profil/pantheon', [AuthenticationController::class, 'changePantheonDatabase'])
        ->name('profile.pantheon');
    Route::get('profil/{id}/pantheon-racun', [UserController::class, 'pantheonProfile'])->whereNumber('id')->name('profile.pantheon.account');
    Route::put('profil/{id}/pantheon-racun', [UserController::class, 'updatePantheonProfile'])->whereNumber('id')->name('profile.pantheon.account.update');
    Route::post('moj-profil/lozinka', [AuthenticationController::class, 'changeProfilePassword'])
        ->middleware('throttle:6,1')->name('profile.password');
    Route::get('cnc-ulaz', function (\Illuminate\Http\Request $request) {
        $user = $request->user();
        abort_unless($user->canAccessApplication('enalog') && !$user->hasRole(\App\Models\User::ROLE_SUPPLIER)
            && $user->availableCncProfile()?->aktivan, 403);

        return redirect()->away(url('ponude').'/');
    })->name('cnc.entry');
    Route::get('supplier/procurement', [\App\Http\Controllers\SupplierProcurementController::class,'index'])->name('supplier.index');
    Route::get('supplier/procurement/{id}', [\App\Http\Controllers\SupplierProcurementController::class,'show'])->name('supplier.show');
    Route::post('supplier/procurement/{id}/event', [\App\Http\Controllers\SupplierProcurementController::class,'event'])->name('supplier.event');
    Route::post('supplier/procurement/{id}/documents', [\App\Http\Controllers\SupplierProcurementController::class,'upload'])->name('supplier.upload');
    Route::get('supplier/procurement/{id}/documents/{documentId}', [\App\Http\Controllers\SupplierProcurementController::class,'download'])->name('supplier.download');
    // Main Page Route
    Route::get('/', [DashboardController::class, 'home'])->name('dashboard-ecommerce');

    Route::view('inventory/soon', 'content.miscellaneous.soon', [
        'soonTitle' => 'Skladišni alati stižu',
        'soonText' => 'Trenutno radimo na alatu koji će objediniti sve vaše zalihe, lokacije i pakete.'
    ])->name('inventory-soon');

    Route::view('drive/cloud-docs', 'content.miscellaneous.soon', [
        'soonTitle' => 'Cloud dokumentacija',
        'soonText' => 'TRENDY DRIVE čuva i dijeli dokumente u oblaku. Ova funkcionalnost stiže uskoro.'
    ])->name('cloud-docs');


    /* Route Dashboards */
    Route::group(['prefix' => 'dashboard'], function () {
        Route::get('analytics', [DashboardController::class, 'dashboardAnalytics'])->name('dashboard-analytics');
        Route::get('ecommerce', [DashboardController::class, 'dashboardEcommerce'])->name('dashboard-ecommerce');
    });
    /* Route Dashboards */

    /* Route Apps */
    Route::group(['prefix' => 'app'], function () {
        Route::prefix('sara-ai')->name('sara-ai.')->group(function () {
            Route::get('/', [SaraAiController::class, 'index'])->name('index');
            Route::get('frame', [SaraAiController::class, 'frame'])->name('frame');
            Route::get('mj2', [SaraAiController::class, 'mj2'])->middleware('throttle:12,1')->name('mj2');
            Route::get('conversations', [SaraAiController::class, 'conversations'])->name('conversations');
            Route::get('conversations/{conversationId}', [SaraAiController::class, 'conversation'])
                ->whereUuid('conversationId')->name('conversation');
            Route::post('chat', [SaraAiController::class, 'chat'])->middleware('throttle:12,1')->name('chat');
        });
        Route::middleware('can:vedo-preview')->group(function () {
            Route::get('invoice/preview/{id}/plan', [\App\Http\Controllers\WorkOrderPlanController::class, 'show'])->name('app-invoice-plan');
            Route::post('invoice/preview/{id}/plan', [\App\Http\Controllers\WorkOrderPlanController::class, 'update'])->name('app-invoice-plan-update');
            Route::post('invoice/preview/{id}/remainders', [\App\Http\Controllers\WorkOrderPlanController::class, 'remainder'])->name('app-invoice-remainders-update');
            Route::get('invoice/preview/{id}/readiness', [\App\Http\Controllers\WorkOrderPlanController::class, 'readiness'])->name('app-invoice-readiness');
            Route::get('invoice/preview/{id}/costs', [\App\Http\Controllers\WorkOrderCostController::class, 'show'])->name('app-invoice-costs');
            Route::post('invoice/preview/{id}/costs', [\App\Http\Controllers\WorkOrderCostController::class, 'update'])->name('app-invoice-costs-update');
            Route::get('invoice/preview/{id}/scrap', [\App\Http\Controllers\WorkOrderScrapController::class, 'show'])->name('app-invoice-scrap');
            Route::post('invoice/preview/{id}/scrap', [\App\Http\Controllers\WorkOrderScrapController::class, 'update'])->name('app-invoice-scrap-update');
        });
        Route::get('procurement/materials', [\App\Http\Controllers\ProcurementController::class, 'materials'])->name('app-procurement-materials');
        Route::match(['get','post'], 'procurement/ordering-options', [\App\Http\Controllers\ProcurementController::class, 'orderingOptions'])->name('app-procurement-ordering-options');
        Route::post('procurement/selection', [\App\Http\Controllers\ProcurementController::class,'selection'])->name('app-procurement-selection');
        Route::get('procurement/settings', [\App\Http\Controllers\ProcurementController::class,'settings'])->name('app-procurement-settings');
        Route::post('procurement/settings/accounts', [\App\Http\Controllers\ProcurementController::class,'bindSupplier'])->name('app-procurement-bind');
        Route::get('procurement/labels', [\App\Http\Controllers\ProcurementController::class,'labels'])->name('app-procurement-labels');
        Route::get('procurement/warehouse', [\App\Http\Controllers\ProcurementController::class,'index'])->name('app-procurement-warehouse');
        Route::post('procurement/create', [\App\Http\Controllers\ProcurementController::class, 'create'])->name('app-procurement-create');
        Route::get('procurement/create', [\App\Http\Controllers\ProcurementController::class, 'create'])->name('app-procurement-create-form');
        Route::get('procurement', [\App\Http\Controllers\ProcurementController::class, 'index'])->name('app-procurement');
        Route::post('procurement', [\App\Http\Controllers\ProcurementController::class, 'store'])->name('app-procurement-store');
        Route::get('procurement/{id}', [\App\Http\Controllers\ProcurementController::class, 'show'])->name('app-procurement-show');
        Route::get('procurement/{id}/print', [\App\Http\Controllers\ProcurementController::class, 'printOrder'])->name('app-procurement-print');
        Route::get('procurement/{id}/scan', [\App\Http\Controllers\ProcurementController::class, 'scan'])->name('app-procurement-scan');
        Route::post('procurement/{id}/scan', [\App\Http\Controllers\ProcurementController::class, 'scanReceive'])->name('app-procurement-scan-receive');
        Route::get('procurement/{id}/edit', [\App\Http\Controllers\ProcurementController::class,'edit'])->name('app-procurement-edit');
        Route::post('procurement/{id}/edit', [\App\Http\Controllers\ProcurementController::class,'update'])->name('app-procurement-update');
        Route::get('procurement/{id}/receive-form', [\App\Http\Controllers\ProcurementController::class,'receiveForm'])->name('app-procurement-receive-form');
        Route::post('procurement/{id}/documents', [\App\Http\Controllers\ProcurementController::class,'upload'])->name('app-procurement-upload');
        Route::get('procurement/{id}/documents/{documentId}', [\App\Http\Controllers\ProcurementController::class,'download'])->name('app-procurement-download');
        Route::post('procurement/{id}/complaints', [\App\Http\Controllers\ProcurementController::class,'complaint'])->name('app-procurement-complaint');
        Route::post('procurement/{id}/inspections', [\App\Http\Controllers\ProcurementController::class,'incomingInspection'])->name('app-procurement-inspection');
        Route::post('procurement/{id}/inspections/{inspectionId}', [\App\Http\Controllers\ProcurementController::class,'resolveIncomingInspection'])->name('app-procurement-inspection-resolve');
        Route::post('procurement/{id}/complaints/{complaintId}', [\App\Http\Controllers\ProcurementController::class,'resolveComplaint'])->name('app-procurement-complaint-status');
        Route::get('procurement/{id}/draft', [\App\Http\Controllers\ProcurementController::class,'draft'])->name('app-procurement-draft');
        Route::post('procurement/{id}/notices/read', [\App\Http\Controllers\ProcurementController::class,'acknowledge'])->name('app-procurement-notices-read');
        Route::post('procurement/{id}/receive', [\App\Http\Controllers\ProcurementController::class, 'receive'])->name('app-procurement-receive');
        Route::post('procurement/{id}/cancel', [\App\Http\Controllers\ProcurementController::class, 'cancel'])->name('app-procurement-cancel');
        Route::delete('procurement/{id}', [\App\Http\Controllers\ProcurementController::class, 'destroy'])->name('app-procurement-destroy');
        Route::post('procurement/{id}/confirm-inquiry', [\App\Http\Controllers\ProcurementController::class, 'confirmInquiry'])->name('app-procurement-confirm-inquiry');
        Route::post('procurement/{id}/sync', [\App\Http\Controllers\ProcurementController::class, 'sync'])->name('app-procurement-sync');
        Route::get('email', [AppsController::class, 'emailApp'])->name('app-email');
        Route::get('chat', [AppsController::class, 'chatApp'])->name('app-chat');
        Route::get('todo', [AppsController::class, 'todoApp'])->name('app-todo');
        Route::get('calendar', [AppsController::class, 'calendarApp'])->name('app-calendar');
        Route::get('kanban', [AppsController::class, 'kanbanApp'])->name('app-kanban');
        Route::get('invoice/list', [WorkOrderController::class, 'invoiceList'])->name('app-invoice-list');
        Route::delete('invoice/{id}', [WorkOrderController::class, 'destroyInvoice'])->name('app-invoice-destroy');
        Route::get('invoice/scan/lookup', [WorkOrderController::class, 'scanLookup'])->name('app-invoice-scan-lookup');
        Route::post('invoice/scan/{id}/transition', [WorkOrderController::class, 'transitionScannedWorkOrder'])->name('app-invoice-scan-transition');
        Route::get('invoice/scan/{id}/operations', [WorkOrderController::class, 'scannedWorkOrderOperations'])->name('app-invoice-scan-operations');
        Route::post('invoice/scan/{id}/operations/checkpoint', [WorkOrderController::class, 'checkpointScannedWorkOrderOperation'])->name('app-invoice-scan-operation-checkpoint');
        Route::post('invoice/preview/{id}/operations/complete', [WorkOrderController::class, 'markWorkOrderOperationFinished'])->name('app-invoice-operation-complete');
        Route::get('invoice/preview/{id}/operator-work', [WorkOrderController::class, 'operatorWorkState'])->name('app-invoice-operator-work');
        Route::post('invoice/preview/{id}/operator-work', [WorkOrderController::class, 'operatorWorkCommand'])->name('app-invoice-operator-work-command');
        Route::post('invoice/preview/{id}/operator-work/manual', [WorkOrderController::class, 'operatorWorkManual'])->name('app-invoice-operator-work-manual');
        Route::get('invoice/preview/{id}/quality', [WorkOrderController::class, 'qualityState'])->name('app-invoice-quality');
        Route::post('invoice/preview/{id}/quality', [WorkOrderController::class, 'qualityInspect'])->name('app-invoice-quality-inspect');
        Route::get('operator-work', [\App\Http\Controllers\OperatorWorkController::class, 'index'])->name('app-operator-work');
        Route::get('operator-work/data', [\App\Http\Controllers\OperatorWorkController::class, 'data'])->name('app-operator-work-data');
        Route::get('operator-work/holdups', [\App\Http\Controllers\OperatorWorkController::class, 'holdups'])->name('app-operator-work-holdups');
        Route::post('operator-work/intervals/{intervalId}/correct', [\App\Http\Controllers\OperatorWorkController::class, 'correct'])->name('app-operator-work-correct');
        Route::post('operator-work/workers', [\App\Http\Controllers\OperatorWorkController::class, 'linkWorker'])->name('app-operator-work-workers');
        Route::post('operator-work/machines', [\App\Http\Controllers\OperatorWorkController::class, 'machines'])->name('app-operator-work-machines');
        Route::post('invoice/scan/create', [WorkOrderController::class, 'createFromScan'])->name('app-invoice-scan-create');
        Route::get('invoice/preview/{id?}', [WorkOrderController::class, 'invoicePreview'])->name('app-invoice-preview');
        Route::post('invoice/preview/{id}/status', [WorkOrderController::class, 'updateInvoiceStatus'])->name('app-invoice-update-status');
        Route::post('invoice/preview/{id}/priority', [WorkOrderController::class, 'updateInvoicePriority'])->name('app-invoice-update-priority');
        Route::post('invoice/preview/{id}/note', [WorkOrderController::class, 'updateWorkOrderNote'])->name('app-invoice-update-note');
        Route::get('invoice/preview/{id}/protection-options', [WorkOrderController::class, 'workOrderProtectionOptions'])->name('app-invoice-protection-options');
        Route::post('invoice/preview/{id}/protection', [WorkOrderController::class, 'updateWorkOrderProtection'])->name('app-invoice-protection-update');
        Route::get('invoice/preview/{id}/department-options', [WorkOrderController::class, 'workOrderDepartmentOptions'])->name('app-invoice-department-options');
        Route::post('invoice/preview/{id}/department', [WorkOrderController::class, 'updateWorkOrderDepartment'])->name('app-invoice-department-update');
        Route::post('invoice/protection-options', [WorkOrderController::class, 'storeWorkOrderProtectionOption'])->name('app-invoice-protection-options-store');
        Route::get('protections', [WorkOrderController::class, 'protectionsIndex'])->name('app-protections');
        Route::middleware('can:vedo-preview')->group(function () {
            Route::get('protections/execution/data', [\App\Http\Controllers\ProtectionExecutionController::class, 'data'])->name('app-protection-execution-data');
            Route::get('protections/execution/providers', [\App\Http\Controllers\ProtectionExecutionController::class, 'providers'])->name('app-protection-execution-providers');
            Route::post('protections/execution/dispatch', [\App\Http\Controllers\ProtectionExecutionController::class, 'storeDispatch'])->name('app-protection-execution-dispatch');
            Route::post('protections/execution/return', [\App\Http\Controllers\ProtectionExecutionController::class, 'receive'])->name('app-protection-execution-return');
        });
        Route::get('protections/data', [WorkOrderController::class, 'protectionsData'])->name('app-protections-data');
        Route::put('protections/{code}', [WorkOrderController::class, 'updateProtectionOption'])->name('app-protections-update');
        Route::delete('protections/{code}', [WorkOrderController::class, 'destroyProtectionOption'])->name('app-protections-destroy');
        Route::get('invoice/preview/{id}/pantheon-workers', [WorkOrderClosingController::class, 'workers'])->name('app-invoice-pantheon-workers');
        Route::post('invoice/preview/{id}/close', [WorkOrderClosingController::class, 'close'])->name('app-invoice-close');
        Route::get('invoice/preview/{id}/measured-work', [WorkOrderClosingController::class, 'measuredWork'])->name('app-invoice-measured-work');
        Route::get('invoice/preview/{id}/products', [ProductsController::class, 'scannerIndex'])->name('app-invoice-products');
        Route::get('invoice/preview/{id}/bom', [WorkOrderController::class, 'workOrderBom'])->name('app-invoice-bom');
        Route::delete('invoice/preview/{id}/bom', [WorkOrderController::class, 'destroyWorkOrderBom'])->name('app-invoice-bom-destroy');
        Route::get('invoice/preview/{id}/all-materials', [MaterialsController::class, 'scannerIndex'])->name('app-invoice-all-materials');
        Route::get('invoice/preview/{id}/all-operations', [OperationsController::class, 'scannerIndex'])->name('app-invoice-all-operations');
        Route::get('invoice/preview/{id}/barcode-material', [WorkOrderController::class, 'barcodeMaterialLookup'])->name('app-invoice-barcode-material');
        Route::post('invoice/preview/{id}/planned-consumption', [WorkOrderController::class, 'storePlannedConsumption'])->name('app-invoice-planned-consumption');
        Route::post('invoice/preview/{id}/planned-consumption/update', [WorkOrderController::class, 'updatePlannedConsumptionItem'])->name('app-invoice-planned-consumption-update');
        Route::post('invoice/preview/{id}/planned-consumption/remove', [WorkOrderController::class, 'removePlannedConsumptionItem'])->name('app-invoice-planned-consumption-remove');
        Route::get('orders', [OrderController::class, 'ordersLinkageIndex'])->name('app-orders');
        Route::get('production/plan', [ProductionPlanController::class, 'index'])->name('app-production-plan');
        Route::middleware('can:vedo-preview')->group(function () {
            Route::get('production/plan/export-plan/data', [\App\Http\Controllers\ExportPlanController::class, 'data'])->name('app-export-plan-data');
            Route::get('production/plan/export-plan/excel', [\App\Http\Controllers\ExportPlanController::class, 'export'])->name('app-export-plan-excel');
            Route::post('production/plan/export-plan/packing', [\App\Http\Controllers\ExportPlanController::class, 'update'])->name('app-export-plan-packing');
        });
        Route::get('production/plan/data', [ProductionPlanController::class, 'data'])->name('app-production-plan-data');
        Route::get('production/plan/{id}/operations', [ProductionPlanController::class, 'operations'])->name('app-production-plan-operations');
        Route::post('production/plan/{id}/field', [ProductionPlanController::class, 'updateField'])->name('app-production-plan-field');
        Route::get('production/plan/export', [ProductionPlanController::class, 'export'])->name('app-production-plan-export');
        Route::post('orders', [OrderController::class, 'store'])->name('app-orders-store');
        Route::get('orders/data', [OrderController::class, 'ordersLinkageData'])->name('app-orders-data');
        Route::get('orders/positions', [OrderItemController::class, 'ordersLinkagePositions'])->name('app-orders-positions');
        Route::get('orders/work-orders', [WorkOrderOrderItemLinkController::class, 'ordersLinkageWorkOrders'])->name('app-orders-work-orders');
        Route::get('orders/radni-nalozi', [OrderController::class, 'ordersLinkageWorkOrdersApi'])->name('app-orders-radni-nalozi');
        Route::delete('orders', [OrderController::class, 'destroyLinkedOrder'])->name('app-orders-destroy');
        Route::get('orders/ai-inbox', [AiInboxController::class, 'index'])->name('app-order-ai-inbox');
        Route::get('orders/ai-inbox/statuses', [AiInboxController::class, 'statuses'])->name('app-order-ai-inbox-statuses');
        Route::post('orders/ai-inbox/refresh', [AiInboxController::class, 'refresh'])->name('app-order-ai-inbox-refresh');
        Route::get('orders/ai-scan', [OrderAiScanController::class, 'index'])->name('app-order-ai-scan');
        Route::post('orders/ai-scan/upload', [OrderAiScanController::class, 'store'])->name('app-order-ai-scan-upload');
        Route::get('orders/ai-scan/{scan}/source', [OrderAiScanController::class, 'source'])->name('app-order-ai-scan-source');
        Route::get('orders/ai-scan/{scan}/source/download', [OrderAiScanController::class, 'downloadSource'])->name('app-order-ai-scan-source-download');
        Route::get('orders/ai-scan/{scan}/status', [OrderAiScanController::class, 'status'])->name('app-order-ai-scan-status');
        Route::post('orders/ai-scan/{scan}/retry', [OrderAiScanController::class, 'retry'])->name('app-order-ai-scan-retry');
        Route::get('ai-tokens/history', [AiTokenHistoryController::class, 'index'])->name('app-ai-token-history');
        Route::get('ai-tokens/history/payment/{document}', ExportPaymentDocumentController::class)->name('app-ai-token-history-payment');
        Route::get('ai-tokens/history/statuses', [AiTokenHistoryController::class, 'statuses'])->name('app-ai-token-history-statuses');
        Route::post('ai-tokens/history/{scan}/retry', [AiTokenHistoryController::class, 'retry'])->name('app-ai-token-history-retry');
        Route::get('nfc-card', [NfcCardController::class, 'index'])->name('app-nfc-card');
        Route::post('nfc-card', [NfcCardController::class, 'store'])->name('app-nfc-card-store');
        Route::delete('nfc-card', [NfcCardController::class, 'destroy'])->name('app-nfc-card-destroy');
        Route::get('ai-assistant/whitelist', [AiInboxWhitelistController::class, 'index'])->name('app-ai-whitelist');
        Route::post('ai-assistant/whitelist', [AiInboxWhitelistController::class, 'store'])->name('app-ai-whitelist-store');
        Route::put('ai-assistant/whitelist/{entry}', [AiInboxWhitelistController::class, 'update'])->name('app-ai-whitelist-update');
        Route::patch('ai-assistant/whitelist/{entry}/toggle', [AiInboxWhitelistController::class, 'toggle'])->name('app-ai-whitelist-toggle');
        Route::delete('ai-assistant/whitelist/{entry}', [AiInboxWhitelistController::class, 'destroy'])->name('app-ai-whitelist-destroy');
        Route::get('documents/released-materials', [ReleasedMaterialDocumentController::class, 'index'])->name('app-released-material-documents');
        Route::get('documents/released-materials/data', [ReleasedMaterialDocumentController::class, 'data'])->name('app-released-material-documents-data');
        Route::delete('documents/released-materials', [ReleasedMaterialDocumentController::class, 'destroy'])->name('app-released-material-documents-destroy');
        Route::get('documents/wip-releases', [WipReleaseDocumentController::class, 'index'])->name('app-wip-release-documents');
        Route::get('documents/wip-releases/data', [WipReleaseDocumentController::class, 'data'])->name('app-wip-release-documents-data');
        Route::delete('documents/wip-releases', [WipReleaseDocumentController::class, 'destroy'])->name('app-wip-release-documents-destroy');
        Route::get('documents/released-operations', [ReleasedOperationDocumentController::class, 'index'])->name('app-released-operation-documents');
        Route::get('documents/released-operations/data', [ReleasedOperationDocumentController::class, 'data'])->name('app-released-operation-documents-data');
        Route::delete('documents/released-operations', [ReleasedOperationDocumentController::class, 'destroy'])->name('app-released-operation-documents-destroy');
        Route::get('documents/finished-goods-receipts', [FinishedGoodsReceiptDocumentController::class, 'index'])->name('app-finished-goods-receipt-documents');
        Route::get('documents/finished-goods-receipts/data', [FinishedGoodsReceiptDocumentController::class, 'data'])->name('app-finished-goods-receipt-documents-data');
        Route::delete('documents/finished-goods-receipts', [FinishedGoodsReceiptDocumentController::class, 'destroy'])->name('app-finished-goods-receipt-documents-destroy');
        Route::get('documents/scrap-receipts', [ScrapReceiptDocumentController::class, 'index'])->name('app-scrap-receipt-documents');
        Route::get('documents/scrap-receipts/data', [ScrapReceiptDocumentController::class, 'data'])->name('app-scrap-receipt-documents-data');
        Route::delete('documents/scrap-receipts', [ScrapReceiptDocumentController::class, 'destroy'])->name('app-scrap-receipt-documents-destroy');
        Route::get('stock', [MaterialsController::class, 'stockIndex'])->name('app-stock');
        Route::get('stock/data', [MaterialsController::class, 'stockData'])->name('app-stock-data');
        Route::post('materials', [MaterialsController::class, 'storeMaterial'])->name('app-materials-store');
        Route::delete('materials', [MaterialsController::class, 'destroyMaterial'])->name('app-materials-destroy');
        Route::get('barcode-generator', [MaterialsController::class, 'barcodeGenerator'])->name('app-barcode-generator');
        Route::get('barcode-generator/data', [MaterialsController::class, 'barcodeGeneratorData'])->name('app-barcode-generator-data');
        Route::post('materials/stock/bulk-adjust', [MaterialsController::class, 'bulkAdjustStock'])->name('app-materials-stock-bulk-adjust');
        Route::get('invoice/edit', [AppsController::class, 'invoice_edit'])->name('app-invoice-edit');
        Route::get('invoice/add', [AppsController::class, 'invoice_add'])->name('app-invoice-add');
        Route::get('invoice/print/{id?}', [WorkOrderController::class, 'invoicePrint'])->name('app-invoice-print');

        Route::get('ecommerce/shop', [AppsController::class, 'ecommerce_shop'])->name('app-ecommerce-shop');
        Route::get('ecommerce/details', [AppsController::class, 'ecommerce_details'])->name('app-ecommerce-details');
        Route::get('ecommerce/wishlist', [AppsController::class, 'ecommerce_wishlist'])->name('app-ecommerce-wishlist');
        Route::get('ecommerce/checkout', [AppsController::class, 'ecommerce_checkout'])->name('app-ecommerce-checkout');
        Route::get('file-manager', [AppsController::class, 'file_manager'])->name('app-file-manager');
        Route::get('access-roles', [AppsController::class, 'access_roles'])->name('app-access-roles');
        Route::get('access-permission', [AppsController::class, 'access_permission'])->name('app-access-permission');
        Route::get('user/list', [UserController::class, 'index'])->name('app-user-list');
        Route::get('user/{user}/permisije', [\App\Http\Controllers\Cnc\CncPermissionsController::class, 'edit'])
            ->whereNumber('user')->name('app-user-permissions');
        Route::put('user/{user}/permisije', [\App\Http\Controllers\Cnc\CncPermissionsController::class, 'update'])
            ->whereNumber('user')->name('app-user-permissions.update');
        Route::get('roles', [CustomRoleController::class, 'index'])->name('app-role-list');
        Route::post('user/roles', [CustomRoleController::class, 'store'])->name('app-user-roles-store');
        Route::put('roles/{key}', [CustomRoleController::class, 'update'])->name('app-role-update');
        Route::delete('roles/{key}', [CustomRoleController::class, 'destroy'])->name('app-role-destroy');
        Route::get('user/create', [UserController::class, 'create'])->name('app-user-create');
        Route::post('user/store', [UserController::class, 'store'])->name('app-user-store');
        Route::patch('user/{id}/role', [UserController::class, 'updateRole'])->name('app-user-update-role');
        Route::get('user/{id}', [UserController::class, 'show'])->name('app-user-show');
        Route::get('user/{id}/edit', [UserController::class, 'edit'])->name('app-user-edit');
        Route::put('user/{id}', [UserController::class, 'update'])->name('app-user-update');
        Route::delete('user/{id}', [UserController::class, 'destroy'])->name('app-user-destroy');
        Route::get('user/view/account', fn () => redirect()->route('profile.show'));
        Route::get('user/view/account/{id}', [UserController::class, 'viewAccount'])->name('app-user-view-account');
        Route::get('user/view/billing', fn () => redirect()->route('profile.show'))->name('app-user-view-billing');
        foreach (['security', 'notifications', 'connections'] as $tab) {
            Route::get('user/view/' . $tab, fn () => redirect()->route('profile.show', ['tab' => $tab]))
                ->name('app-user-view-' . $tab);
        }
    });
    /* Route Apps */

    /* Route UI */
    Route::group(['prefix' => 'ui'], function () {
        Route::get('typography', [UserInterfaceController::class, 'typography'])->name('ui-typography');
    });
    /* Route UI */

    /* Route Icons */
    Route::group(['prefix' => 'icons'], function () {
        Route::get('feather', [UserInterfaceController::class, 'icons_feather'])->name('icons-feather');
    });
    /* Route Icons */

    /* Route Cards */
    Route::group(['prefix' => 'card'], function () {
        Route::get('basic', [CardsController::class, 'card_basic'])->name('card-basic');
        Route::get('advance', [CardsController::class, 'card_advance'])->name('card-advance');
        Route::get('statistics', [CardsController::class, 'card_statistics'])->name('card-statistics');
        Route::get('analytics', [CardsController::class, 'card_analytics'])->name('card-analytics');
        Route::get('actions', [CardsController::class, 'card_actions'])->name('card-actions');
    });
    /* Route Cards */

    /* Route Components */
    Route::group(['prefix' => 'component'], function () {
        Route::get('accordion', [ComponentsController::class, 'accordion'])->name('component-accordion');
        Route::get('alert', [ComponentsController::class, 'alert'])->name('component-alert');
        Route::get('avatar', [ComponentsController::class, 'avatar'])->name('component-avatar');
        Route::get('badges', [ComponentsController::class, 'badges'])->name('component-badges');
        Route::get('breadcrumbs', [ComponentsController::class, 'breadcrumbs'])->name('component-breadcrumbs');
        Route::get('buttons', [ComponentsController::class, 'buttons'])->name('component-buttons');
        Route::get('carousel', [ComponentsController::class, 'carousel'])->name('component-carousel');
        Route::get('collapse', [ComponentsController::class, 'collapse'])->name('component-collapse');
        Route::get('divider', [ComponentsController::class, 'divider'])->name('component-divider');
        Route::get('dropdowns', [ComponentsController::class, 'dropdowns'])->name('component-dropdowns');
        Route::get('list-group', [ComponentsController::class, 'list_group'])->name('component-list-group');
        Route::get('modals', [ComponentsController::class, 'modals'])->name('component-modals');
        Route::get('pagination', [ComponentsController::class, 'pagination'])->name('component-pagination');
        Route::get('navs', [ComponentsController::class, 'navs'])->name('component-navs');
        Route::get('offcanvas', [ComponentsController::class, 'offcanvas'])->name('component-offcanvas');
        Route::get('tabs', [ComponentsController::class, 'tabs'])->name('component-tabs');
        Route::get('timeline', [ComponentsController::class, 'timeline'])->name('component-timeline');
        Route::get('pills', [ComponentsController::class, 'pills'])->name('component-pills');
        Route::get('tooltips', [ComponentsController::class, 'tooltips'])->name('component-tooltips');
        Route::get('popovers', [ComponentsController::class, 'popovers'])->name('component-popovers');
        Route::get('pill-badges', [ComponentsController::class, 'pill_badges'])->name('component-pill-badges');
        Route::get('progress', [ComponentsController::class, 'progress'])->name('component-progress');
        Route::get('spinner', [ComponentsController::class, 'spinner'])->name('component-spinner');
        Route::get('toast', [ComponentsController::class, 'toast'])->name('component-bs-toast');
    });
    /* Route Components */

    /* Route Extensions */
    Route::group(['prefix' => 'ext-component'], function () {
        Route::get('sweet-alerts', [ExtensionController::class, 'sweet_alert'])->name('ext-component-sweet-alerts');
        Route::get('block-ui', [ExtensionController::class, 'block_ui'])->name('ext-component-block-ui');
        Route::get('toastr', [ExtensionController::class, 'toastr'])->name('ext-component-toastr');
        Route::get('sliders', [ExtensionController::class, 'sliders'])->name('ext-component-sliders');
        Route::get('drag-drop', [ExtensionController::class, 'drag_drop'])->name('ext-component-drag-drop');
        Route::get('tour', [ExtensionController::class, 'tour'])->name('ext-component-tour');
        Route::get('clipboard', [ExtensionController::class, 'clipboard'])->name('ext-component-clipboard');
        Route::get('plyr', [ExtensionController::class, 'plyr'])->name('ext-component-plyr');
        Route::get('context-menu', [ExtensionController::class, 'context_menu'])->name('ext-component-context-menu');
        Route::get('swiper', [ExtensionController::class, 'swiper'])->name('ext-component-swiper');
        Route::get('tree', [ExtensionController::class, 'tree'])->name('ext-component-tree');
        Route::get('ratings', [ExtensionController::class, 'ratings'])->name('ext-component-ratings');
        Route::get('locale', [ExtensionController::class, 'locale'])->name('ext-component-locale');
    });
    /* Route Extensions */

    /* Route Page Layouts */
    Route::group(['prefix' => 'page-layouts'], function () {
        Route::get('collapsed-menu', [PageLayoutController::class, 'layout_collapsed_menu'])->name('layout-collapsed-menu');
        Route::get('full', [PageLayoutController::class, 'layout_full'])->name('layout-full');
        Route::get('without-menu', [PageLayoutController::class, 'layout_without_menu'])->name('layout-without-menu');
        Route::get('empty', [PageLayoutController::class, 'layout_empty'])->name('layout-empty');
        Route::get('blank', [PageLayoutController::class, 'layout_blank'])->name('layout-blank');
    });
    /* Route Page Layouts */

    /* Route Forms */
    Route::group(['prefix' => 'form'], function () {
        Route::get('input', [FormsController::class, 'input'])->name('form-input');
        Route::get('input-groups', [FormsController::class, 'input_groups'])->name('form-input-groups');
        Route::get('input-mask', [FormsController::class, 'input_mask'])->name('form-input-mask');
        Route::get('textarea', [FormsController::class, 'textarea'])->name('form-textarea');
        Route::get('checkbox', [FormsController::class, 'checkbox'])->name('form-checkbox');
        Route::get('radio', [FormsController::class, 'radio'])->name('form-radio');
        Route::get('custom-options', [FormsController::class, 'custom_options'])->name('form-custom-options');
        Route::get('switch', [FormsController::class, 'switch'])->name('form-switch');
        Route::get('select', [FormsController::class, 'select'])->name('form-select');
        Route::get('number-input', [FormsController::class, 'number_input'])->name('form-number-input');
        Route::get('file-uploader', [FormsController::class, 'file_uploader'])->name('form-file-uploader');
        Route::get('quill-editor', [FormsController::class, 'quill_editor'])->name('form-quill-editor');
        Route::get('date-time-picker', [FormsController::class, 'date_time_picker'])->name('form-date-time-picker');
        Route::get('layout', [FormsController::class, 'layouts'])->name('form-layout');
        Route::get('wizard', [FormsController::class, 'wizard'])->name('form-wizard');
        Route::get('validation', [FormsController::class, 'validation'])->name('form-validation');
        Route::get('repeater', [FormsController::class, 'form_repeater'])->name('form-repeater');
    });
    /* Route Forms */

    /* Route Tables */
    Route::group(['prefix' => 'table'], function () {
        Route::get('', [TableController::class, 'table'])->name('table');
        Route::get('datatable/basic', [TableController::class, 'datatable_basic'])->name('datatable-basic');
        Route::get('datatable/advance', [TableController::class, 'datatable_advance'])->name('datatable-advance');
    });
    /* Route Tables */

    /* Route Pages */
    Route::group(['prefix' => 'page'], function () {
        Route::get('account-settings-account', [PagesController::class, 'account_settings_account'])->name('page-account-settings-account');
        Route::get('account-settings-security', [PagesController::class, 'account_settings_security'])->name('page-account-settings-security');
        Route::get('account-settings-billing', [PagesController::class, 'account_settings_billing'])->name('page-account-settings-billing');
        Route::get('account-settings-notifications', [PagesController::class, 'account_settings_notifications'])->name('page-account-settings-notifications');
        Route::get('account-settings-connections', [PagesController::class, 'account_settings_connections'])->name('page-account-settings-connections');
        Route::get('profile', [PagesController::class, 'profile'])->name('page-profile');
        Route::get('faq', [PagesController::class, 'faq'])->name('page-faq');
        Route::get('knowledge-base', [PagesController::class, 'knowledge_base'])->name('page-knowledge-base');
        Route::get('knowledge-base/category', [PagesController::class, 'kb_category'])->name('page-knowledge-base');
        Route::get('knowledge-base/category/question', [PagesController::class, 'kb_question'])->name('page-knowledge-base');
        Route::get('pricing', [PagesController::class, 'pricing'])->name('page-pricing');
        Route::get('api-key', [PagesController::class, 'api_key'])->name('page-api-key');
        Route::get('blog/list', [PagesController::class, 'blog_list'])->name('page-blog-list');
        Route::get('blog/detail', [PagesController::class, 'blog_detail'])->name('page-blog-detail');
        Route::get('blog/edit', [PagesController::class, 'blog_edit'])->name('page-blog-edit');

        // Miscellaneous Pages With Page Prefix
        Route::get('coming-soon', [MiscellaneousController::class, 'coming_soon'])->name('misc-coming-soon');
        Route::get('not-authorized', [MiscellaneousController::class, 'not_authorized'])->name('misc-not-authorized');
        Route::get('maintenance', [MiscellaneousController::class, 'maintenance'])->name('misc-maintenance');
        Route::get('license', [PagesController::class, 'license'])->name('page-license');
    });

    /* Modal Examples */
    Route::get('/modal-examples', [PagesController::class, 'modal_examples'])->name('modal-examples');

    /* Route Pages */
    Route::get('/error', [MiscellaneousController::class, 'error'])->name('error');

    /* Route Charts */
    Route::group(['prefix' => 'chart'], function () {
        Route::get('apex', [ChartsController::class, 'apex'])->name('chart-apex');
        Route::get('chartjs', [ChartsController::class, 'chartjs'])->name('chart-chartjs');
        Route::get('echarts', [ChartsController::class, 'echarts'])->name('chart-echarts');
    });
    /* Route Charts */

    // map leaflet
    Route::get('/maps/leaflet', [ChartsController::class, 'maps_leaflet'])->name('map-leaflet');

    // locale Route
    Route::get('lang/{locale}', [LanguageController::class, 'swap']);
});

/* Route Authentication Pages */
Route::group(['prefix' => 'auth'], function () {
    Route::middleware('guest:web')->group(function () {
        Route::get('login-basic', [AuthenticationController::class, 'login_basic'])->name('auth-login-basic');
        Route::get('login', [AuthenticationController::class, 'login_cover'])->name('auth-login-cover');
        Route::post('login', [AuthenticationController::class, 'login'])->name('auth.login');
        Route::get('register-basic', [AuthenticationController::class, 'register_basic'])->name('auth-register-basic');
        Route::get('register-cover', [AuthenticationController::class, 'register_cover'])->name('auth-register-cover');
        Route::get('forgot-password-basic', [AuthenticationController::class, 'forgot_password_basic'])->name('auth-forgot-password-basic');
        Route::get('forgot-password', [AuthenticationController::class, 'forgot_password_cover'])->name('auth-forgot-password-cover');
        Route::get('reset-password-basic', [AuthenticationController::class, 'reset_password_basic'])->name('auth-reset-password-basic');
        Route::get('reset-password-cover', [AuthenticationController::class, 'reset_password_cover'])->name('auth-reset-password-cover');
        Route::get('verify-email-basic', [AuthenticationController::class, 'verify_email_basic'])->name('auth-verify-email-basic');
        Route::get('verify-email-cover', [AuthenticationController::class, 'verify_email_cover'])->name('auth-verify-email-cover');
        Route::get('two-steps-basic', [AuthenticationController::class, 'two_steps_basic'])->name('auth-two-steps-basic');
        Route::get('two-steps-cover', [AuthenticationController::class, 'two_steps_cover'])->name('auth-two-steps-cover');
        Route::get('register-multisteps', [AuthenticationController::class, 'register_multi_steps'])->name('auth-register-multisteps');
        Route::get('lock-screen', [AuthenticationController::class, 'lock_screen'])->name('auth-lock_screen');
    });

    Route::post('logout', [AuthenticationController::class, 'logout'])->middleware('auth:web')->name('auth.logout');
});
/* Route Authentication Pages */
