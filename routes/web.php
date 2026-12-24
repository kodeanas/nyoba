<?php

use App\Http\Controllers\Admin\AdminServerController;
use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\CommentController as AdminCommentController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\GalleryAlbumController;
use App\Http\Controllers\Admin\GalleryCommentController as AdminGalleryCommentController;
use App\Http\Controllers\Admin\GalleryPostController;
use App\Http\Controllers\Admin\NewsController as AdminNewsController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\ProductCategoryController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\PromoBannerController;
use App\Http\Controllers\Admin\RankUpgradePreviewController;
use App\Http\Controllers\Admin\RuleSectionController;
use App\Http\Controllers\Admin\ServerStatusController as AdminServerStatusController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\VoteSiteController;
use App\Http\Controllers\Admin\WebBridgeSecretController;
use App\Http\Controllers\GalleryCommentController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LegalPageController;
use App\Http\Controllers\LikeController;
use App\Http\Controllers\MidtransNotificationController;
use App\Http\Controllers\NewsCommentController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PlayerHeadController;
use App\Http\Controllers\RulesController;
use App\Http\Controllers\StoreAccessController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\TripayCallbackController;
use App\Http\Controllers\VoteController;
use App\Http\Middleware\ResolveAdminServer;
use App\Http\Middleware\ResolvePublicServer;
use App\LegalPage;
use Illuminate\Support\Facades\Route;

Route::view('/', 'landing')->name('landing');
Route::get('/{legalPage}', LegalPageController::class)->whereIn('legalPage', array_column(LegalPage::cases(), 'value'))->name('legal.show');

/** Kepala pemain dari tekstur skin (dipotong & di-cache sekali, lalu dilayani sebagai file statis). */
Route::get('/kepala-pemain/{textureId}', PlayerHeadController::class)
    ->where('textureId', '[0-9a-f]{32,128}')
    ->middleware('throttle:player-heads')
    ->name('player-heads.show');

/* Pesanan dibayar QRIS Midtrans / Tripay. Pesanan diproses hanya setelah dikonfirmasi penyedia pembayaran. */
Route::post('/pembayaran/midtrans/notifikasi', MidtransNotificationController::class)->middleware('throttle:payment-callbacks')->name('midtrans.notification');
Route::post('/pembayaran/tripay/callback', TripayCallbackController::class)->middleware('throttle:payment-callbacks')->name('tripay.callback');

/*
| Panel admin — sengaja tidak ditautkan dari halaman publik, akses dengan mengetik URL-nya langsung.
| Wajib login (akun dibuat lewat `php artisan admin:buat`). Menu yang belum dikerjakan memakai halaman placeholder.
*/
Route::prefix('dapur-belakang')->name('admin.')->group(function (): void {
    Route::middleware('guest')->group(function (): void {
        Route::get('/login', [AdminAuthController::class, 'create'])->name('login');
        Route::post('/login', [AdminAuthController::class, 'store'])->middleware('throttle:admin-login')->name('login.store');
    });

    Route::post('/logout', [AdminAuthController::class, 'destroy'])->middleware('auth')->name('logout');
});

