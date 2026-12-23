<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\PixelSizeManagementController;
use App\Http\Controllers\Admin\PrintSizeManagementController;
use App\Http\Controllers\Admin\ShopManagementController;
use App\Http\Controllers\Shop\BasketController;
use App\Http\Controllers\Shop\CatalogController;
use App\Http\Controllers\Shop\CatalogueSizesController;
use App\Http\Controllers\Shop\CheckoutController;
use App\Http\Controllers\Shop\OrderController;
use Illuminate\Support\Facades\Route;

/**
 * Shop basket API routes.
 * All routes start with /api/shop/basket.
 */
// Only for SE sorry.
Route::middleware('support:pro')->group(function (): void {
	Route::get('/Shop', [CatalogController::class, 'getAlbumCatalog']);
	Route::group(['prefix' => '/Shop/Order'], function (): void {
		Route::get('/List', [OrderController::class, 'list']);
		Route::get('/{order_id}', [OrderController::class, 'get']);
		Route::post('/{order_id}', [OrderController::class, 'markAsPaid']);
		Route::put('/{order_id}', [OrderController::class, 'markAsDelivered']);
		Route::delete('/', [OrderController::class, 'forget']);
	});
	Route::group(['prefix' => '/Shop/Basket'], function (): void {
		Route::get('/', [BasketController::class, 'get']);
		Route::post('/Photo', [BasketController::class, 'addPhoto']);
		Route::post('/Album', [BasketController::class, 'addAlbum']);
		Route::post('/Print', [BasketController::class, 'addPrintItem']);
		Route::post('/Pixel', [BasketController::class, 'addPixelItem']);
		Route::delete('/item', [BasketController::class, 'removeItem']);
		Route::delete('/', [BasketController::class, 'delete']);
	});
	Route::group(['prefix' => '/Shop/Checkout'], function (): void {
		Route::get('/Options', [CheckoutController::class, 'options']);
		Route::post('/Offline', [CheckoutController::class, 'offline']);
		Route::post('/Create-session', [CheckoutController::class, 'createSession']);
		Route::post('/Process', [CheckoutController::class, 'process']);
		Route::get('/Finalize/{provider}/{transaction_id}', [CheckoutController::class, 'finalize'])->withoutMiddleware(['content_type:json', 'accept_content_type:json'])->name('shop.checkout.return');
		Route::get('/Cancel/{transaction_id}', [CheckoutController::class, 'cancel'])->withoutMiddleware(['content_type:json', 'accept_content_type:json'])->name('shop.checkout.cancel');
	});
	Route::group(['prefix' => '/Shop/Management'], function (): void {
		Route::get('/Options', [ShopManagementController::class, 'options']);
		Route::get('/List', [ShopManagementController::class, 'list']);
		Route::post('/Purchasable/Photo', [ShopManagementController::class, 'setPhotoPurchasable']);
		Route::post('/Purchasable/Album', [ShopManagementController::class, 'setAlbumPurchasable']);
		Route::put('/Purchasable/Price', [ShopManagementController::class, 'updatePurchasablePrices']);
		Route::delete('/Purchasables', [ShopManagementController::class, 'deletePurchasables']);
		Route::get('/PrintSize', [PrintSizeManagementController::class, 'index']);
		Route::post('/PrintSize', [PrintSizeManagementController::class, 'store']);
		Route::put('/PrintSize', [PrintSizeManagementController::class, 'update']);
		Route::delete('/PrintSize', [PrintSizeManagementController::class, 'destroy']);
		Route::get('/PixelSize', [PixelSizeManagementController::class, 'index']);
		Route::post('/PixelSize', [PixelSizeManagementController::class, 'store']);
		Route::put('/PixelSize', [PixelSizeManagementController::class, 'update']);
		Route::delete('/PixelSize', [PixelSizeManagementController::class, 'destroy']);
	});
	Route::get('/Shop/Catalogue/Purchasable/{purchasable_id}/Sizes', [CatalogueSizesController::class, 'sizes']);
});
