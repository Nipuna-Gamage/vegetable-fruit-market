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
use App\Livewire\Products\ProductList;
use App\Livewire\Products\CategoriesUnits;
use App\Livewire\Stock\ReceivingList;
use App\Livewire\Stock\CreateReceiving;
use App\Livewire\Stock\StockAdjustments;
use App\Livewire\Expenses\ExpenseList;
use App\Livewire\Reports\ReportIndex;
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

    Route::get('/sales', SalesList::class)
        ->middleware('permission:manage pos|void sales')
        ->name('sales.index');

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
        Route::get('/stock/adjustments', StockAdjustments::class)->name('stock.adjustments');
    });

    Route::get('/expenses', ExpenseList::class)
        ->middleware('permission:manage expenses')
        ->name('expenses.index');

    Route::get('/reports', ReportIndex::class)
        ->middleware('permission:view reports')
        ->name('reports.index');

    Route::middleware('permission:manage users')->group(function () {
        Route::get('/users', UserList::class)->name('users.index');
    });
});
