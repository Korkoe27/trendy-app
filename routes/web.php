<?php

use App\Http\Controllers\HubtelWebhookController;
use App\Http\Controllers\OnlineOrderController;
use App\Http\Controllers\OrderReceiptController;
use App\Http\Controllers\PaystackWebhookController;
use App\Http\Controllers\PinResetController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductImageController;
use App\Http\Controllers\UserAuthController;
use App\Livewire\Pages\Analytics;
use App\Livewire\Pages\CoinRequests;
use App\Livewire\Pages\CompletedOrders;
use App\Livewire\Pages\Dashboard;
use App\Livewire\Pages\DebtPayments;
use App\Livewire\Pages\Inventory;
use App\Livewire\Pages\Kitchen;
use App\Livewire\Pages\Logs;
use App\Livewire\Pages\Orders;
use App\Livewire\Pages\Products;
use App\Livewire\Pages\Settings;
use App\Livewire\Pages\SnookerCounts;
use App\Livewire\Pages\Spending;
use App\Livewire\Pages\StockMovements;
use App\Livewire\Pages\Stocks;
use App\Livewire\Pages\Suppliers;
use App\Livewire\Pages\Users;
use App\Livewire\Pages\WaiterMenu;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

// Route::get('/', function () {
//     return view('index');
// });

// Route::controller(ProductController::class)->group(function(){

// });

Route::middleware(['auth'])->group(function () {
    Route::get('/change-password', [UserAuthController::class, 'showChangePassword'])
        ->name('password.change');
    Route::post('/change-password', [UserAuthController::class, 'changePassword'])
        ->name('password.update');
});

Route::middleware(['auth', 'must.change.password'])->group(function () {

    // Log::info("Accessing protected routes");
    Route::get('/dashboard', Dashboard::class)->name('dashboard')->middleware('land.snooker');

    Route::get('orders', Orders::class)->name('orders')->middleware('permission:orders,view');

    Route::get('waiter-menu', WaiterMenu::class)->name('waiter-menu')->middleware('permission:orders,view');

    Route::get('completed-orders', CompletedOrders::class)->name('completed-orders')->middleware('permission:orders,view');

    Route::get('orders/{order}/receipt', [OrderReceiptController::class, 'show'])
        ->name('orders.receipt')
        ->middleware('permission:orders,view');

    Route::get('orders/{order}/bill', [OrderReceiptController::class, 'bill'])
        ->name('orders.bill')
        ->middleware('permission:orders,view');

    Route::get('kitchen', Kitchen::class)->name('kitchen')->middleware('permission:kitchen,view');

    Route::get('coin-requests', CoinRequests::class)->name('coin-requests')->middleware('permission:coin_requests,view');

    Route::get('snooker-count', SnookerCounts::class)->name('snooker-count');

    Route::get('products', Products::class)->name('products')->middleware('permission:products,view');

    Route::get('stocks', Stocks::class)->name('stocks')->middleware('permission:stocks,view');

    Route::get('suppliers', Suppliers::class)->name('suppliers')->middleware('permission:suppliers,view');

    Route::get('stock-movements', StockMovements::class)->name('stock-movements')->middleware('permission:stocks,modify');

    Route::get('inventory', Inventory::class)->name('inventory')->middleware('permission:inventory,create');

    // Personal settings (own name and PIN): open to every signed-in user, no module permission needed.
    Route::get('settings', Settings::class)->name('settings');

    Route::get('logs', Logs::class)->name('logs')->middleware('permission:logs,view');

    Route::get('expenses', Spending::class)->name('spending')->middleware('permission:expenses,view');

    Route::get('debt-payments', DebtPayments::class)->name('debt-payments')->middleware('permission:debt_payments,view');

    Route::get('users', Users::class)->name('users')->middleware('permission:users,view');

    Route::get('analytics', Analytics::class)->name('analytics')->middleware('permission:analytics,view');

});

Route::post('logout', [UserAuthController::class, 'destroy'])->name('logout');

Route::middleware(['guest'])->group(function () {
    Route::controller(UserAuthController::class)->group(function () {
        Route::get('login', 'login')->name('login');
        Route::post('signin', 'signin')->name('signin');
    });

    // Forgot PIN: phone -> SMS code -> new PIN
    Route::controller(PinResetController::class)->group(function () {
        Route::get('forgot-pin', 'showRequest')->name('pin.reset.request');
        Route::post('forgot-pin', 'sendCode')->name('pin.reset.send')->middleware('throttle:10,1');
        Route::get('forgot-pin/verify', 'showVerify')->name('pin.reset.verify');
        Route::post('forgot-pin/verify', 'reset')->name('pin.reset.update')->middleware('throttle:10,1');
    });
});

// Public welcome page at the root: no login. Staff sign in from the footer link.
Route::get('/', [OnlineOrderController::class, 'welcome'])->name('home');

// Menu pictures are public, stored in the database and cached by the browser for a year.
Route::get('products/{product}/image', [ProductImageController::class, 'show'])->name('products.image');

// Online ordering from home: no login. Customers pay by mobile money through Paystack.
Route::get('order', [OnlineOrderController::class, 'menu'])->name('online.menu');
Route::post('order/find', [OnlineOrderController::class, 'find'])->name('online.find')->middleware('throttle:20,1');
Route::post('order', [OnlineOrderController::class, 'store'])->name('online.store')->middleware('throttle:20,1');
Route::post('order/promo', [OnlineOrderController::class, 'promo'])->name('online.promo')->middleware('throttle:30,1');
Route::get('order/{code}', [OnlineOrderController::class, 'track'])->name('online.track')
    ->where('code', 'ONL-\d{4}-\d{5}')->middleware('throttle:60,1');
Route::post('order/{code}/reorder', [OnlineOrderController::class, 'reorder'])->name('online.reorder')
    ->where('code', 'ONL-\d{4}-\d{5}')->middleware('throttle:10,1');
Route::post('order/{code}/pay', [OnlineOrderController::class, 'pay'])->name('online.pay')
    ->where('code', 'ONL-\d{4}-\d{5}')->middleware('throttle:10,1');

// Paystack calls this when a payment changes. Signature-checked, so it is outside login and CSRF
// (bootstrap/app.php exempts webhooks/*).
Route::post('webhooks/paystack', PaystackWebhookController::class)->name('webhooks.paystack')->middleware('throttle:120,1');

// Hubtel calls this with the result of a mobile-money payment. Not behind login (Hubtel has no session);
// protected by the secret token in the URL and answers 404 while HUBTEL_PAYMENTS_ENABLED is off.
Route::post('webhooks/hubtel/payments/{token}', HubtelWebhookController::class)
    ->name('webhooks.hubtel.payments')
    ->middleware('throttle:120,1');