Route::prefix('dapur-belakang')->name('admin.')->middleware(['auth', ResolveAdminServer::class])->group(function (): void {
    Route::put('/server', [AdminServerController::class, 'update'])->name('server.update');
    Route::get('/status-server', AdminServerStatusController::class)->name('server-status');
    Route::post('/status-server/secret', WebBridgeSecretController::class)->name('server-status.secret');

    Route::resource('kategori-produk', ProductCategoryController::class)
        ->except('show')
        ->parameters(['kategori-produk' => 'productCategory'])
        ->names('product-categories');

    Route::post('/produk/proyeksi-upgrade', RankUpgradePreviewController::class)->name('products.upgrade-preview');
    Route::resource('produk', ProductController::class)
        ->except('show')
        ->parameters(['produk' => 'product'])
        ->names('products');

    Route::get('/pesanan', [AdminOrderController::class, 'index'])->name('orders.index');
    Route::get('/pesanan/{order}', [AdminOrderController::class, 'show'])->name('orders.show');
    Route::post('/pesanan/{order}/selesai', [AdminOrderController::class, 'complete'])->name('orders.complete');
    Route::post('/pesanan/{order}/tolak', [AdminOrderController::class, 'reject'])->name('orders.reject');
    Route::post('/pesanan/{order}/cek-pembayaran', [AdminOrderController::class, 'sync'])->name('orders.sync');
    Route::post('/pesanan/{order}/kirim-ulang', [AdminOrderController::class, 'resendDelivery'])->name('orders.resend-delivery');

    Route::get('/', AdminDashboardController::class)->name('dashboard');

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

/*
| Website tiap server: /{slug-server}/..., mis. /evertalemc/store dan /jackalsid/store. Satu kode untuk semua server;
| server yang Coming Soon / disembunyikan = 404 (lihat ResolvePublicServer). Didaftarkan paling akhir supaya tidak menutupi route lain.
| Slug server hanya huruf kecil & angka, jadi /dapur-belakang dan /kepala-pemain tidak pernah cocok.
*/
Route::prefix('{server}')->where(['server' => '[a-z0-9]+'])->name('server.')->middleware(ResolvePublicServer::class)->group(function (): void {
    Route::get('/', HomeController::class)->name('home');
    Route::get('/store', [StoreController::class, 'index'])->name('store');
    Route::post('/store/masuk', [StoreAccessController::class, 'store'])->middleware('throttle:store-access')->name('store.access');
    Route::delete('/store/keluar', [StoreAccessController::class, 'destroy'])->name('store.leave');
    Route::get('/store/{categorySlug}', [StoreController::class, 'show'])->name('store.category');
    Route::get('/store/{categorySlug}/{productSlug}', [StoreController::class, 'product'])->name('store.product');
    Route::post('/store/{categorySlug}/{productSlug}/beli', [OrderController::class, 'store'])->middleware('throttle:checkout')->name('store.purchase');
    Route::get('/vote', VoteController::class)->name('vote');
    Route::get('/rules', RulesController::class)->name('rules');

    /* Gallery gaya Instagram. Like & komentar memakai nickname dari gerbang store. */
    Route::get('/gallery', [GalleryController::class, 'index'])->name('gallery');
    Route::get('/gallery/{galleryPost}', [GalleryController::class, 'show'])->whereNumber('galleryPost')->name('gallery.show');
    Route::get('/gallery/{galleryPost}/masuk', [GalleryCommentController::class, 'signIn'])->whereNumber('galleryPost')->name('gallery.sign-in');
    Route::post('/gallery/{galleryPost}/komentar', [GalleryCommentController::class, 'store'])->whereNumber('galleryPost')->middleware('throttle:comments')->name('gallery.comments.store');
    Route::post('/gallery/{galleryPost}/suka', [LikeController::class, 'galleryPost'])->whereNumber('galleryPost')->middleware('throttle:likes')->name('gallery.like');

    Route::get('/pesanan', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/pesanan/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::get('/pesanan/{order}/status', [OrderController::class, 'status'])->middleware('throttle:order-status')->name('orders.status');

    /* Berita (global untuk semua server). Komentar & like memakai nickname dari gerbang store. */
    Route::get('/berita', [NewsController::class, 'index'])->name('news.index');
    Route::get('/berita/{newsPost:slug}', [NewsController::class, 'show'])->name('news.show');
    Route::get('/berita/{newsPost:slug}/masuk', [NewsCommentController::class, 'signIn'])->name('news.sign-in');
    Route::post('/berita/{newsPost:slug}/komentar', [NewsCommentController::class, 'store'])->middleware('throttle:comments')->name('news.comments.store');
    Route::post('/berita/{newsPost:slug}/suka', [LikeController::class, 'post'])->middleware('throttle:likes')->name('news.like');
    Route::post('/komentar/{newsComment}/suka', [LikeController::class, 'comment'])->middleware('throttle:likes')->name('comments.like');
    Route::post('/komentar/{newsComment}/laporkan', [NewsCommentController::class, 'report'])->middleware('throttle:comment-reports')->name('comments.report');
});
