<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CashController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\PartyController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\StoreController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/tokens', [AuthController::class, 'tokens']);
        Route::delete('/auth/tokens/{token}', [AuthController::class, 'revokeToken']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::get('/stores', [StoreController::class, 'index']);
        Route::post('/stores/switch', [StoreController::class, 'switch']);

        Route::middleware('store')->group(function () {
            Route::get('/store', [StoreController::class, 'show']);
            Route::put('/store', [StoreController::class, 'update']);

            Route::get('/users', [UserController::class, 'index']);
            Route::post('/users', [UserController::class, 'store'])->middleware('permission:users.manage');
            Route::get('/users/{user}', [UserController::class, 'show']);
            Route::put('/users/{user}', [UserController::class, 'update'])->middleware('permission:users.manage');
            Route::delete('/users/{user}', [UserController::class, 'destroy'])->middleware('permission:users.manage');
            Route::get('/users/{user}/issuing-policy', [UserController::class, 'issuingPolicy']);
            Route::put('/users/{user}/issuing-policy', [UserController::class, 'updateIssuingPolicy'])->middleware('permission:policies.manage');

            Route::get('/roles', [RoleController::class, 'index']);
            Route::get('/roles/{role}/permissions', [RoleController::class, 'permissions']);
            Route::put('/roles/{role}/permissions', [RoleController::class, 'updatePermissions'])->middleware('permission:policies.manage');
            Route::put('/roles/{role}/issuing-policy', [RoleController::class, 'updatePolicy'])->middleware('permission:policies.manage');

            Route::get('/categories', [CatalogController::class, 'categories']);
            Route::post('/categories', [CatalogController::class, 'storeCategory'])->middleware('permission:catalog.manage');
            Route::put('/categories/{category}', [CatalogController::class, 'updateCategory'])->middleware('permission:catalog.manage');
            Route::delete('/categories/{category}', [CatalogController::class, 'destroyCategory'])->middleware('permission:catalog.manage');

            Route::get('/brands', [CatalogController::class, 'brands']);
            Route::post('/brands', [CatalogController::class, 'storeBrand'])->middleware('permission:catalog.manage');
            Route::put('/brands/{brand}', [CatalogController::class, 'updateBrand'])->middleware('permission:catalog.manage');
            Route::delete('/brands/{brand}', [CatalogController::class, 'destroyBrand'])->middleware('permission:catalog.manage');

            Route::get('/products', [CatalogController::class, 'products']);
            Route::post('/products', [CatalogController::class, 'storeProduct'])->middleware('permission:catalog.manage');
            Route::get('/products/{product}', [CatalogController::class, 'showProduct']);
            Route::put('/products/{product}', [CatalogController::class, 'updateProduct'])->middleware('permission:catalog.manage');
            Route::delete('/products/{product}', [CatalogController::class, 'destroyProduct'])->middleware('permission:catalog.manage');

            Route::get('/variants/lookup', [CatalogController::class, 'lookup']);
            Route::get('/variants', [CatalogController::class, 'variants']);
            Route::post('/variants', [CatalogController::class, 'storeVariant'])->middleware('permission:catalog.manage');
            Route::get('/variants/{variant}', [CatalogController::class, 'showVariant']);
            Route::put('/variants/{variant}', [CatalogController::class, 'updateVariant'])->middleware('permission:catalog.manage');
            Route::delete('/variants/{variant}', [CatalogController::class, 'destroyVariant'])->middleware('permission:catalog.manage');

            Route::get('/manufacturers', [PartyController::class, 'manufacturers']);
            Route::post('/manufacturers', [PartyController::class, 'storeManufacturer'])->middleware('permission:parties.manage');
            Route::get('/manufacturers/{manufacturer}', [PartyController::class, 'showManufacturer']);
            Route::put('/manufacturers/{manufacturer}', [PartyController::class, 'updateManufacturer'])->middleware('permission:parties.manage');
            Route::delete('/manufacturers/{manufacturer}', [PartyController::class, 'destroyManufacturer'])->middleware('permission:parties.manage');
            Route::get('/manufacturers/{manufacturer}/statement', [PartyController::class, 'manufacturerStatement']);

            Route::get('/customers', [PartyController::class, 'customers']);
            Route::post('/customers', [PartyController::class, 'storeCustomer'])->middleware('permission:parties.manage');
            Route::get('/customers/{customer}', [PartyController::class, 'showCustomer']);
            Route::put('/customers/{customer}', [PartyController::class, 'updateCustomer'])->middleware('permission:parties.manage');
            Route::delete('/customers/{customer}', [PartyController::class, 'destroyCustomer'])->middleware('permission:parties.manage');
            Route::get('/customers/{customer}/statement', [PartyController::class, 'customerStatement']);

            Route::get('/invoices', [InvoiceController::class, 'index']);
            Route::post('/invoices', [InvoiceController::class, 'store'])->middleware('idempotent');
            Route::get('/invoices/{invoice}', [InvoiceController::class, 'show']);
            Route::put('/invoices/{invoice}', [InvoiceController::class, 'update']);
            Route::delete('/invoices/{invoice}', [InvoiceController::class, 'destroy']);
            Route::post('/invoices/{invoice}/submit', [InvoiceController::class, 'submit'])->middleware('idempotent');
            Route::post('/invoices/{invoice}/approve', [InvoiceController::class, 'approve'])->middleware(['permission:invoices.approve', 'idempotent']);
            Route::post('/invoices/{invoice}/void', [InvoiceController::class, 'void'])->middleware(['permission:invoices.void', 'idempotent']);
            Route::post('/invoices/{invoice}/payments', [InvoiceController::class, 'payments'])->middleware(['permission:payments.create', 'idempotent']);

            Route::get('/cashboxes', [CashController::class, 'cashboxes']);
            Route::post('/cashboxes', [CashController::class, 'storeCashbox'])->middleware('permission:cashboxes.manage');
            Route::get('/cashboxes/{cashbox}', [CashController::class, 'showCashbox']);
            Route::put('/cashboxes/{cashbox}', [CashController::class, 'updateCashbox'])->middleware('permission:cashboxes.manage');
            Route::delete('/cashboxes/{cashbox}', [CashController::class, 'destroyCashbox'])->middleware('permission:cashboxes.manage');

            Route::get('/payments', [CashController::class, 'payments']);
            Route::post('/payments', [CashController::class, 'storePayment'])->middleware(['permission:payments.create', 'idempotent']);
            Route::post('/settlements/offset', [CashController::class, 'offset'])->middleware(['permission:payments.create', 'idempotent']);

            Route::get('/expenses', [CashController::class, 'expenses']);
            Route::post('/expenses', [CashController::class, 'storeExpense'])->middleware('permission:expenses.manage');
            Route::get('/expenses/{expense}', [CashController::class, 'showExpense']);
            Route::put('/expenses/{expense}', [CashController::class, 'updateExpense'])->middleware('permission:expenses.manage');
            Route::delete('/expenses/{expense}', [CashController::class, 'destroyExpense'])->middleware('permission:expenses.manage');

            Route::get('/shifts', [CashController::class, 'shifts']);
            Route::post('/shifts', [CashController::class, 'storeShift'])->middleware('permission:shifts.manage');
            Route::get('/shifts/{shift}', [CashController::class, 'showShift']);
            Route::put('/shifts/{shift}', [CashController::class, 'updateShift'])->middleware('permission:shifts.manage');
            Route::delete('/shifts/{shift}', [CashController::class, 'destroyShift']);

            Route::middleware('permission:reports.view')->group(function () {
                Route::get('/reports/overview', [ReportController::class, 'overview']);
                Route::get('/reports/manufacturers', [ReportController::class, 'manufacturers']);
                Route::get('/reports/receivables-payables', [ReportController::class, 'receivablesPayables']);
                Route::get('/reports/inventory-movement', [ReportController::class, 'inventoryMovement']);
                Route::get('/reports/issuing-audit', [ReportController::class, 'issuingAudit']);
            });
        });
    });
});
