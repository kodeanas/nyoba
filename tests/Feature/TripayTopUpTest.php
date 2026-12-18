<?php

namespace Tests\Feature;

use App\Http\Controllers\StoreAccessController;
use App\Models\CoinPackage;
use App\Models\CoinTopUp;
use App\Models\Player;
use App\Models\Setting;
use App\Models\User;
use App\PaymentGateway;
use App\TopUpStatus;
use Database\Seeders\ServerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TripayTopUpTest extends TestCase
{
    use RefreshDatabase;

    private const MERCHANT_CODE = 'T0001';

    private const PRIVATE_KEY = 'tripay-private-TEST';

    private const CREATE_URL = 'https://tripay.co.id/api-sandbox/transaction/create';

    private const DETAIL_URL = 'https://tripay.co.id/api-sandbox/transaction/detail*';

    private Player $player;

    private CoinPackage $package;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.tripay.merchant_code' => self::MERCHANT_CODE,
            'services.tripay.api_key' => 'tripay-api-TEST',
            'services.tripay.private_key' => self::PRIVATE_KEY,
            'services.tripay.is_production' => false,
            'services.tripay.customer_email_domain' => 'player.evertalemc.id',
            'services.midtrans.server_key' => 'SB-Mid-server-TEST',
            'services.midtrans.client_key' => 'SB-Mid-client-TEST',
            'services.midtrans.is_production' => false,
        ]);

        Http::preventStrayRequests();
        Setting::put(Setting::PAYMENT_GATEWAY, PaymentGateway::Tripay->value);

        $this->seed(ServerSeeder::class);
        $this->player = Player::factory()->withCoins(0)->create(['name' => 'Nala.Blu']);
        $this->package = CoinPackage::factory()->create(['name' => 'Peti Coin', 'coin_amount' => 500, 'price' => 50_000]);
    }

    private function actingAsPlayer(Player $player): static
    {
        return $this->withSession([StoreAccessController::SESSION_KEY => ['name' => $player->name, 'edition' => $player->edition]]);
    }

    private function tripayTopUp(array $attributes = []): CoinTopUp
    {
        return CoinTopUp::factory()->tripay()->for($this->player)->create(['coin_amount' => 500, 'price' => 50_000, ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function transactionDetail(CoinTopUp $topUp, string $status, array $overrides = []): array
    {
        return [
            'reference' => $topUp->gateway_transaction_id,
            'merchant_ref' => $topUp->code,
            'payment_method' => 'QRIS',
            'amount' => $topUp->price,
            'fee_merchant' => 1_100,
            'fee_customer' => 0,
            'total_fee' => 1_100,
            'amount_received' => $topUp->price - 1_100,
            'status' => $status,
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function fakeDetailApi(CoinTopUp $topUp, string $status, array $overrides = []): void
    {
        Http::fake([self::DETAIL_URL => Http::response(['success' => true, 'message' => '', 'data' => $this->transactionDetail($topUp, $status, $overrides)])]);
    }

    /**
     * Callback dengan signature yang benar (HMAC-SHA256 isi mentah + private key).
     */
    private function sendCallback(CoinTopUp|string $topUp, string $status, ?string $signature = null): TestResponse
    {
        $merchantRef = $topUp instanceof CoinTopUp ? $topUp->code : $topUp;
        $body = json_encode(['reference' => 'DEV-T1', 'merchant_ref' => $merchantRef, 'payment_method_code' => 'QRIS', 'total_amount' => 50_000, 'status' => $status]);

        return $this->call('POST', route('tripay.callback'), server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_CALLBACK_EVENT' => 'payment_status',
            'HTTP_X_CALLBACK_SIGNATURE' => $signature ?? hash_hmac('sha256', $body, self::PRIVATE_KEY),
        ], content: $body);
    }

    public function test_checkout_creates_a_qris_transaction_at_the_exact_price(): void
    {
        Http::fake([self::CREATE_URL => Http::response(['success' => true, 'message' => '', 'data' => [
            'reference' => 'DEV-T123', 'status' => 'UNPAID', 'checkout_url' => 'https://tripay.co.id/checkout/DEV-T123',
            'qr_url' => 'https://tripay.co.id/qr/DEV-T123', 'qr_string' => '000201010212',
        ]])]);

        $response = $this->actingAsPlayer($this->player)->post(route('evertalemc.topups.store'), ['coin_package_id' => $this->package->id]);

        $topUp = CoinTopUp::query()->sole();
        $response->assertRedirect(route('evertalemc.topups.show', $topUp));

        $this->assertSame(PaymentGateway::Tripay, $topUp->gateway);
        $this->assertSame(['DEV-T123', 'https://tripay.co.id/qr/DEV-T123', 'sandbox', null], [$topUp->gateway_transaction_id, $topUp->qr_url, $topUp->gateway_mode, $topUp->snap_token]);

        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === self::CREATE_URL
            && $request->hasHeader('Authorization', 'Bearer tripay-api-TEST')
            && $request['method'] === 'QRIS'
            && $request['merchant_ref'] === $topUp->code
            && (int) $request['amount'] === 50_000
            && (int) $request['order_items'][0]['price'] === 50_000
            && $request['customer_email'] === 'nalablu@player.evertalemc.id'
            && $request['callback_url'] === route('tripay.callback')
            && (int) $request['expired_time'] === $topUp->expires_at->getTimestamp()
            && $request['signature'] === hash_hmac('sha256', self::MERCHANT_CODE.$topUp->code.'50000', self::PRIVATE_KEY));
    }

    public function test_show_page_displays_the_qr_and_polls_the_status(): void
    {
        $topUp = $this->tripayTopUp();
        $this->fakeDetailApi($topUp, 'UNPAID');

        $this->actingAsPlayer($this->player)->get(route('evertalemc.topups.show', $topUp))
            ->assertOk()
            ->assertSee($topUp->qr_url, false)
            ->assertSee(route('evertalemc.topups.status', $topUp), false)
            ->assertDontSee('data-snap-pay', false);
    }

    public function test_tripay_error_marks_the_top_up_failed(): void
    {
        Http::fake([self::CREATE_URL => Http::response(['success' => false, 'message' => 'Payment channel is not enabled'], 400)]);

        $this->actingAsPlayer($this->player)->from(route('evertalemc.topups.index'))
            ->post(route('evertalemc.topups.store'), ['coin_package_id' => $this->package->id])
            ->assertRedirect(route('evertalemc.topups.index'))
            ->assertSessionHas('error');

        $this->assertSame(TopUpStatus::Failed, CoinTopUp::query()->sole()->status);
    }

    public function test_unfinished_midtrans_payment_is_not_reused_after_switching_to_tripay(): void
    {
        CoinTopUp::factory()->for($this->player)->create(['coin_package_id' => $this->package->id, 'coin_amount' => 500, 'price' => 50_000]);
        Http::fake([self::CREATE_URL => Http::response(['success' => true, 'data' => ['reference' => 'DEV-T9', 'status' => 'UNPAID', 'qr_url' => 'https://tripay.co.id/qr/DEV-T9']])]);

        $this->actingAsPlayer($this->player)->post(route('evertalemc.topups.store'), ['coin_package_id' => $this->package->id]);

        $this->assertSame(2, CoinTopUp::query()->count());
        $this->assertSame('DEV-T9', CoinTopUp::query()->latest('id')->first()->gateway_transaction_id);
    }

    public function test_paid_callback_credits_coins_exactly_once(): void
    {
        $topUp = $this->tripayTopUp();
        $this->fakeDetailApi($topUp, 'PAID');

        $this->sendCallback($topUp, 'PAID')->assertOk()->assertExactJson(['success' => true]);
        $this->sendCallback($topUp, 'PAID')->assertOk();

        $this->assertSame(TopUpStatus::Paid, $topUp->refresh()->status);
        $this->assertSame(500, $this->player->refresh()->coin_balance);
        $this->assertSame(1, $topUp->coinTransactions()->count());
    }

    public function test_callback_with_a_bad_signature_is_rejected(): void
    {
        $topUp = $this->tripayTopUp();

        $this->sendCallback($topUp, 'PAID', signature: hash_hmac('sha256', 'lain', 'kunci-palsu'))->assertForbidden();

        $this->assertSame(TopUpStatus::Pending, $topUp->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_coins_follow_the_detail_api_not_the_callback_body(): void
    {
        $topUp = $this->tripayTopUp();
        $this->fakeDetailApi($topUp, 'UNPAID');

        $this->sendCallback($topUp, 'PAID')->assertOk();

        $this->assertSame(TopUpStatus::Pending, $topUp->refresh()->status);
        $this->assertSame(0, $this->player->refresh()->coin_balance);
    }

    public function test_mismatched_amount_is_not_credited(): void
    {
        $topUp = $this->tripayTopUp();
        $this->fakeDetailApi($topUp, 'PAID', ['amount' => 1_000]);

        $this->sendCallback($topUp, 'PAID');

        $this->assertSame(TopUpStatus::Pending, $topUp->refresh()->status);
        $this->assertSame(0, $this->player->refresh()->coin_balance);
        $this->assertStringContainsString('Tripay tidak cocok', $topUp->note);
    }

    public function test_expired_payment_is_marked_expired(): void
    {
        $topUp = $this->tripayTopUp();
        $this->fakeDetailApi($topUp, 'EXPIRED');

        $this->sendCallback($topUp, 'EXPIRED');

        $this->assertSame(TopUpStatus::Expired, $topUp->refresh()->status);
    }

    public function test_refund_after_payment_takes_the_coins_back(): void
    {
        $topUp = $this->tripayTopUp();
        Http::fake([self::DETAIL_URL => Http::sequence()
            ->push(['success' => true, 'data' => $this->transactionDetail($topUp, 'PAID')])
            ->push(['success' => true, 'data' => $this->transactionDetail($topUp, 'REFUND')])]);

        $this->sendCallback($topUp, 'PAID');
        $this->assertSame(500, $this->player->refresh()->coin_balance);

        $this->sendCallback($topUp, 'REFUND');

        $this->assertSame(TopUpStatus::Reversed, $topUp->refresh()->status);
        $this->assertSame(0, $this->player->refresh()->coin_balance);
    }

    public function test_unknown_transaction_callback_is_acknowledged(): void
    {
        $this->sendCallback('TOPUP-TIDAKADA', 'PAID')->assertOk()->assertExactJson(['success' => true]);
    }

    public function test_status_endpoint_reports_a_payment_and_only_to_its_owner(): void
    {
        $topUp = $this->tripayTopUp();
        $this->fakeDetailApi($topUp, 'PAID');

        $this->actingAsPlayer(Player::factory()->create())->getJson(route('evertalemc.topups.status', $topUp))->assertNotFound();

        $this->actingAsPlayer($this->player)->getJson(route('evertalemc.topups.status', $topUp))
            ->assertOk()
            ->assertExactJson(['status' => 'paid']);

        $this->assertSame(500, $this->player->refresh()->coin_balance);
    }

    public function test_old_midtrans_top_ups_are_still_checked_with_midtrans(): void
    {
        $midtransTopUp = CoinTopUp::factory()->overdue()->for($this->player)->create(['price' => 25_000]);
        $tripayTopUp = $this->tripayTopUp(['expires_at' => now()->subMinutes(10)]);

        Http::fake([
            "https://api.sandbox.midtrans.com/v2/{$midtransTopUp->code}/status" => Http::response(['status_code' => '404']),
            self::DETAIL_URL => Http::response(['success' => true, 'data' => $this->transactionDetail($tripayTopUp, 'EXPIRED')]),
        ]);

        $this->artisan('topup:sinkron')->assertSuccessful();

        $this->assertSame(TopUpStatus::Expired, $midtransTopUp->refresh()->status);
        $this->assertSame(TopUpStatus::Expired, $tripayTopUp->refresh()->status);
    }

    public function test_admin_switches_the_payment_gateway_in_global_setting(): void
    {
        Setting::put(Setting::PAYMENT_GATEWAY, PaymentGateway::Midtrans->value);
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.settings', ['tab' => 'pembayaran']))
            ->assertOk()
            ->assertSee(route('tripay.callback'))
            ->assertSee(route('midtrans.notification'));

        $this->put(route('admin.settings.update'), ['tab' => 'pembayaran', 'payment_gateway' => 'tripay'])
            ->assertRedirect(route('admin.settings', ['tab' => 'pembayaran']));

        $this->assertSame(PaymentGateway::Tripay, PaymentGateway::active());
    }

    public function test_gateway_without_keys_cannot_be_activated(): void
    {
        Setting::put(Setting::PAYMENT_GATEWAY, PaymentGateway::Midtrans->value);
        config(['services.tripay.api_key' => null]);
        $this->actingAs(User::factory()->create());

        $this->put(route('admin.settings.update'), ['tab' => 'pembayaran', 'payment_gateway' => 'tripay'])
            ->assertSessionHasErrors('payment_gateway');

        $this->assertSame(PaymentGateway::Midtrans, PaymentGateway::active());
    }
}
