<?php

use App\Http\Controllers\AuditController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordChangeController;
use App\Http\Controllers\Auth\PasswordRequestController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\BarangController;
use App\Http\Controllers\BarangImportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\PenukaranController;
use App\Http\Controllers\PicController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StockAdjustmentController;
use App\Http\Controllers\StockCardController;
use App\Http\Controllers\StockInController;
use App\Http\Controllers\TeknisiController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WorkOrderController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RunDailyBackup;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');

Route::middleware(HandleInertiaRequests::class)->group(function (): void {
    Route::middleware('guest')->group(function (): void {
        Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
        Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
        Route::get('/lupa-password', [PasswordRequestController::class, 'create'])->name('password.request');
        Route::post('/lupa-password', [PasswordRequestController::class, 'store'])->name('password.request.store')->middleware('throttle:5,1');
    });

    Route::middleware(['auth', 'auth.session', 'active', 'password.changed', RunDailyBackup::class])->group(function (): void {
        Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
        Route::get('/ganti-password', [PasswordChangeController::class, 'edit'])->name('password.change');
        Route::put('/ganti-password', [PasswordChangeController::class, 'update'])->name('password.change.update');

        Route::get('/admin', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/admin/barang/export', [BarangController::class, 'export'])->name('barang.export')->middleware('can:manage-inventory');
        Route::prefix('/admin/barang/import')->name('barang.import')->middleware('can:manage-inventory')->group(function (): void {
            Route::get('/', [BarangImportController::class, 'show']);
            Route::get('/template', [BarangImportController::class, 'template'])->name('.template');
            Route::post('/', [BarangImportController::class, 'upload'])->name('.upload');
            Route::post('/save', [BarangImportController::class, 'save'])->name('.save');
            Route::delete('/', [BarangImportController::class, 'destroy'])->name('.delete');
        });
        Route::get('/admin/barang', [BarangController::class, 'index'])->name('barang.index');
        Route::get('/admin/barang/{barang}/kartu-stok', [StockCardController::class, 'show'])->name('barang.stock-card');
        Route::get('/admin/barang/{barang}/kartu-stok/export', [StockCardController::class, 'export'])->name('barang.stock-card.export')->middleware('can:manage-inventory');
        Route::get('/admin/pic', [PicController::class, 'index'])->name('pic.index');
        Route::get('/admin/teknisi', [TeknisiController::class, 'index'])->name('teknisi.index');

        Route::get('/admin/penukaran/export', [PenukaranController::class, 'export'])->name('penukaran.export')->middleware('can:manage-inventory');
        Route::get('/admin/penukaran', [PenukaranController::class, 'index'])->name('penukaran.index');
        Route::get('/admin/penukaran/create', [PenukaranController::class, 'create'])->name('penukaran.create');
        Route::get('/admin/penukaran/{penukaran}/print', [DocumentController::class, 'exchange'])->name('penukaran.print');
        Route::get('/admin/penukaran/{penukaran}/scrap/print', [DocumentController::class, 'scrap'])->name('penukaran.scrap.print');
        Route::get('/admin/penukaran/{penukaran}/foto-before', [DocumentController::class, 'before'])->name('penukaran.before');
        Route::post('/admin/penukaran/{penukaran}/reverse', [PenukaranController::class, 'reverse'])->name('penukaran.reverse')->middleware('can:manage-inventory');
        Route::get('/admin/penukaran/{penukaran}', [PenukaranController::class, 'show'])->name('penukaran.show');

        Route::get('/admin/wo/export', [WorkOrderController::class, 'export'])->name('wo.export')->middleware('can:manage-inventory');
        Route::get('/admin/wo', [WorkOrderController::class, 'index'])->name('wo.index');
        Route::get('/admin/wo/{workOrder}/print', [DocumentController::class, 'workOrder'])->name('wo.print');
        Route::get('/admin/wo/{workOrder}/hasil/print', [DocumentController::class, 'repairResult'])->name('wo.result.print');
        Route::get('/admin/wo/{workOrder}/foto-after/{photo}', [DocumentController::class, 'after'])->name('wo.after');
        Route::get('/admin/wo/{workOrder}', [WorkOrderController::class, 'show'])->name('wo.show');

        // Super Admin Only: Audit Trail, User Management, Database Backup
        Route::middleware('super_admin')->group(function (): void {
            Route::get('/admin/audit', [AuditController::class, 'index'])->name('audit.index');

            Route::get('/admin/backup/download', [BackupController::class, 'download'])->name('backup.download');
            Route::get('/admin/backup/files/{file}', [BackupController::class, 'file'])->name('backup.file');
            Route::get('/admin/backup', [BackupController::class, 'index'])->name('backup.index');
            Route::post('/admin/backup', [BackupController::class, 'store'])->name('backup.store');

            Route::get('/admin/users', [UserController::class, 'index'])->name('users.index');
            Route::post('/admin/users', [UserController::class, 'store'])->name('users.store');
            Route::put('/admin/users/{user}', [UserController::class, 'update'])->name('users.update');
            Route::post('/admin/users/{user}/temporary-password', [UserController::class, 'temporaryPassword'])->name('users.temporary-password');
            Route::delete('/admin/users/{user}', [UserController::class, 'toggleActive'])->name('users.delete');
        });

        Route::get('/admin/barang-masuk', [StockInController::class, 'index'])->name('stock-in.index');
        Route::middleware('can:manage-inventory')->group(function (): void {
            Route::get('/admin/barang-masuk/create', [StockInController::class, 'create'])->name('stock-in.create');
            Route::get('/admin/barang-masuk/export', [StockInController::class, 'export'])->name('stock-in.export');
            Route::post('/admin/barang-masuk', [StockInController::class, 'store'])->name('stock-in.store');
            Route::post('/admin/barang-masuk/{stockIn}/cancel', [StockInController::class, 'cancel'])->name('stock-in.cancel');
        });

        Route::get('/admin/penyesuaian-stok/export', [StockAdjustmentController::class, 'export'])->name('stock-adjustment.export')->middleware('can:manage-inventory');
        Route::get('/admin/penyesuaian-stok', [StockAdjustmentController::class, 'index'])->name('stock-adjustment.index');
        Route::post('/admin/penyesuaian-stok', [StockAdjustmentController::class, 'store'])->name('stock-adjustment.store')->middleware('can:manage-inventory');

        Route::get('/admin/laporan/export', [ReportController::class, 'export'])->name('report.export')->middleware('can:manage-inventory');
        Route::get('/admin/laporan', [ReportController::class, 'index'])->name('report.index');

        Route::get('/admin/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/admin/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::put('/admin/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');

        Route::post('/admin/barang', [BarangController::class, 'store'])->name('barang.store')->middleware('can:manage-inventory');
        Route::put('/admin/barang/{barang}', [BarangController::class, 'update'])->name('barang.update')->middleware('can:manage-inventory');
        Route::delete('/admin/barang/{barang}', [BarangController::class, 'destroy'])->name('barang.delete')->middleware('can:manage-inventory');
        Route::post('/admin/pic', [PicController::class, 'store'])->name('pic.store')->middleware('can:manage-inventory');
        Route::put('/admin/pic/{pic}', [PicController::class, 'update'])->name('pic.update')->middleware('can:manage-inventory');
        Route::delete('/admin/pic/{pic}', [PicController::class, 'destroy'])->name('pic.delete')->middleware('can:manage-inventory');
        Route::post('/admin/teknisi', [TeknisiController::class, 'store'])->name('teknisi.store')->middleware('can:manage-inventory');
        Route::put('/admin/teknisi/{teknisi}', [TeknisiController::class, 'update'])->name('teknisi.update')->middleware('can:manage-inventory');
        Route::delete('/admin/teknisi/{teknisi}', [TeknisiController::class, 'destroy'])->name('teknisi.delete')->middleware('can:manage-inventory');
        Route::post('/admin/penukaran', [PenukaranController::class, 'store'])->name('penukaran.store');
        Route::put('/admin/wo/{workOrder}', [WorkOrderController::class, 'update'])->name('wo.update')->middleware('can:manage-inventory');
        Route::post('/admin/wo/{workOrder}/start', [WorkOrderController::class, 'start'])->name('wo.start');
        Route::post('/admin/wo/{workOrder}/handover', [WorkOrderController::class, 'complete'])->name('wo.handover');
        Route::post('/admin/wo/{workOrder}/foto-after', [WorkOrderController::class, 'storePhotos'])->name('wo.foto_after.update');
        Route::delete('/admin/wo/{workOrder}/foto-after/{photo}', [WorkOrderController::class, 'destroyPhoto'])->name('wo.foto_after.delete');
    });
});
