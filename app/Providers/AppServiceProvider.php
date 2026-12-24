<?php

namespace App\Providers;

use App\Models\GalleryPost;
use App\Models\NewsComment;
use App\Models\NewsPost;
use App\Models\Order;
use App\Models\Server;
use App\Services\ServerStatus;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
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

        /** route('server.*') di luar halaman /{server} (landing, legal, 404, admin) mengarah ke server utama. */
        URL::defaults(['server' => Server::PRIMARY_SLUG]);

        /** Waktu relatif berbahasa Indonesia, mis. "2 jam yang lalu". */
        Date::setLocale('id');

        /** Nama pendek di kolom *_type (likes), bukan nama class. */
        Relation::morphMap([
            'news_post' => NewsPost::class,
            'news_comment' => NewsComment::class,
            'gallery_post' => GalleryPost::class,
            'order' => Order::class,
        ]);

        $this->configureRateLimiting();
    }

    /**
     * Batas permintaan per fitur. Tiap limiter punya hitungan sendiri (throttle:60,1 biasa berbagi satu hitungan per IP
     * untuk semua route). Batas dibuat cukup longgar untuk pengguna seluler yang berbagi IP (CGNAT).
     */
    private function configureRateLimiting(): void
    {
        $perIp = fn (string $name, int $perMinute) => RateLimiter::for($name, fn (Request $request): Limit => Limit::perMinute($perMinute)->by($request->ip()));

        $perIp('store-access', 20);
        $perIp('checkout', 15);
        $perIp('likes', 60);
        $perIp('comments', 20);
        $perIp('comment-reports', 10);
        $perIp('player-heads', 300);
        $perIp('payment-callbacks', 300);
        $perIp('admin-login', 20);
        $perIp('webbridge', 300);
        $perIp('public-api', 60);

        /** Polling status pembayaran: dihitung per pesanan, supaya pemain di IP yang sama tidak saling menghabiskan jatah. */
        RateLimiter::for('order-status', fn (Request $request): Limit => Limit::perMinute(30)
            ->by($request->ip().'|'.$this->routeKeyOf($request->route('order'))));
    }

    /**
     * Throttle bisa berjalan sebelum route model binding, jadi parameter rute masih berupa string.
     */
    private function routeKeyOf(mixed $parameter): string
    {
        return $parameter instanceof Model ? (string) $parameter->getRouteKey() : (string) $parameter;
    }
}
