<?php

namespace App\Providers;

use App\Models\CoinTopUp;
use App\Models\GalleryPost;
use App\Models\NewsComment;
use App\Models\NewsPost;
use App\Models\Order;
use App\Services\ServerStatus;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        /** Snapshot plugin dibaca sekali per request walau dipakai di banyak tempat (navbar, home, store, dst.). */
        $this->app->scoped(ServerStatus::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        /** URL resource berbahasa Indonesia, mis. /dapur-belakang/kategori-produk/tambah. */
        Route::resourceVerbs([
            'create' => 'tambah',
            'edit' => 'ubah',
        ]);

        /** Pagination bertema gelap Evertale untuk semua ->links() (publik & admin). */
        Paginator::defaultView('pagination.evertale');

        /** Waktu relatif berbahasa Indonesia, mis. "2 jam yang lalu". */
        Date::setLocale('id');

        /** Nama pendek di kolom *_type (likes, mutasi Coin), bukan nama class. */
        Relation::morphMap([
            'news_post' => NewsPost::class,
            'news_comment' => NewsComment::class,
            'gallery_post' => GalleryPost::class,
            'order' => Order::class,
            'coin_top_up' => CoinTopUp::class,
        ]);
    }
}
