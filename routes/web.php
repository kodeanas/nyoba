<?php

use App\Http\Controllers\Admin\AdminServerController;
use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\CoinPackageController;
use App\Http\Controllers\Admin\CommentController as AdminCommentController;
use App\Http\Controllers\Admin\GalleryAlbumController;
use App\Http\Controllers\Admin\GalleryCommentController as AdminGalleryCommentController;
use App\Http\Controllers\Admin\GalleryPostController;
use App\Http\Controllers\Admin\NewsController as AdminNewsController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\ProductCategoryController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\PromoBannerController;
use App\Http\Controllers\Admin\RuleSectionController;
use App\Http\Controllers\Admin\ServerStatusController as AdminServerStatusController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\TopUpController as AdminTopUpController;
use App\Http\Controllers\Admin\VoteSiteController;
use App\Http\Controllers\GalleryCommentController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LikeController;
use App\Http\Controllers\MidtransNotificationController;
use App\Http\Controllers\NewsCommentController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PlayerHeadController;
use App\Http\Controllers\RulesController;
use App\Http\Controllers\StoreAccessController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\TopUpController;
use App\Http\Controllers\TripayCallbackController;
use App\Http\Controllers\VoteController;
use App\Http\Middleware\ResolveAdminServer;
use Illuminate\Support\Facades\Route;

Route::view('/', 'landing')->name('landing');
Route::get('/evertalemc', HomeController::class)->name('evertalemc.home');
Route::get('/evertalemc/store', [StoreController::class, 'index'])->name('evertalemc.store');
Route::post('/evertalemc/store/masuk', [StoreAccessController::class, 'store'])->middleware('throttle:10,1')->name('evertalemc.store.access');
Route::delete('/evertalemc/store/keluar', [StoreAccessController::class, 'destroy'])->name('evertalemc.store.leave');
Route::get('/evertalemc/store/{categorySlug}', [StoreController::class, 'show'])->name('evertalemc.store.category');
Route::get('/evertalemc/store/{categorySlug}/{productSlug}', [StoreController::class, 'product'])->name('evertalemc.store.product');
Route::post('/evertalemc/store/{categorySlug}/{productSlug}/beli', [OrderController::class, 'store'])->name('evertalemc.store.purchase');
Route::get('/evertalemc/vote', VoteController::class)->name('evertalemc.vote');
Route::get('/evertalemc/rules', RulesController::class)->name('evertalemc.rules');
/* Gallery gaya Instagram. Like & komentar memakai nickname dari gerbang store. */
Route::get('/evertalemc/gallery', [GalleryController::class, 'index'])->name('evertalemc.gallery');
Route::get('/evertalemc/gallery/{galleryPost}', [GalleryController::class, 'show'])->whereNumber('galleryPost')->name('evertalemc.gallery.show');
Route::get('/evertalemc/gallery/{galleryPost}/masuk', [GalleryCommentController::class, 'signIn'])->whereNumber('galleryPost')->name('evertalemc.gallery.sign-in');
Route::post('/evertalemc/gallery/{galleryPost}/komentar', [GalleryCommentController::class, 'store'])->whereNumber('galleryPost')->middleware('throttle:20,1')->name('evertalemc.gallery.comments.store');
Route::post('/evertalemc/gallery/{galleryPost}/suka', [LikeController::class, 'galleryPost'])->whereNumber('galleryPost')->middleware('throttle:30,1')->name('evertalemc.gallery.like');

/** Kepala pemain dari tekstur skin (dipotong & di-cache sekali, lalu dilayani sebagai file statis). */
Route::get('/kepala-pemain/{textureId}', PlayerHeadController::class)
    ->where('textureId', '[0-9a-f]{32,128}')
    ->middleware('throttle:120,1')
    ->name('player-heads.show');
Route::get('/evertalemc/pesanan', [OrderController::class, 'index'])->name('evertalemc.orders.index');
Route::get('/evertalemc/pesanan/{order}', [OrderController::class, 'show'])->name('evertalemc.orders.show');

