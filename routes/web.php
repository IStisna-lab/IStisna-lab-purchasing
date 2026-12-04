<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CustomItemController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InventoryStockController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderWorkflowController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\SerahTerimaController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AuthController::class, 'showLogin'])->name('login');
Route::get('/login', [AuthController::class, 'showLogin']);
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.attempt');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::middleware('auth')->group(function () {

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Stok barang dari aplikasi inventory (read-only)
    Route::get('/inventory/stock', [InventoryStockController::class, 'show'])
        ->middleware('throttle:60,1')
        ->name('inventory.stock');
    Route::get('/inventory/catalog', [InventoryStockController::class, 'catalog'])
        ->middleware('throttle:60,1')
        ->name('inventory.catalog');

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.readAll');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');

    // Order CRUD
    Route::get('/order', [OrderController::class, 'index'])->name('order.index');
    Route::get('/order/export', [OrderController::class, 'export'])->name('order.export');
    Route::get('/order/print-rekap', [OrderController::class, 'printRekap'])->name('order.printRekap');
    Route::get('/cek-barang', [OrderController::class, 'cekBarang'])->name('order.cekbarang');
    Route::get('/cek-barang/{id}', [OrderController::class, 'cekBarangForm'])->name('order.cekbarang.form');
    Route::get('/cek-barang/{id}/print', [OrderController::class, 'printCekBarang'])->name('order.cekbarang.print');
    Route::post('/cek-barang/{id}/save', [OrderController::class, 'saveCekBarang'])->name('order.cekbarang.save');
    Route::get('/serah-terima', [SerahTerimaController::class, 'index'])->name('order.serahterima');
    Route::get('/serah-terima/{id}', [SerahTerimaController::class, 'form'])->name('order.serahterima.form');
    Route::get('/serah-terima/{id}/print', [SerahTerimaController::class, 'print'])->name('order.serahterima.print');
    Route::post('/serah-terima/{id}/konfirmasi', [SerahTerimaController::class, 'konfirmasi'])->name('order.serahterima.konfirmasi');
    Route::post('/serah-terima/{id}/sync-inventory', [SerahTerimaController::class, 'syncInventory'])->name('order.serahterima.syncInventory');
    Route::get('/order/create', [OrderController::class, 'create'])->name('order.create');
    Route::post('/order', [OrderController::class, 'store'])->name('order.store');
    Route::get('/order/{id}/edit', [OrderController::class, 'edit'])->name('order.edit');
    Route::get('/order/{id}/show', [OrderController::class, 'show'])->name('order.show');
    Route::get('/order/{id}/print', [OrderController::class, 'printOrder'])->name('order.print');
    Route::post('/order/{id}/update', [OrderController::class, 'update'])->name('order.update');
    Route::post('/order/{id}/delete', [OrderController::class, 'destroy'])->name('order.destroy');

    // Order Workflow
    Route::middleware('throttle:30,1')->group(function () {
        Route::post('/order/{id}/submit-to-gudang', [OrderWorkflowController::class, 'submitToGudang']);
        Route::post('/order/{id}/pic-approve', [OrderWorkflowController::class, 'picApprove']);
        Route::post('/order/{id}/pic-reject', [OrderWorkflowController::class, 'picReject']);
        Route::post('/order/{id}/items/{itemId}/gudang-approve', [OrderWorkflowController::class, 'approveItemGudang']);
        Route::post('/order/{id}/items/{itemId}/gudang-reject', [OrderWorkflowController::class, 'rejectItemGudang']);
        Route::post('/order/{id}/items/{itemId}/gudang-edit', [OrderWorkflowController::class, 'editItemGudang']);
        Route::post('/order/{id}/items/{itemId}/harga-deal', [OrderWorkflowController::class, 'updateHargaDeal']);
        Route::post('/order/{id}/items/{itemId}/undo-approve', [OrderWorkflowController::class, 'undoItemApproval']);
        Route::post('/order/{id}/items/purchasing-add', [OrderWorkflowController::class, 'addPurchasingItem']);
        Route::post('/order/{id}/finish-gudang', [OrderWorkflowController::class, 'finishGudang']);
        Route::post('/order/{id}/approve-purchasing', [OrderWorkflowController::class, 'approvePurchasing']);
        Route::post('/order/{id}/reject-purchasing', [OrderWorkflowController::class, 'rejectPurchasing']);
        Route::post('/order/{id}/send-to-finance', [OrderWorkflowController::class, 'sendToFinance']);
        Route::post('/order/{id}/approve-finance', [OrderWorkflowController::class, 'approveFinance']);
        Route::post('/order/{id}/reject-finance', [OrderWorkflowController::class, 'rejectFinance']);
    });

    // Supplier
    Route::get('/supplier', [SupplierController::class, 'index'])->name('supplier.index');
    Route::middleware('can:manage-supplier')->group(function () {
        Route::post('/supplier', [SupplierController::class, 'store'])->name('supplier.store');
        Route::post('/supplier/{id}/update', [SupplierController::class, 'update'])->name('supplier.update');
        Route::post('/supplier/{id}/delete', [SupplierController::class, 'destroy'])->name('supplier.destroy');
    });

    // Project (otomatis dari order bertipe "Project")
    Route::get('/project', [ProjectController::class, 'index'])->name('project.index');
    Route::get('/project/{name}/print', [ProjectController::class, 'print'])->where('name', '.*')->name('project.print');
    // Catch-all agar nama project yang mengandung spasi/slash tetap bisa dibuka.
    Route::get('/project/{name}', [ProjectController::class, 'show'])->where('name', '.*')->name('project.show');

    // Master Data (Admin only)
    Route::middleware('can:manage-master-data')->group(function () {
        Route::get('/user', [UserController::class, 'index'])->name('user.index');
        Route::post('/user', [UserController::class, 'store'])->name('user.store');
        Route::post('/user/{id}/update', [UserController::class, 'update'])->name('user.update');
        Route::get('/custom-items', [CustomItemController::class, 'index'])->name('custom-items.index');
        Route::post('/custom-items/{customItem}/update', [CustomItemController::class, 'update'])->name('custom-items.update');
        Route::post('/custom-items/{customItem}/delete', [CustomItemController::class, 'destroy'])->name('custom-items.destroy');
    });
});
