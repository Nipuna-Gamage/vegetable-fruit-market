<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use App\Livewire\Auth\Login;
use App\Livewire\Dashboard;
use App\Livewire\Pos\CreateSale;
use App\Livewire\Sales\SalesList;
use App\Livewire\Farmers\FarmerList;
use App\Livewire\Farmers\FarmerLedger;
use App\Livewire\Farmers\FarmerPayments;
use App\Livewire\Customers\CustomerList;
use App\Livewire\Customers\CustomerLedger;
use App\Livewire\Credit\CreditManagement;
use App\Livewire\Products\ProductList;
use App\Livewire\Products\CategoriesUnits;
use App\Livewire\Stock\ReceivingList;
use App\Livewire\Stock\CreateReceiving;
use App\Livewire\Stock\StockAdjustments;
use App\Livewire\Stock\UnweighedBatches;
use App\Livewire\Expenses\ExpenseList;
use App\Livewire\Reports\ReportIndex;
use App\Livewire\Treasury\BankRegister;
use App\Livewire\Treasury\CashBook;
use App\Livewire\Treasury\DailyCashClosingIndex;
use App\Http\Controllers\BackupDownloadController;
use App\Http\Controllers\ReportExportController;
use App\Livewire\Admin\DatabaseBackup;
use App\Livewire\Admin\ReceiptSettings;
use App\Livewire\Users\UserList;

// Guest Authentication
Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
});

// Authenticated Routes
Route::middleware('auth')->group(function () {
    Route::post('/logout', function () {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();
        return redirect()->route('login');
    })->name('logout');

    Route::get('/', Dashboard::class)
        ->middleware('permission:view dashboard')
        ->name('dashboard');

    Route::get('/pos', CreateSale::class)
        ->middleware('permission:manage pos')
        ->name('pos');

    Route::get('/pos/unweighed', CreateSale::class)
        ->middleware('permission:manage pos')
        ->name('pos.unweighed');

    Route::get('/sales', SalesList::class)
        ->middleware('permission:manage pos|void sales')
        ->name('sales.index');

    Route::middleware('permission:view customers')->group(function () {
        Route::get('/customers', CustomerList::class)->name('customers.index');
        Route::get('/customers/{customer}', CustomerLedger::class)->name('customers.show');
    });

    Route::middleware('permission:manage farmers')->group(function () {
        Route::get('/farmers', FarmerList::class)->name('farmers.index');
        Route::get('/farmers/{farmer}', FarmerLedger::class)->name('farmers.show');
    });

    Route::get('/farmer-payments', FarmerPayments::class)
        ->middleware('permission:manage farmer payments')
        ->name('farmers.payments');

    Route::middleware('permission:manage products')->group(function () {
        Route::get('/products', ProductList::class)->name('products.index');
        Route::get('/categories-units', CategoriesUnits::class)->name('categories-units');
    });

    Route::middleware('permission:manage stock')->group(function () {
        Route::get('/stock/receivings', ReceivingList::class)->name('stock.receivings');
        Route::get('/stock/receivings/create', CreateReceiving::class)->name('stock.receivings.create');
        Route::get('/stock/consignments', UnweighedBatches::class)->name('stock.consignments');
        Route::get('/stock/adjustments', StockAdjustments::class)->name('stock.adjustments');
    });

    Route::get('/expenses', ExpenseList::class)
        ->middleware('permission:manage expenses')
        ->name('expenses.index');

    Route::get('/credits', CreditManagement::class)
        ->middleware('permission:view customers|manage customers|manage farmers|manage farmer payments|manage pos')
        ->name('credits.index');

    Route::get('/cash-book', CashBook::class)
        ->middleware('permission:manage cash book')
        ->name('cash-book');

    Route::get('/cash-closing', DailyCashClosingIndex::class)
        ->middleware('permission:close daily cash')
        ->name('cash-closing');

    Route::get('/bank-register', BankRegister::class)
        ->middleware('permission:manage bank register')
        ->name('bank-register');

    Route::get('/reports', ReportIndex::class)
        ->middleware('permission:view reports')
        ->name('reports.index');

    Route::middleware('permission:export reports')->group(function () {
        Route::get('/reports/export/pdf', [ReportExportController::class, 'pdf'])->name('reports.export.pdf');
        Route::get('/reports/export/excel', [ReportExportController::class, 'excel'])->name('reports.export.excel');
    });

    Route::middleware('permission:manage users')->group(function () {
        Route::get('/users', UserList::class)->name('users.index');
    });

    Route::middleware('permission:manage backups')->group(function () {
        Route::get('/backups', DatabaseBackup::class)->name('backups.index');
        Route::get('/backups/download/{filename}', [BackupDownloadController::class, 'download'])
            ->where('filename', '[A-Za-z0-9._-]+')
            ->name('backups.download');
    });

    Route::get('/settings/receipt', ReceiptSettings::class)
        ->middleware('permission:manage settings|manage users')
        ->name('settings.receipt');
});
