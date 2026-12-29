<?php

use App\Http\Controllers\AltaBrowserController;
use App\Http\Controllers\CartRestoreController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\ImportPushController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\JsonUploadController;
use App\Http\Controllers\OrderPrintController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PublicFileController;
use App\Http\Controllers\ReferralLinkController;
use App\Http\Controllers\SearchSuggestController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\SerialPhotoController;
use App\Http\Controllers\WarrantyLinkController;
use App\Http\Middleware\CacheGuestPages;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

Route::get('/storage/{path}', PublicFileController::class)
    ->where('path', '.*')
    ->withoutMiddleware('web')
    ->name('storage.public');

Route::get('/robots.txt', [SeoController::class, 'robots'])->name('seo.robots');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');

Route::get('/admin-print/orders', OrderPrintController::class)->name('orders.print');
Route::get('/admin-print/invoices', [InvoiceController::class, 'admin'])->name('orders.invoices');
Route::get('/admin-print/manual-invoices/{invoice}', [InvoiceController::class, 'manual'])->whereNumber('invoice')->name('invoices.print');

Route::post('/admin/json-upload/{upload}', JsonUploadController::class)->middleware('throttle:600,1')->name('json-upload');
Route::get('/admin/alta-browser/feed', [AltaBrowserController::class, 'feed'])->middleware('throttle:6,1')->name('alta-browser.feed');

Route::get('/import-push/{supplier}', [ImportPushController::class, 'show'])->middleware('throttle:30,1')->name('import-push.show');
Route::post('/import-push/{supplier}', [ImportPushController::class, 'store'])->middleware('throttle:600,1')->name('import-push.store');

Route::get('/cart/restore/{token}', CartRestoreController::class)->middleware(['signed', 'throttle:30,1'])->name('cart.restore');

Route::get('/w/{number}', WarrantyLinkController::class)->middleware(['signed', 'throttle:30,1'])->name('warranty.link');

Route::get('/r/{code}', ReferralLinkController::class)->where('code', '[A-Za-z0-9]{4,20}')->middleware('throttle:30,1')->name('referral.link');

Route::get('/feed/facebook.xml', [FeedController::class, 'facebook'])->name('feed.facebook');
Route::get('/feed/google.xml', [FeedController::class, 'google'])->name('feed.google');
Route::get('/serial-photos/{item}', SerialPhotoController::class)->middleware('auth')->name('serial-photo');
Route::get('/search/suggest', SearchSuggestController::class)->middleware('throttle:120,1')->name('search.suggest');

Route::controller(PaymentController::class)->prefix('payment')->name('payment.')->group(function () {
    Route::match(['get', 'post', 'put'], 'callback/{driver}', 'callback')
        ->middleware('throttle:120,1')
        ->name('callback');
    Route::match(['get', 'post'], 'return/{number}', 'return')->name('return');
    Route::get('link/{number}', 'link')->middleware('signed')->name('link');
    Route::post('bog/installment/{number}', 'bogInstallment')->middleware('throttle:20,1')->name('bog.installment');
    Route::get('credo/{number}', 'credo')->name('credo.form');
    Route::get('credo-split/{number}', 'credoSplit')->name('credo_split.form');
});

if (! array_key_exists('en', LaravelLocalization::getSupportedLocales())) {
    Route::get('en/{path?}', fn (?string $path = null) => redirect('/'.LaravelLocalization::getDefaultLocale().($path ? '/'.$path : '')
        .(request()->getQueryString() ? '?'.request()->getQueryString() : ''), 301))->where('path', '.*');
}

Route::prefix(LaravelLocalization::setLocale())
    ->middleware(['localize', 'localeSessionRedirect', 'localizationRedirect', 'localeViewPath'])
    ->group(function () {
        Livewire::setUpdateRoute(fn ($handle, $path) => Route::post($path, $handle)->name('livewire.update'));

        Route::livewire('/', 'pages::home')->name('home')->middleware(CacheGuestPages::class);

        Route::livewire('about', 'pages::about')->name('about')->middleware(CacheGuestPages::class);

        Route::livewire('contact', 'pages::contact')->name('contact');

        Route::livewire('promotions', 'pages::promotions')->name('promotions')->middleware(CacheGuestPages::class);

        Route::livewire('promotions/{campaign}', 'pages::catalog')->name('promotions.show')->middleware(CacheGuestPages::class);

        Route::livewire('offers', 'pages::offers')->name('offers')->middleware(CacheGuestPages::class);

        Route::livewire('offers/{offer}', 'pages::offer')->name('offers.show')->middleware(CacheGuestPages::class);

        Route::livewire('conditioner', 'pages::conditioner')->name('conditioner')->middleware(CacheGuestPages::class);

        Route::livewire('info/{slug}', 'pages::info')->name('page')->middleware(CacheGuestPages::class);

        Route::livewire('checkout', 'pages::checkout')->name('checkout');

        Route::livewire('order/{number}', 'pages::order')->name('order');

        Route::get('order/{number}/invoice', [InvoiceController::class, 'show'])->name('order.invoice');

        Route::livewire('warranty/{number}', 'pages::warranty')->name('warranty');

        Route::livewire('catalog', 'pages::catalog')->name('catalog')->middleware(CacheGuestPages::class);

        Route::livewire('categories/{slug}', 'pages::catalog')->name('category')->middleware(CacheGuestPages::class);

        Route::livewire('brands/{brand}', 'pages::catalog')->name('brand')->middleware(CacheGuestPages::class);

        Route::livewire('product/{slug}', 'pages::product')->name('product');

        Route::livewire('reset-password/{token}', 'pages::reset-password')
            ->middleware('guest')
            ->name('password.reset');

        Route::livewire('account', 'pages::account')
            ->middleware('auth')
            ->name('account');

        Route::fallback(fn () => abort(404));
    });
