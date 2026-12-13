<?php

use Illuminate\Support\Facades\Route;
use Modules\Solution\Http\Controllers\AdminSolutionController;
use Modules\Solution\Http\Controllers\CustomerOrderController;
use Modules\Solution\Http\Controllers\OrderChatController;

// Public Short Direct-Order Link (e.g. /s/cuci-sepatu) -> Auth/Register -> Auto-redirect to Order Form
Route::get('/s/{service:slug}', [CustomerOrderController::class, 'publicOrderLink'])
    ->middleware('app.active:solution')
    ->name('solution.public.order');

Route::middleware(['auth', 'verified', 'app.active:solution'])
    ->prefix('solution')
    ->name('solution.')
    ->group(function () {
        // Customer Storefront & Orders (Accessible to ALL verified Sirkelta users)
        Route::get('/', [CustomerOrderController::class, 'catalog'])->name('dashboard');
        Route::get('/catalog', [CustomerOrderController::class, 'catalog'])->name('catalog');
        Route::get('/services/{service:slug}/order', [CustomerOrderController::class, 'createOrder'])->name('orders.create');
        Route::post('/services/{service:slug}/order', [CustomerOrderController::class, 'storeOrder'])->name('orders.store');
        Route::post('/services/{service:slug}/start-chat', [CustomerOrderController::class, 'startChatOrder'])->name('orders.start-chat');
        Route::post('/shipping/estimate', [CustomerOrderController::class, 'estimateShipping'])->name('shipping.estimate');

        Route::get('/orders', [CustomerOrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}', [CustomerOrderController::class, 'show'])->name('orders.show');
        Route::post('/orders/{order}/submit-form', [CustomerOrderController::class, 'submitChatForm'])->name('orders.submit-form');
        Route::post('/orders/{order}/pay', [CustomerOrderController::class, 'pay'])->name('orders.pay');
        Route::post('/orders/{order}/verify-midtrans', [CustomerOrderController::class, 'verifyMidtrans'])->name('orders.verify-midtrans');
        Route::post('/orders/{order}/complete', [CustomerOrderController::class, 'completeOrder'])->name('orders.complete');
        Route::post('/orders/{order}/rating', [CustomerOrderController::class, 'rateOrder'])->name('orders.rate');
        Route::get('/orders/{order}/download', [CustomerOrderController::class, 'downloadDigitalProduct'])->name('orders.download');

        // Per-Transaction Live Chat (Customer & Admin)
        Route::get('/orders/{order}/messages', [OrderChatController::class, 'index'])->name('orders.messages.index');
        Route::post('/orders/{order}/messages', [OrderChatController::class, 'store'])->name('orders.messages.store');

        // Admin Solution Workspace (Superadmin & Admin Solution)
        Route::middleware('role:superadmin|admin_solution')
            ->prefix('admin')
            ->name('admin.')
            ->group(function () {
                Route::get('/orders', [AdminSolutionController::class, 'ordersIndex'])->name('orders.index');
                Route::get('/orders/{order}', [AdminSolutionController::class, 'orderShow'])->name('orders.show');
                Route::post('/orders/{order}/send-form', [AdminSolutionController::class, 'sendOrderFormToChat'])->name('orders.send-form');
                Route::post('/orders/{order}/step', [AdminSolutionController::class, 'advanceOrderStep'])->name('orders.step');
                Route::post('/orders/{order}/send-bill', [AdminSolutionController::class, 'sendPaymentBillToChat'])->name('orders.send-bill');
                Route::post('/orders/{order}/review', [AdminSolutionController::class, 'updateOrderReview'])->name('orders.review');
                Route::post('/orders/{order}/confirm-payment', [AdminSolutionController::class, 'confirmOrderPayment'])->name('orders.confirm-payment');

                Route::get('/services', [AdminSolutionController::class, 'servicesIndex'])->name('services.index');
                Route::post('/services', [AdminSolutionController::class, 'storeService'])->name('services.store');
                Route::post('/services/{service}', [AdminSolutionController::class, 'updateService'])->name('services.update');
                Route::delete('/services/{service}', [AdminSolutionController::class, 'destroyService'])->name('services.destroy');

                // Superadmin-only: Map Ongkir, Payment Rules & Private Sirkelta Keuangan Wallet Sync
                Route::middleware('role:superadmin')->group(function () {
                    Route::get('/settings', [AdminSolutionController::class, 'settings'])->name('settings');
                    Route::put('/settings', [AdminSolutionController::class, 'updateSettings'])->name('settings.update');
                });
            });
    });
