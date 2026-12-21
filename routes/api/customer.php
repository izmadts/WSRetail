<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Customer\AuthController;
use App\Http\Controllers\Api\Customer\ProductController;
use App\Http\Controllers\Api\Customer\CategoryController;
use App\Http\Controllers\Api\Customer\OrderController;
use App\Http\Controllers\Api\Customer\RedirectController;
use App\Http\Controllers\Api\Customer\PaymentMethodController;
use App\Http\Controllers\Api\Customer\AppearanceController;
use App\Http\Controllers\Api\Customer\ReviewController;
use App\Http\Controllers\Api\Customer\LandingPageController;
use App\Http\Controllers\Api\Customer\LaunchSignupController;
use App\Http\Controllers\Api\Customer\PolicyController;

// ============================================================
// CUSTOMER / STOREFRONT API - /api/v1/customer/*
// System-to-system integration: the storefront's backend owns
// identity/credentials on its side and calls /connect (behind a shared
// integration key) to create/match a Customer record and obtain a token
// for that one customer - there is no password login here. See
// resources/views/admin/system/api-docs.blade.php (Customer API tab) for
// the full developer guide.
// ============================================================
Route::prefix('customer')->name('api.customer.')->group(function () {

    // ---- System-to-system only: shared integration key, not a customer token ----
    Route::post('/connect', [AuthController::class, 'connect'])
        ->middleware(['integration.key', 'throttle:30,1'])
        ->name('connect');

    // ---- Public: no auth, no integration key - old-store SEO URL lookup.
    // Not sensitive (equivalent to what a public web server's own redirect
    // map would expose), just throttled against abuse. ----
    Route::get('/redirect', [RedirectController::class, 'lookup'])
        ->middleware('throttle:120,1')
        ->name('redirect.lookup');

    // ---- Public: no auth - storefront branding/hero/nav/colors and the
    // catalog need to be visible before any visitor has connected. See
    // Admin\AppearanceSettingsController for where these are set, and
    // ProductController::index/CategoryController::index for the same
    // catalog logic the authenticated /products, /categories use below
    // (no per-customer data in either, safe to expose publicly). ----
    Route::get('/appearance', [AppearanceController::class, 'show'])
        ->middleware('throttle:120,1')
        ->name('appearance.show');

    // Store policy pages (Settings > Ecommerce > Policies).
    Route::get('/policies/{slug}', [PolicyController::class, 'show'])
        ->middleware('throttle:120,1')
        ->where('slug', '[a-z-]+')
        ->name('policies.show');

    Route::get('/public/categories', [CategoryController::class, 'index'])
        ->middleware('throttle:120,1')
        ->name('categories.public');

    Route::get('/public/products', [ProductController::class, 'index'])
        ->middleware('throttle:120,1')
        ->name('products.public');

    // ---- Public sales features (Settings > Ecommerce > Reviews / Offers /
    // Landing Pages). The quote prices a cart without saving anything, so
    // a guest sees coupon/prepaid/shipping totals before connecting. ----
    Route::get('/public/products/{product}/reviews', [ReviewController::class, 'index'])
        ->middleware('throttle:120,1')->whereNumber('product')
        ->name('reviews.public');

    Route::get('/public/landing-pages/{slug}', [LandingPageController::class, 'show'])
        ->middleware('throttle:120,1')
        ->name('landing-pages.show');

    // Same list as the authenticated /payment-methods: names/descriptions
    // only, so a first-time shopper can pick a prepaid option at checkout.
    Route::get('/public/payment-methods', [PaymentMethodController::class, 'index'])
        ->middleware('throttle:120,1')
        ->name('payment-methods.public');

    Route::post('/public/checkout/quote', [OrderController::class, 'quote'])
        ->middleware('throttle:60,1')
        ->name('checkout.quote');

    // Coming soon page (Settings > Ecommerce > Coming Soon): "tell me when
    // you open". Only accepted while coming soon mode is on.
    Route::post('/public/launch-signups', [LaunchSignupController::class, 'store'])
        ->middleware('throttle:10,1,launch-signups')
        ->name('launch-signups.store');

    // ---- Authenticated as one specific customer + must be active ----
    Route::middleware(['auth:sanctum', 'customer.active'])->group(function () {

        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/me', [AuthController::class, 'me'])->name('me');
        Route::put('/me', [AuthController::class, 'updateProfile'])->name('me.update');

        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/payment-methods', [PaymentMethodController::class, 'index'])->name('payment-methods.index');

        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::post('/orders', [OrderController::class, 'store'])->name('orders.store');
        Route::get('/orders/{id}', [OrderController::class, 'show'])->name('orders.show');
        Route::post('/orders/{id}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');

        Route::post('/products/{product}/reviews', [ReviewController::class, 'store'])
            ->middleware('throttle:10,1')->whereNumber('product')
            ->name('reviews.store');

    });
});
