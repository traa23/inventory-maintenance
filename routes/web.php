<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InventoryDocumentController;
use App\Http\Controllers\InventoryPageController;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');

Route::middleware(HandleInertiaRequests::class)->group(function (): void {
    Route::middleware('guest')->group(function (): void {
        Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
        Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
    });

    Route::middleware(['auth', 'active'])->group(function (): void {
        Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

        Route::get('/admin', [InventoryPageController::class, 'dashboard'])->name('dashboard');
        Route::get('/admin/barang/export', [InventoryController::class, 'exportBarang'])->name('barang.export')->middleware('can:manage-inventory');
        Route::get('/admin/barang', [InventoryPageController::class, 'barangIndex'])->name('barang.index');
        Route::get('/admin/pic', [InventoryPageController::class, 'picIndex'])->name('pic.index');
        Route::get('/admin/teknisi', [InventoryPageController::class, 'teknisiIndex'])->name('teknisi.index');

        Route::get('/admin/penukaran/export', [InventoryController::class, 'exportPenukaran'])->name('penukaran.export')->middleware('can:manage-inventory');
        Route::get('/admin/penukaran', [InventoryPageController::class, 'penukaranIndex'])->name('penukaran.index');
        Route::get('/admin/penukaran/create', [InventoryPageController::class, 'penukaranCreate'])->name('penukaran.create');
        Route::get('/admin/penukaran/{penukaran}/print', [InventoryDocumentController::class, 'exchange'])->name('penukaran.print');
        Route::get('/admin/penukaran/{penukaran}/scrap/print', [InventoryDocumentController::class, 'scrap'])->name('penukaran.scrap.print');
        Route::get('/admin/penukaran/{penukaran}/foto-before', [InventoryDocumentController::class, 'before'])->name('penukaran.before');
        Route::post('/admin/penukaran/{penukaran}/reverse', [InventoryController::class, 'reversePenukaran'])->name('penukaran.reverse')->middleware('can:manage-inventory');
        Route::get('/admin/penukaran/{penukaran}', [InventoryPageController::class, 'penukaranShow'])->name('penukaran.show');

        Route::get('/admin/wo/export', [InventoryController::class, 'exportWorkOrder'])->name('wo.export')->middleware('can:manage-inventory');
        Route::get('/admin/wo', [InventoryPageController::class, 'woIndex'])->name('wo.index');
        Route::get('/admin/wo/{workOrder}/print', [InventoryDocumentController::class, 'workOrder'])->name('wo.print');
        Route::get('/admin/wo/{workOrder}/hasil/print', [InventoryDocumentController::class, 'repairResult'])->name('wo.result.print');
        Route::get('/admin/wo/{workOrder}/foto-after/{photo}', [InventoryDocumentController::class, 'after'])->name('wo.after');
        Route::get('/admin/wo/{workOrder}', [InventoryPageController::class, 'woShow'])->name('wo.show');

        // Super Admin Only: Audit Trail, User Management, Database Backup
        Route::middleware('super_admin')->group(function (): void {
            Route::get('/admin/audit', [InventoryPageController::class, 'audit'])->name('audit.index');

            Route::get('/admin/backup/download', [InventoryController::class, 'downloadBackup'])->name('backup.download');
            Route::get('/admin/backup', [InventoryPageController::class, 'backupIndex'])->name('backup.index');

            Route::get('/admin/users', [InventoryPageController::class, 'userIndex'])->name('users.index');
            Route::post('/admin/users', [InventoryController::class, 'storeUser'])->name('users.store');
            Route::put('/admin/users/{user}', [InventoryController::class, 'updateUser'])->name('users.update');
            Route::delete('/admin/users/{user}', [InventoryController::class, 'deleteUser'])->name('users.delete');
        });

        Route::get('/admin/penyesuaian-stok/export', [InventoryController::class, 'exportStockAdjustment'])->name('stock-adjustment.export')->middleware('can:manage-inventory');
        Route::get('/admin/penyesuaian-stok', [InventoryPageController::class, 'stockAdjustmentIndex'])->name('stock-adjustment.index');
        Route::post('/admin/penyesuaian-stok', [InventoryController::class, 'storeStockAdjustment'])->name('stock-adjustment.store')->middleware('can:manage-inventory');

        Route::get('/admin/laporan/export', [InventoryController::class, 'exportReport'])->name('report.export')->middleware('can:manage-inventory');
        Route::get('/admin/laporan', [InventoryPageController::class, 'reportIndex'])->name('report.index');

        Route::get('/admin/profile', [InventoryPageController::class, 'profileEdit'])->name('profile.edit');
        Route::put('/admin/profile', [InventoryController::class, 'updateProfile'])->name('profile.update');
        Route::put('/admin/profile/password', [InventoryController::class, 'updatePassword'])->name('profile.password.update');

        Route::post('/admin/barang', [InventoryController::class, 'storeBarang'])->name('barang.store')->middleware('can:manage-inventory');
        Route::put('/admin/barang/{barang}', [InventoryController::class, 'updateBarang'])->name('barang.update')->middleware('can:manage-inventory');
        Route::delete('/admin/barang/{barang}', [InventoryController::class, 'deleteBarang'])->name('barang.delete')->middleware('can:manage-inventory');
        Route::post('/admin/pic', [InventoryController::class, 'storePic'])->name('pic.store')->middleware('can:manage-inventory');
        Route::put('/admin/pic/{pic}', [InventoryController::class, 'updatePic'])->name('pic.update')->middleware('can:manage-inventory');
        Route::delete('/admin/pic/{pic}', [InventoryController::class, 'deletePic'])->name('pic.delete')->middleware('can:manage-inventory');
        Route::post('/admin/teknisi', [InventoryController::class, 'storeTeknisi'])->name('teknisi.store')->middleware('can:manage-inventory');
        Route::put('/admin/teknisi/{teknisi}', [InventoryController::class, 'updateTeknisi'])->name('teknisi.update')->middleware('can:manage-inventory');
        Route::delete('/admin/teknisi/{teknisi}', [InventoryController::class, 'deleteTeknisi'])->name('teknisi.delete')->middleware('can:manage-inventory');
        Route::post('/admin/penukaran', [InventoryController::class, 'storePenukaran'])->name('penukaran.store');
        Route::post('/admin/wo/{workOrder}/handover', [InventoryController::class, 'completeWorkOrder'])->name('wo.handover');
        Route::post('/admin/wo/{workOrder}/foto-after', [InventoryController::class, 'updateFotoAfter'])->name('wo.foto_after.update');
        Route::delete('/admin/wo/{workOrder}/foto-after/{photo}', [InventoryController::class, 'deleteFotoAfter'])->name('wo.foto_after.delete');
    });
});
