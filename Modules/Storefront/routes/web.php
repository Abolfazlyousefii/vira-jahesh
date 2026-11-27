<?php

use Illuminate\Support\Facades\Route;
use Modules\Storefront\Http\Controllers\LegacyShopPreviewController;
use Modules\Storefront\Http\Middleware\StorefrontIndexing;
use Modules\Storefront\Support\StorefrontSections;

Route::middleware(['web', 'module.active:Storefront'])
    ->get('/vira', fn (StorefrontSections $sections) => view('storefront::home', [
        'sections' => $sections->all(),
    ]))->name('vira.landing');

Route::middleware(['web', 'module.active:Storefront', StorefrontIndexing::class])->group(function (): void {
    Route::get('/', [LegacyShopPreviewController::class, 'home'])->name('storefront.home');
    Route::get('/shop', [LegacyShopPreviewController::class, 'products'])->name('storefront.shop');
    Route::get('/shop/{id}', [LegacyShopPreviewController::class, 'product'])->whereNumber('id')->name('storefront.product');
});

Route::middleware(['web', 'auth', 'module.active:WebsiteAdmin', 'module.active:Storefront', 'website.access'])
    ->get('/panel/storefront', fn () => redirect()->route('website.homepage'))
    ->name('panel.storefront');

// Opt-in preview of the actual staged Laravel Shop DefaultTheme.
// The existing / and /shop routes remain unchanged until acceptance.
Route::middleware(['web', 'module.active:Storefront'])
    ->prefix('shop-preview')
    ->name('storefront.preview.')
    ->group(function (): void {
        Route::get('/', [LegacyShopPreviewController::class, 'index'])->name('home');
        Route::get('/products', [LegacyShopPreviewController::class, 'products'])->name('products');
        Route::get('/products/{id}', [LegacyShopPreviewController::class, 'product'])
            ->whereNumber('id')
            ->name('product');
    });