/* Top up Coin (Rupiah → Coin) via QRIS Midtrans / Tripay. Coin masuk hanya setelah dikonfirmasi penyedia pembayaran. */
Route::get('/evertalemc/topup', [TopUpController::class, 'index'])->name('evertalemc.topups.index');
Route::post('/evertalemc/topup', [TopUpController::class, 'store'])->name('evertalemc.topups.store');
Route::get('/evertalemc/topup/{coinTopUp}', [TopUpController::class, 'show'])->name('evertalemc.topups.show');
Route::get('/evertalemc/topup/{coinTopUp}/status', [TopUpController::class, 'status'])->middleware('throttle:30,1')->name('evertalemc.topups.status');
Route::post('/pembayaran/midtrans/notifikasi', MidtransNotificationController::class)->middleware('throttle:120,1')->name('midtrans.notification');
Route::post('/pembayaran/tripay/callback', TripayCallbackController::class)->middleware('throttle:120,1')->name('tripay.callback');

/* Berita (global untuk semua server). Komentar & like memakai nickname dari gerbang store. */
Route::get('/evertalemc/berita', [NewsController::class, 'index'])->name('evertalemc.news.index');
Route::get('/evertalemc/berita/{newsPost:slug}', [NewsController::class, 'show'])->name('evertalemc.news.show');
Route::get('/evertalemc/berita/{newsPost:slug}/masuk', [NewsCommentController::class, 'signIn'])->name('evertalemc.news.sign-in');
Route::post('/evertalemc/berita/{newsPost:slug}/komentar', [NewsCommentController::class, 'store'])->name('evertalemc.news.comments.store');
Route::post('/evertalemc/berita/{newsPost:slug}/suka', [LikeController::class, 'post'])->middleware('throttle:30,1')->name('evertalemc.news.like');
Route::post('/evertalemc/komentar/{newsComment}/suka', [LikeController::class, 'comment'])->middleware('throttle:30,1')->name('evertalemc.comments.like');
Route::post('/evertalemc/komentar/{newsComment}/laporkan', [NewsCommentController::class, 'report'])->middleware('throttle:10,1')->name('evertalemc.comments.report');

/*
| Panel admin — sengaja tidak ditautkan dari halaman publik, akses dengan mengetik URL-nya langsung.
| Wajib login (akun dibuat lewat `php artisan admin:buat`). Menu yang belum dikerjakan memakai halaman placeholder.
*/
Route::prefix('dapur-belakang')->name('admin.')->group(function (): void {
    Route::middleware('guest')->group(function (): void {
        Route::get('/login', [AdminAuthController::class, 'create'])->name('login');
        Route::post('/login', [AdminAuthController::class, 'store'])->middleware('throttle:20,1')->name('login.store');
    });

    Route::post('/logout', [AdminAuthController::class, 'destroy'])->middleware('auth')->name('logout');
});

