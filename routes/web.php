<?php

declare(strict_types=1);

use App\Http\Controllers\AboutController;
use App\Http\Controllers\BuyerInformationController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CookiePolicyController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\MetaEventController;
use App\Http\Controllers\PrivacyConsentController;
use App\Http\Controllers\PrivacyPolicyController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\TermsController;
use App\Http\Controllers\TradeInController;
use App\Http\Controllers\VehicleController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/inventory', InventoryController::class)->name('inventory.index');

Route::get('/inventory/{vehicle:slug}', [VehicleController::class, 'show'])
    ->name('vehicles.show');

Route::post('/inventory/{vehicle:slug}/inquiry', [VehicleController::class, 'inquiry'])
    ->middleware('throttle:10,1')->name('vehicles.inquiry');

Route::get('/nationwide-delivery', BuyerInformationController::class)->defaults('topic', 'delivery')->name('delivery');
Route::permanentRedirect('/delivery', '/nationwide-delivery');
Route::get('/warranty', BuyerInformationController::class)->defaults('topic', 'warranty')->name('warranty');
Route::get('/guarantee', BuyerInformationController::class)->defaults('topic', 'guarantee')->name('guarantee');
Route::permanentRedirect('/return-policy', '/guarantee')->name('return-policy');
Route::permanentRedirect('/money-back-guarantee', '/guarantee');

Route::permanentRedirect('/warranty-return', '/warranty')->name('warranty-return');

Route::get('/about', AboutController::class)->name('about');
Route::inertia('/our-team', 'OurTeam')->name('our-team');

Route::permanentRedirect('/service', '/contact')->name('service');

Route::get('/contact', [ContactController::class, 'index'])
    ->name('contact.index');

Route::post('/contact', [ContactController::class, 'store'])
    ->middleware('throttle:10,1')->name('contact.store');
Route::post('/capi.php', [MetaEventController::class, 'receipt'])
    ->middleware('throttle:30,1')
    ->name('tracking.receipt');

// Permanently retired: no financing applications may enter the lead pipeline.
Route::match(['get', 'post'], '/finance', static fn () => abort(410, 'Financing is not available.'));

Route::permanentRedirect('/trade-in', '/contact')->name('trade-in.index');

Route::post('/trade-in', [TradeInController::class, 'store'])
    ->middleware('throttle:10,1')->name('trade-in.store');

Route::get('/privacy-policy', PrivacyPolicyController::class)
    ->name('privacy-policy');

Route::get('/cookie-policy', CookiePolicyController::class)
    ->name('cookie-policy');

Route::post('/privacy/consent', PrivacyConsentController::class)
    ->middleware('throttle:20,1')
    ->name('privacy.consent');

Route::get('terms', TermsController::class)
    ->name('terms');

Route::get('/sitemap.xml', SitemapController::class)
    ->name('sitemap');

Route::get('/robots.txt', RobotsController::class)
    ->name('robots');
