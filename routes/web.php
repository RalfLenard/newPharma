<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DispenseController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\ItemNameController;
use App\Http\Controllers\StockCardController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\TransferController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)
    ->name('dashboard');

    Route::get('/item-names', [ItemNameController::class, 'index'])
        ->name('item-names.index');

    Route::post('/item-names', [ItemNameController::class, 'store'])
        ->name('item-names.store');

    Route::put('/item-names/{itemName}', [ItemNameController::class, 'update'])
        ->name('item-names.update');

    Route::delete('/item-names/{itemName}', [ItemNameController::class, 'destroy'])
        ->name('item-names.destroy');

    Route::get('/items', [ItemController::class, 'index'])
        ->name('items.index');

    Route::post('/items', [ItemController::class, 'store'])
        ->name('items.store');

    Route::get('/items/{item}', [ItemController::class, 'show'])
        ->name('items.show');

    Route::put('/items/{item}', [ItemController::class, 'update'])
        ->name('items.update');

    Route::delete('/items/{item}', [ItemController::class, 'destroy'])
        ->name('items.destroy');

    Route::patch('/items/{item}/restore', [ItemController::class, 'restore'])
        ->name('items.restore');

    Route::get('/transactions', [TransactionController::class, 'index'])
        ->name('transactions.index');

    Route::post('/transactions', [TransactionController::class, 'store'])
        ->name('transactions.store');

    Route::get('/transactions/{transaction}/edit', [TransactionController::class, 'edit'])
        ->name('transactions.edit');

    Route::put('/transactions/{transaction}', [TransactionController::class, 'update'])
        ->name('transactions.update');

    Route::delete('/transactions/{transaction}', [TransactionController::class, 'destroy'])
        ->name('transactions.destroy');

    // transfer
    Route::get('/transfers', [TransferController::class, 'index'])
        ->name('transfers.index');

    Route::post('/transfers', [TransferController::class, 'store'])
        ->name('transfers.store');

    Route::post('/transfers/print', [TransferController::class, 'print'])
        ->name('transfers.print');

    Route::get('/transfers/print-history', [TransferController::class, 'printHistory'])
        ->name('transfers.print-history');

    Route::get('/transfers/print/{referenceId}', [TransferController::class, 'reprint'])
        ->name('transfers.reprint');

    Route::delete('/transfers/print-history/{printTransfer}', [TransferController::class, 'destroyPrint'])
        ->name('transfers.destroy-print');

    Route::put('/transfers/{transfer}', [TransferController::class, 'update'])
        ->name('transfers.update');

    Route::delete('/transfers/{transfer}', [TransferController::class, 'destroy'])
        ->name('transfers.destroy');


    //dispense
     Route::get('/dispenses', [DispenseController::class, 'index'])
        ->name('dispenses.index');

    Route::post('/dispenses', [DispenseController::class, 'store'])
        ->name('dispenses.store');

    Route::get('/dispenses/item-report', [DispenseController::class, 'itemReport'])
        ->name('dispenses.item-report');

    Route::get('/dispenses/{dispense}/print', [DispenseController::class, 'print'])
        ->name('dispenses.print');

    Route::put('/dispenses/{dispense}', [DispenseController::class, 'update'])
        ->name('dispenses.update');

    Route::delete('/dispenses/{dispense}', [DispenseController::class, 'destroy'])
        ->name('dispenses.destroy');

    
    // stock card
    Route::get('/stock-cards', [StockCardController::class, 'index'])
        ->name('stock-cards.index');
    });


require __DIR__.'/settings.php';