Route::prefix('dapur-belakang')->name('admin.')->middleware(['auth', ResolveAdminServer::class])->group(function (): void {
    Route::put('/server', [AdminServerController::class, 'update'])->name('server.update');
    Route::get('/status-server', AdminServerStatusController::class)->name('server-status');

    Route::resource('kategori-produk', ProductCategoryController::class)
        ->except('show')
        ->parameters(['kategori-produk' => 'productCategory'])
        ->names('product-categories');

    Route::resource('produk', ProductController::class)
        ->except('show')
        ->parameters(['produk' => 'product'])
        ->names('products');

    Route::put('/paket-coin/jumlah-custom', [CoinPackageController::class, 'updateCustomTopUp'])->name('coin-packages.custom');
    Route::resource('paket-coin', CoinPackageController::class)
        ->except('show')
        ->parameters(['paket-coin' => 'coinPackage'])
        ->names('coin-packages');

    Route::get('/topup', [AdminTopUpController::class, 'index'])->name('topups.index');
    Route::get('/topup/{coinTopUp}', [AdminTopUpController::class, 'show'])->name('topups.show');
    Route::post('/topup/{coinTopUp}/cek-status', [AdminTopUpController::class, 'sync'])->name('topups.sync');

    Route::get('/pesanan', [AdminOrderController::class, 'index'])->name('orders.index');
    Route::get('/pesanan/{order}', [AdminOrderController::class, 'show'])->name('orders.show');
    Route::post('/pesanan/{order}/selesai', [AdminOrderController::class, 'complete'])->name('orders.complete');
    Route::post('/pesanan/{order}/tolak', [AdminOrderController::class, 'reject'])->name('orders.reject');
    Route::post('/pesanan/{order}/kirim-ulang', [AdminOrderController::class, 'resendDelivery'])->name('orders.resend-delivery');

    Route::view('/', 'admin.placeholder', [
        'active' => 'dashboard',
        'title' => 'Dashboard',
        'description' => 'Ringkasan penjualan, pemain, dan aktivitas store.',
        'plannedFeatures' => ['Pendapatan Coin', 'Transaksi terbaru', 'Top customer', 'Status server'],
    ])->name('dashboard');

    Route::resource('promo-banner', PromoBannerController::class)
        ->except('show')
        ->parameters(['promo-banner' => 'promoBanner'])
        ->names('promo-banners');

    Route::post('/berita/gambar', [AdminNewsController::class, 'uploadImage'])->name('news.images.store');
    Route::post('/berita/preview', [AdminNewsController::class, 'preview'])->name('news.preview');
    Route::resource('berita', AdminNewsController::class)
        ->except('show')
        ->parameters(['berita' => 'newsPost'])
        ->names('news');

    Route::get('/komentar', [AdminCommentController::class, 'index'])->name('comments.index');
    Route::post('/komentar/{newsComment}/setujui', [AdminCommentController::class, 'approve'])->name('comments.approve');
    Route::post('/komentar/{newsComment}/sembunyikan', [AdminCommentController::class, 'hide'])->name('comments.hide');
    Route::post('/komentar/{newsComment}/balas', [AdminCommentController::class, 'reply'])->name('comments.reply');
    Route::post('/komentar/{newsComment}/blokir', [AdminCommentController::class, 'block'])->name('comments.block');
    Route::delete('/komentar/{newsComment}', [AdminCommentController::class, 'destroy'])->name('comments.destroy');
    Route::delete('/blokir-komentar/{commentBlock}', [AdminCommentController::class, 'unblock'])->name('comments.unblock');

    Route::get('/komentar-gallery', [AdminGalleryCommentController::class, 'index'])->name('gallery-comments.index');
    Route::post('/komentar-gallery/{galleryComment}/setujui', [AdminGalleryCommentController::class, 'approve'])->name('gallery-comments.approve');
    Route::post('/komentar-gallery/{galleryComment}/sembunyikan', [AdminGalleryCommentController::class, 'hide'])->name('gallery-comments.hide');
    Route::post('/komentar-gallery/{galleryComment}/balas', [AdminGalleryCommentController::class, 'reply'])->name('gallery-comments.reply');
    Route::post('/komentar-gallery/{galleryComment}/blokir', [AdminGalleryCommentController::class, 'block'])->name('gallery-comments.block');
    Route::delete('/komentar-gallery/{galleryComment}', [AdminGalleryCommentController::class, 'destroy'])->name('gallery-comments.destroy');

    Route::resource('gallery/album', GalleryAlbumController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['album' => 'galleryAlbum'])
        ->names('gallery-albums');
    Route::resource('gallery', GalleryPostController::class)
        ->except('show')
        ->parameters(['gallery' => 'galleryPost'])
        ->names('gallery');

    Route::resource('vote-website', VoteSiteController::class)
        ->except('show')
        ->parameters(['vote-website' => 'voteSite'])
        ->names('vote-sites');

    Route::put('/rules/pengantar', [RuleSectionController::class, 'updateIntro'])->name('rules.intro');
    Route::resource('rules', RuleSectionController::class)
        ->except('show')
        ->parameters(['rules' => 'ruleSection'])
        ->names('rules');

    Route::get('/pengaturan', [SettingController::class, 'edit'])->name('settings');
    Route::put('/pengaturan', [SettingController::class, 'update'])->name('settings.update');
    Route::put('/pengaturan/server/{server:slug}', [SettingController::class, 'updateServer'])->name('settings.servers.update');
});
