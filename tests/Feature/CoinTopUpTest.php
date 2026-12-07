<?php

namespace Tests\Feature;

use App\CoinTransactionType;
use App\Http\Controllers\StoreAccessController;
use App\Models\CoinPackage;
use App\Models\CoinTopUp;
use App\Models\Player;
use App\Models\Setting;
use App\Services\MidtransSnap;
use App\TopUpStatus;
use Database\Seeders\ServerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CoinTopUpTest extends TestCase
{
    use RefreshDatabase;

    private const SERVER_KEY = 'SB-Mid-server-TEST';

    private const SNAP_URL = 'https://app.sandbox.midtrans.com/snap/v1/transactions';

    private Player $player;

    private CoinPackage $package;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.midtrans.server_key' => self::SERVER_KEY,
            'services.midtrans.client_key' => 'SB-Mid-client-TEST',
            'services.midtrans.signature_key' => null,
            'services.midtrans.is_production' => false,
        ]);

        Http::preventStrayRequests();

        $this->seed(ServerSeeder::class);
        $this->player = Player::factory()->withCoins(0)->create(['name' => 'NalaBlu']);
        $this->package = CoinPackage::factory()->create(['name' => 'Peti Coin', 'coin_amount' => 500, 'price' => 50_000]);
    }

    private function actingAsPlayer(Player $player): static
    {
        return $this->withSession([StoreAccessController::SESSION_KEY => ['name' => $player->name, 'edition' => $player->edition]]);
    }

    private function fakeSnapToken(): void
    {
        Http::fake([self::SNAP_URL => Http::response(['token' => 'snap-token-123', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-123'], 201)]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function gatewayStatus(CoinTopUp $topUp, string $transactionStatus, array $overrides = []): array
    {
        return [
            'status_code' => $transactionStatus === 'settlement' ? '200' : '201',
            'transaction_id' => 'trx-'.$topUp->code,
            'order_id' => $topUp->code,
            'gross_amount' => number_format($topUp->price, 2, '.', ''),
            'payment_type' => 'qris',
            'transaction_status' => $transactionStatus,
            'fraud_status' => 'accept',
            ...$overrides,
        ];
    }

    private function fakeStatusApi(CoinTopUp $topUp, string $transactionStatus, array $overrides = []): void
    {
        Http::fake(["https://api.sandbox.midtrans.com/v2/{$topUp->code}/status" => Http::response($this->gatewayStatus($topUp, $transactionStatus, $overrides))]);
    }

    /**
     * Notifikasi dengan signature yang benar (SHA512 order_id + status_code + gross_amount + server key).
     */
    private function sendNotification(CoinTopUp $topUp, string $transactionStatus, ?string $signature = null): TestResponse
    {
        $payload = $this->gatewayStatus($topUp, $transactionStatus);
        $payload['signature_key'] = $signature ?? hash('sha512', $payload['order_id'].$payload['status_code'].$payload['gross_amount'].self::SERVER_KEY);

        return $this->postJson(route('midtrans.notification'), $payload);
    }

    public function test_guest_is_sent_to_the_nickname_gate(): void
    {
        $this->get(route('evertalemc.topups.index'))->assertRedirect(route('evertalemc.store'));
    }

    public function test_page_lists_only_active_packages(): void
    {
        CoinPackage::factory()->inactive()->create(['name' => 'Paket Rahasia']);

        $this->actingAsPlayer($this->player)->get(route('evertalemc.topups.index'))
            ->assertOk()
            ->assertSee('Peti Coin')
            ->assertSee('Rp50.000')
            ->assertDontSee('Paket Rahasia')
            ->assertSee('Bayar sekarang');
    }

    public function test_new_players_start_with_zero_coins(): void
    {
        $this->post(route('evertalemc.store.access'), ['nickname' => 'PemainBaru', 'edition' => 'java']);

        $this->assertSame(0, Player::query()->where('name', 'PemainBaru')->sole()->coin_balance);
    }

    public function test_checkout_creates_a_pending_top_up_with_a_qris_only_snap_transaction(): void
    {
        $this->fakeSnapToken();

        $response = $this->actingAsPlayer($this->player)->post(route('evertalemc.topups.store'), ['coin_package_id' => $this->package->id]);

        $topUp = CoinTopUp::query()->sole();
        $response->assertRedirect(route('evertalemc.topups.show', $topUp))->assertSessionHas('open_payment', true);

        $this->assertSame(TopUpStatus::Pending, $topUp->status);
        $this->assertSame([500, 50_000, 'snap-token-123'], [$topUp->coin_amount, $topUp->price, $topUp->snap_token]);
        $this->assertSame(0, $this->player->refresh()->coin_balance);

        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === self::SNAP_URL
            && $request->hasHeader('Authorization', 'Basic '.base64_encode(self::SERVER_KEY.':'))
            && $request['transaction_details'] === ['order_id' => $topUp->code, 'gross_amount' => 50_000]
            && $request['item_details'][0]['price'] === 50_000
            && $request['enabled_payments'] === ['other_qris']
            && $request['expiry']['duration'] === CoinTopUp::PAYMENT_WINDOW_MINUTES);
    }

    public function test_custom_amount_is_offered_with_the_default_limits(): void
    {
        $this->actingAsPlayer($this->player)->get(route('evertalemc.topups.index'))
            ->assertOk()
            ->assertSee('Jumlah lain')
            ->assertSee('min. 5 · maks. 10.000 Coin');
    }

    public function test_player_buys_a_custom_amount_of_coins_at_one_thousand_rupiah_each(): void
    {
        $this->fakeSnapToken();

        $this->actingAsPlayer($this->player)
            ->post(route('evertalemc.topups.store'), ['coin_package_id' => 'custom', 'custom_coins' => '37'])
            ->assertSessionHasNoErrors();

        $topUp = CoinTopUp::query()->sole();
        $this->assertSame([null, 'Jumlah custom', 37, 37_000], [$topUp->coin_package_id, $topUp->package_name, $topUp->coin_amount, $topUp->price]);
        Http::assertSent(fn (HttpRequest $request): bool => $request['transaction_details']['gross_amount'] === 37_000);

        $this->fakeStatusApi($topUp, 'settlement');
        $this->actingAsPlayer($this->player)->get(route('evertalemc.topups.show', $topUp))->assertOk();
        $this->assertSame(37, $this->player->refresh()->coin_balance);
    }

    public function test_custom_amount_must_stay_within_the_admin_limits(): void
    {
        Setting::put(Setting::CUSTOM_TOPUP_MIN_PRICE, '5000');
        Setting::put(Setting::CUSTOM_TOPUP_MAX_PRICE, '500000');

        foreach (['4' => 'Minimal 5 Coin.', '501' => 'Maksimal 500 Coin.', '' => 'Isi jumlah Coin yang mau dibeli.', '2.5' => 'Jumlah Coin harus angka bulat.'] as $coins => $message) {
            $this->actingAsPlayer($this->player)
                ->post(route('evertalemc.topups.store'), ['coin_package_id' => 'custom', 'custom_coins' => (string) $coins])
                ->assertSessionHasErrors(['custom_coins' => $message]);
        }

        $this->assertDatabaseCount('coin_top_ups', 0);
    }

    public function test_custom_amount_can_be_turned_off(): void
    {
        Setting::put(Setting::CUSTOM_TOPUP_ENABLED, '0');

        $this->actingAsPlayer($this->player)->get(route('evertalemc.topups.index'))->assertOk()->assertDontSee('Jumlah lain');
        $this->actingAsPlayer($this->player)
            ->post(route('evertalemc.topups.store'), ['coin_package_id' => 'custom', 'custom_coins' => '37'])
            ->assertSessionHasErrors('coin_package_id');
        $this->assertDatabaseCount('coin_top_ups', 0);
    }

    public function test_reopening_checkout_for_the_same_custom_amount_reuses_the_unfinished_payment(): void
    {
        $existing = CoinTopUp::factory()->for($this->player)->create(['coin_package_id' => null, 'coin_amount' => 37, 'price' => 37_000]);

        $this->actingAsPlayer($this->player)
            ->post(route('evertalemc.topups.store'), ['coin_package_id' => 'custom', 'custom_coins' => '37'])
            ->assertRedirect(route('evertalemc.topups.show', $existing));

        Http::assertNothingSent();
    }

    public function test_coin_mutations_are_paginated_and_searchable(): void
    {
        $this->player->applyCoinChange(500, CoinTransactionType::TopUp, 'Top up awal');
        foreach (range(1, 12) as $number) {
            $this->player->applyCoinChange(-1, CoinTransactionType::Purchase, sprintf('Beli Noctis (EVT-%04d)', $number));
        }

        $this->actingAsPlayer($this->player)->get(route('evertalemc.topups.index'))
            ->assertOk()
            ->assertSee('EVT-0012')
            ->assertDontSee('EVT-0002')
            ->assertSee('halaman_mutasi=2', false);

        $this->actingAsPlayer($this->player)->get(route('evertalemc.topups.index', ['halaman_mutasi' => 2]))
            ->assertSee('EVT-0002')
            ->assertSee('Top up awal');

        $this->actingAsPlayer($this->player)->get(route('evertalemc.topups.index', ['cari_mutasi' => 'EVT-0007']))
            ->assertSee('EVT-0007')
            ->assertDontSee('EVT-0008');

        $this->actingAsPlayer($this->player)->get(route('evertalemc.topups.index', ['cari_mutasi' => 'Lunaris']))
            ->assertSee('Tidak ada mutasi yang cocok');
    }

    public function test_show_page_opens_the_snap_popup(): void
    {
        $topUp = CoinTopUp::factory()->for($this->player)->create(['snap_token' => 'snap-token-abc']);
        Http::fake(['https://api.sandbox.midtrans.com/*' => Http::response(['status_code' => '404', 'status_message' => "Transaction doesn't exist."], 404)]);

        $this->actingAsPlayer($this->player)->get(route('evertalemc.topups.show', $topUp))
            ->assertOk()
            ->assertSee('data-snap-token="snap-token-abc"', false)
            ->assertSee('https://app.sandbox.midtrans.com/snap/snap.js', false)
            ->assertSee('Bayar dengan QRIS');
    }

    public function test_reopening_checkout_for_the_same_package_reuses_the_unfinished_payment(): void
    {
        $existing = CoinTopUp::factory()->for($this->player)->create(['coin_package_id' => $this->package->id]);

        $this->actingAsPlayer($this->player)->post(route('evertalemc.topups.store'), ['coin_package_id' => $this->package->id])
            ->assertRedirect(route('evertalemc.topups.show', $existing));

        $this->assertSame(1, CoinTopUp::query()->count());
        Http::assertNothingSent();
    }

    public function test_unfinished_payment_from_another_midtrans_mode_is_not_reused(): void
    {
        $this->fakeSnapToken();
        $fromProduction = CoinTopUp::factory()->for($this->player)->create([
            'coin_package_id' => $this->package->id,
            'snap_redirect_url' => 'https://app.midtrans.com/snap/v4/redirection/old-token',
        ]);

        $this->actingAsPlayer($this->player)->post(route('evertalemc.topups.store'), ['coin_package_id' => $this->package->id]);

        $this->assertSame(2, CoinTopUp::query()->count());
        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === self::SNAP_URL);

        Http::fake(['https://api.sandbox.midtrans.com/*' => Http::response(['status_code' => '404'], 404)]);
        $this->actingAsPlayer($this->player)->get(route('evertalemc.topups.show', $fromProduction))
            ->assertOk()
            ->assertDontSee('data-snap-token', false)
            ->assertSee('buat top up baru');
    }

    public function test_notifications_can_be_signed_with_a_separate_signature_secret_key(): void
    {
        config(['services.midtrans.signature_key' => 'Mid-server-SIGNATURE']);
        $topUp = CoinTopUp::factory()->for($this->player)->create();
        $this->fakeStatusApi($topUp, 'settlement');
        $payload = $this->gatewayStatus($topUp, 'settlement');
        $sign = fn (string $key): string => hash('sha512', $payload['order_id'].$payload['status_code'].$payload['gross_amount'].$key);

        $this->postJson(route('midtrans.notification'), [...$payload, 'signature_key' => $sign(self::SERVER_KEY)])->assertForbidden();
        $this->postJson(route('midtrans.notification'), [...$payload, 'signature_key' => $sign('Mid-server-SIGNATURE')])->assertOk();

        $this->assertSame(TopUpStatus::Paid, $topUp->refresh()->status);
    }

    public function test_inactive_package_cannot_be_bought(): void
    {
        $hidden = CoinPackage::factory()->inactive()->create();

        $this->actingAsPlayer($this->player)->post(route('evertalemc.topups.store'), ['coin_package_id' => $hidden->id])
            ->assertSessionHasErrors('coin_package_id');
    }

    public function test_midtrans_error_marks_the_top_up_failed(): void
    {
        Http::fake([self::SNAP_URL => Http::response(['error_messages' => ['Access denied']], 401)]);

        $this->actingAsPlayer($this->player)->from(route('evertalemc.topups.index'))
            ->post(route('evertalemc.topups.store'), ['coin_package_id' => $this->package->id])
            ->assertRedirect(route('evertalemc.topups.index'))
            ->assertSessionHas('error');

        $this->assertSame(TopUpStatus::Failed, CoinTopUp::query()->sole()->status);
    }

    public function test_top_up_is_unavailable_without_midtrans_keys(): void
    {
        config(['services.midtrans.server_key' => null]);

        $this->actingAsPlayer($this->player)->post(route('evertalemc.topups.store'), ['coin_package_id' => $this->package->id])
            ->assertSessionHas('error');

        $this->assertSame(0, CoinTopUp::query()->count());
    }

    public function test_players_cannot_open_someone_elses_top_up(): void
    {
        $topUp = CoinTopUp::factory()->create();

        $this->actingAsPlayer($this->player)->get(route('evertalemc.topups.show', $topUp))->assertNotFound();
    }

    public function test_settlement_notification_credits_coins_exactly_once(): void
    {
        $topUp = CoinTopUp::factory()->for($this->player)->create(['coin_amount' => 500, 'price' => 50_000]);
        $this->fakeStatusApi($topUp, 'settlement');

        $this->sendNotification($topUp, 'settlement')->assertOk();
        $this->sendNotification($topUp, 'settlement')->assertOk();

        $topUp->refresh();
        $this->assertSame(TopUpStatus::Paid, $topUp->status);
        $this->assertNotNull($topUp->paid_at);
        $this->assertSame(500, $this->player->refresh()->coin_balance);

        $transaction = $this->player->coinTransactions()->sole();
        $this->assertSame([500, 500, CoinTransactionType::TopUp], [$transaction->amount, $transaction->balance_after, $transaction->type]);
        $this->assertTrue($transaction->reference->is($topUp));
    }

    public function test_notification_with_a_bad_signature_is_rejected(): void
    {
        $topUp = CoinTopUp::factory()->for($this->player)->create();

        $this->sendNotification($topUp, 'settlement', str_repeat('a', 128))->assertForbidden();

        $this->assertSame(TopUpStatus::Pending, $topUp->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_coins_follow_the_status_api_not_the_notification_body(): void
    {
        $topUp = CoinTopUp::factory()->for($this->player)->create();
        $this->fakeStatusApi($topUp, 'pending');

        $this->sendNotification($topUp, 'settlement')->assertOk();

        $this->assertSame(TopUpStatus::Pending, $topUp->refresh()->status);
        $this->assertSame(0, $this->player->refresh()->coin_balance);
    }

    public function test_mismatched_amount_is_not_credited(): void
    {
        $topUp = CoinTopUp::factory()->for($this->player)->create(['price' => 50_000]);
        $this->fakeStatusApi($topUp, 'settlement', ['gross_amount' => '1000.00']);

        $topUp->syncWithGateway(app(MidtransSnap::class));

        $this->assertSame(TopUpStatus::Pending, $topUp->refresh()->status);
        $this->assertSame(0, $this->player->refresh()->coin_balance);
        $this->assertNotNull($topUp->note);
    }

    public function test_expired_payment_is_marked_expired(): void
    {
        $topUp = CoinTopUp::factory()->for($this->player)->create();
        $this->fakeStatusApi($topUp, 'expire');

        $this->sendNotification($topUp, 'expire')->assertOk();

        $this->assertSame(TopUpStatus::Expired, $topUp->refresh()->status);
    }

    public function test_late_pending_notification_does_not_undo_a_payment(): void
    {
        $topUp = CoinTopUp::factory()->for($this->player)->paid()->create();
        $this->fakeStatusApi($topUp, 'pending');

        $this->sendNotification($topUp, 'pending')->assertOk();

        $this->assertSame(TopUpStatus::Paid, $topUp->refresh()->status);
    }

    public function test_refund_after_payment_takes_the_coins_back(): void
    {
        $topUp = CoinTopUp::factory()->for($this->player)->create(['coin_amount' => 500]);
        Http::fake(["https://api.sandbox.midtrans.com/v2/{$topUp->code}/status" => Http::sequence()
            ->push($this->gatewayStatus($topUp, 'settlement'))
            ->push($this->gatewayStatus($topUp, 'refund'))]);

        $this->sendNotification($topUp, 'settlement')->assertOk();
        $this->sendNotification($topUp, 'refund')->assertOk();

        $this->assertSame(TopUpStatus::Reversed, $topUp->refresh()->status);
        $this->assertSame(0, $this->player->refresh()->coin_balance);
        $this->assertSame([500, -500], $this->player->coinTransactions()->orderBy('id')->pluck('amount')->all());
    }

    public function test_refund_never_makes_the_balance_negative(): void
    {
        $topUp = CoinTopUp::factory()->for($this->player)->paid()->create(['coin_amount' => 500]);
        $this->player->update(['coin_balance' => 200]);
        $this->fakeStatusApi($topUp, 'deny');

        $this->sendNotification($topUp, 'deny')->assertOk();

        $this->assertSame(TopUpStatus::Reversed, $topUp->refresh()->status);
        $this->assertSame(0, $this->player->refresh()->coin_balance);
        $this->assertStringContainsString('300 Coin', $topUp->note);
    }

    public function test_unknown_order_notification_is_acknowledged(): void
    {
        $topUp = CoinTopUp::factory()->make(['code' => 'TOPUP-TESTDASHBRD']);

        $this->sendNotification($topUp, 'settlement')->assertOk()->assertSee('Ignored');
    }

    public function test_show_page_checks_the_status_and_shows_the_credited_coins(): void
    {
        $topUp = CoinTopUp::factory()->for($this->player)->create(['coin_amount' => 500]);
        $this->fakeStatusApi($topUp, 'settlement');

        $this->actingAsPlayer($this->player)->get(route('evertalemc.topups.show', $topUp))
            ->assertOk()
            ->assertSee('Pembayaran berhasil!')
            ->assertDontSee('data-snap-token', false);

        $this->assertSame(500, $this->player->refresh()->coin_balance);
    }

    public function test_sync_command_expires_overdue_top_ups_that_were_never_paid(): void
    {
        $abandoned = CoinTopUp::factory()->for($this->player)->overdue()->create();
        $paidLate = CoinTopUp::factory()->for($this->player)->overdue()->create(['coin_amount' => 250]);
        $fresh = CoinTopUp::factory()->for($this->player)->create();

        Http::fake([
            "https://api.sandbox.midtrans.com/v2/{$abandoned->code}/status" => Http::response(['status_code' => '404', 'status_message' => "Transaction doesn't exist."], 404),
            "https://api.sandbox.midtrans.com/v2/{$paidLate->code}/status" => Http::response($this->gatewayStatus($paidLate, 'settlement')),
        ]);

        $this->artisan('topup:sinkron')->assertSuccessful();

        $this->assertSame(TopUpStatus::Expired, $abandoned->refresh()->status);
        $this->assertSame(TopUpStatus::Paid, $paidLate->refresh()->status);
        $this->assertSame(TopUpStatus::Pending, $fresh->refresh()->status);
        $this->assertSame(250, $this->player->refresh()->coin_balance);
    }
}
