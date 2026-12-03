<?php

namespace Tests\Feature;

use App\Http\Controllers\StoreAccessController;
use Database\Seeders\ServerSeeder;
use Database\Seeders\StoreCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StoreAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([ServerSeeder::class, StoreCatalogSeeder::class]);
    }

    public function test_store_shows_only_the_nickname_form_before_a_player_enters(): void
    {
        $response = $this->get(route('evertalemc.store'));

        $response->assertOk();
        $response->assertSee('Masuk ke Store');
        $response->assertSee('name="edition" value="java"', false);
        $response->assertSee('name="edition" value="bedrock"', false);
        $response->assertSee('name="nickname"', false);
        $response->assertDontSee('Noctis');
        $response->assertDontSee('Top Customer');
    }

    public function test_player_with_a_valid_java_nickname_can_open_the_store(): void
    {
        $response = $this->post(route('evertalemc.store.access'), [
            'edition' => 'java',
            'nickname' => '  NalaBlu_01  ',
        ]);

        $response->assertRedirect(route('evertalemc.store'));
        $response->assertSessionHas(StoreAccessController::SESSION_KEY, [
            'name' => 'NalaBlu_01',
            'edition' => 'java',
            'uuid' => null,
        ]);

        $this->get(route('evertalemc.store'))
            ->assertOk()
            ->assertSee('Halo, NalaBlu_01!')
            ->assertSee('Java Edition')
            ->assertSee('Kantong')
            ->assertDontSee('Masuk ke Store');
    }

    public function test_bedrock_gamertag_may_contain_spaces(): void
    {
        $response = $this->post(route('evertalemc.store.access'), [
            'edition' => 'bedrock',
            'nickname' => 'Ayu Chan 07',
        ]);

        $response->assertRedirect(route('evertalemc.store'));
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas(StoreAccessController::SESSION_KEY.'.edition', 'bedrock');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function bedrockGamertagProvider(): array
    {
        return [
            'pakai spasi' => ['Ayu Chan 07'],
            'pakai underscore' => ['Ayu_Chan_07'],
            'prefix floodgate' => ['.Ayu_Chan'],
        ];
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function invalidAccessProvider(): array
    {
        return [
            'edisi kosong' => [['nickname' => 'NalaBlu'], 'edition'],
            'edisi tidak dikenal' => [['edition' => 'pocket', 'nickname' => 'NalaBlu'], 'edition'],
            'nickname kosong' => [['edition' => 'java', 'nickname' => ''], 'nickname'],
            'nickname terlalu pendek' => [['edition' => 'java', 'nickname' => 'ab'], 'nickname'],
            'nickname terlalu panjang' => [['edition' => 'java', 'nickname' => 'NamaYangKepanjangan'], 'nickname'],
            'java tidak boleh spasi' => [['edition' => 'java', 'nickname' => 'Nala Blu'], 'nickname'],
            'bedrock tidak boleh simbol' => [['edition' => 'bedrock', 'nickname' => 'Nala-Blu!'], 'nickname'],
            'bedrock prefix selain titik' => [['edition' => 'bedrock', 'nickname' => '#AyuChan'], 'nickname'],
        ];
    }

    /**
     * @param  array<string, string>  $payload
     */
    #[DataProvider('invalidAccessProvider')]
    public function test_invalid_access_is_rejected_and_store_stays_hidden(array $payload, string $invalidField): void
    {
        $response = $this->from(route('evertalemc.store'))->post(route('evertalemc.store.access'), $payload);

        $response->assertRedirect(route('evertalemc.store'));
        $response->assertSessionHasErrors($invalidField);
        $response->assertSessionMissing(StoreAccessController::SESSION_KEY);
    }

    public function test_player_can_switch_account_to_hide_the_store_again(): void
    {
        $response = $this->withSession([StoreAccessController::SESSION_KEY => ['name' => 'Steve', 'edition' => 'java']])
            ->delete(route('evertalemc.store.leave'));

        $response->assertRedirect(route('evertalemc.store'));
        $response->assertSessionMissing(StoreAccessController::SESSION_KEY);
    }
}
