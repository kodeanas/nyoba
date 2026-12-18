<?php

namespace Tests\Feature\Admin;

use App\DiscountType;
use App\Http\Requests\Admin\ProductRequest;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\Models\User;
use App\ProductDisplayType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    private Server $evertale;

    private Server $jackals;

    private ProductCategory $rankCategory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        $this->evertale = Server::factory()->create(['name' => 'EvertaleMC', 'slug' => 'evertalemc', 'sort_order' => 1]);
        $this->jackals = Server::factory()->comingSoon()->create(['name' => 'JackalsID', 'slug' => 'jackalsid', 'sort_order' => 2]);
        $this->rankCategory = ProductCategory::factory()->for($this->evertale)->ofType(ProductDisplayType::Rank)->create(['name' => 'Rank', 'slug' => 'rank']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validRankPayload(array $overrides = []): array
    {
        return [
            'product_category_id' => $this->rankCategory->id,
            'name' => 'Lunaris',
            'slug' => '',
            'short_description' => 'Rank paling populer.',
            'badge' => 'Terlaris',
            'price' => 200_000,
            'discount_type' => 'percent',
            'discount_value' => 25,
            'duration_days' => '',
            'benefits' => "Prefix [LUNARIS]\r\n\r\n  6 /sethome  \n/repair",
            'fulfillment_mode' => 'automatic',
            'delivery_commands' => 'lp user {player} parent set lunaris',
            'sort_order' => 3,
            'is_active' => '1',
            'type_attributes' => ['tier' => 3, 'color' => '#f8d045', 'icon_path' => 'tidak-boleh-diisi-manual.png'],
            ...$overrides,
        ];
    }

    public function test_index_lists_only_products_of_the_current_server(): void
    {
        Product::factory()->for($this->rankCategory, 'category')->create(['name' => 'Lunaris']);
        $jackalsCategory = ProductCategory::factory()->for($this->jackals)->create();
        Product::factory()->for($jackalsCategory, 'category')->create(['name' => 'Kit Jackal']);

        $this->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('Lunaris')
            ->assertDontSee('Kit Jackal');
    }

    public function test_index_can_be_filtered_by_category_and_searched_by_name(): void
    {
        $tagCategory = ProductCategory::factory()->for($this->evertale)->ofType(ProductDisplayType::Cosmetic)->create(['name' => 'Tags']);
        Product::factory()->for($this->rankCategory, 'category')->create(['name' => 'Lunaris']);
        Product::factory()->for($this->rankCategory, 'category')->create(['name' => 'Noctis']);
        Product::factory()->for($tagCategory, 'category')->create(['name' => 'Legend']);

        $this->get(route('admin.products.index', ['kategori' => $tagCategory->id]))
            ->assertSee('Legend')
            ->assertDontSee('Lunaris');

        $this->get(route('admin.products.index', ['cari' => 'luna']))
            ->assertSee('Lunaris')
            ->assertDontSee('Noctis')
            ->assertDontSee('Legend');
    }

    public function test_create_form_shows_only_the_fields_of_the_selected_category_type(): void
    {
        $response = $this->get(route('admin.products.create', ['kategori' => $this->rankCategory->id]));

        $response->assertOk();
        $this->assertMatchesRegularExpression('/data-type-fields="rank"\s*>/', $response->content());
        $this->assertMatchesRegularExpression('/data-type-fields="currency"\s+hidden disabled/', $response->content());
    }

    public function test_admin_can_create_a_rank_product(): void
    {
        $response = $this->post(route('admin.products.store'), $this->validRankPayload());

        $response->assertRedirect(route('admin.products.index', ['kategori' => $this->rankCategory->id]));
        $response->assertSessionHas('status');

        $product = Product::query()->sole();
        $this->assertSame('lunaris', $product->slug);
        $this->assertSame(['Prefix [LUNARIS]', '6 /sethome', '/repair'], $product->benefits);
        $this->assertSame(['lp user {player} parent set lunaris'], $product->delivery_commands);
        $this->assertNull($product->duration_days);
        $this->assertSame(DiscountType::Percent, $product->discount_type);
        $this->assertSame(150_000, $product->final_price);
        $this->assertEquals(['tier' => 3, 'color' => '#f8d045', 'icon_path' => null, 'prefix_path' => null], $product->type_attributes, 'Path gambar hanya dari upload, bukan dari input teks.');
    }

    public function test_only_attributes_of_the_category_type_are_saved(): void
    {
        $balanceCategory = ProductCategory::factory()->for($this->evertale)->ofType(ProductDisplayType::Currency)->create();

        $this->post(route('admin.products.store'), $this->validRankPayload([
            'product_category_id' => $balanceCategory->id,
            'name' => 'Brankas',
            'type_attributes' => ['amount' => 150000, 'tier' => 9, 'color' => '#ffffff'],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(['amount' => 150000], Product::query()->sole()->type_attributes);
    }

    public function test_type_specific_fields_are_validated(): void
    {
        $this->post(route('admin.products.store'), $this->validRankPayload([
            'type_attributes' => ['tier' => '', 'color' => 'kuning'],
        ]))->assertSessionHasErrors(['type_attributes.tier', 'type_attributes.color']);

        $this->assertDatabaseCount('products', 0);
    }

    /**
     * @return array<string, array{0: string|null, 1: int|null, 2: int, 3: string|null}>
     */
    public static function discountProvider(): array
    {
        return [
            'tanpa diskon' => ['', 30, 200_000, null],
            'potongan rupiah' => ['fixed', 50_000, 150_000, '-Rp50.000'],
            'persen' => ['percent', 25, 150_000, '-25%'],
            'persen dibulatkan' => ['percent', 33, 134_000, '-33%'],
        ];
    }

    #[DataProvider('discountProvider')]
    public function test_discount_can_be_a_fixed_amount_or_a_percentage(string $type, ?int $value, int $expectedFinalPrice, ?string $expectedLabel): void
    {
        $this->post(route('admin.products.store'), $this->validRankPayload([
            'price' => 200_000,
            'discount_type' => $type,
            'discount_value' => $value,
        ]))->assertSessionHasNoErrors();

        $product = Product::query()->sole();
        $this->assertSame($expectedFinalPrice, $product->final_price);
        $this->assertSame($expectedLabel, $product->discount_label);

        if ($type === '') {
            $this->assertNull($product->discount_value, 'Nilai diskon dibuang bila tanpa diskon.');
        }
    }

    /**
     * @return array<string, array{0: string, 1: int|null, 2: string}>
     */
    public static function invalidDiscountProvider(): array
    {
        return [
            'potongan sama dengan harga' => ['fixed', 200_000, 'discount_value'],
            'persen 100' => ['percent', 100, 'discount_value'],
            'nilai kosong' => ['percent', null, 'discount_value'],
            'jenis tidak dikenal' => ['gratis', 10, 'discount_type'],
        ];
    }

    #[DataProvider('invalidDiscountProvider')]
    public function test_invalid_discount_is_rejected(string $type, ?int $value, string $errorField): void
    {
        $this->post(route('admin.products.store'), $this->validRankPayload([
            'price' => 200_000,
            'discount_type' => $type,
            'discount_value' => $value,
        ]))->assertSessionHasErrors($errorField);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_discount_cannot_push_the_price_below_the_minimum_qris_payment(): void
    {
        $this->post(route('admin.products.store'), $this->validRankPayload([
            'price' => 1_500,
            'discount_type' => 'fixed',
            'discount_value' => 600,
        ]))->assertSessionHasErrors(['discount_value' => 'Harga setelah diskon minimal Rp1.000.']);
    }

    public function test_price_must_be_a_valid_qris_amount(): void
    {
        $this->post(route('admin.products.store'), $this->validRankPayload(['price' => 999]))
            ->assertSessionHasErrors(['price' => 'Harga minimal Rp1.000.']);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_delivery_command_is_required(): void
    {
        $this->post(route('admin.products.store'), $this->validRankPayload(['delivery_commands' => "  \n "]))
            ->assertSessionHasErrors('delivery_commands');
    }

    public function test_index_shows_the_final_price_and_discount_label(): void
    {
        Product::factory()->for($this->rankCategory, 'category')->discounted(DiscountType::Percent, 25)->create(['price' => 400_000]);

        $this->get(route('admin.products.index'))
            ->assertSeeInOrder(['Rp400.000', 'Rp300.000', '-25%']);
    }

    public function test_admin_marks_a_product_as_featured(): void
    {
        $this->get(route('admin.products.create'))->assertOk()->assertSee('name="is_featured"', false);

        $this->post(route('admin.products.store'), $this->validRankPayload(['is_featured' => '1']))->assertSessionHasNoErrors();
        $this->post(route('admin.products.store'), $this->validRankPayload(['name' => 'Noctis']))->assertSessionHasNoErrors();

        $this->assertTrue(Product::query()->where('name', 'Lunaris')->sole()->is_featured);
        $this->assertFalse(Product::query()->where('name', 'Noctis')->sole()->is_featured);
    }

    public function test_product_cannot_be_put_in_a_category_of_another_server(): void
    {
        $jackalsCategory = ProductCategory::factory()->for($this->jackals)->ofType(ProductDisplayType::Rank)->create();

        $this->post(route('admin.products.store'), $this->validRankPayload(['product_category_id' => $jackalsCategory->id]))
            ->assertSessionHasErrors('product_category_id');
    }

    public function test_slug_is_generated_from_the_name_and_made_unique_within_its_category(): void
    {
        Product::factory()->for($this->rankCategory, 'category')->create(['slug' => 'lunaris']);
        Product::factory()->for($this->rankCategory, 'category')->create(['slug' => 'lunaris-2']);

        $this->post(route('admin.products.store'), $this->validRankPayload(['slug' => 'diabaikan']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('products', ['name' => 'Lunaris', 'slug' => 'lunaris-3']);
    }

    public function test_slug_stays_when_the_name_is_unchanged_and_follows_a_new_name(): void
    {
        $product = Product::factory()->for($this->rankCategory, 'category')->create(['name' => 'Lunaris', 'slug' => 'lunaris-lama']);

        $this->put(route('admin.products.update', $product), $this->validRankPayload())->assertSessionHasNoErrors();
        $this->assertSame('lunaris-lama', $product->refresh()->slug);

        $this->put(route('admin.products.update', $product), $this->validRankPayload(['name' => 'Lunaris Plus']))->assertSessionHasNoErrors();
        $this->assertSame('lunaris-plus', $product->refresh()->slug);
    }

    public function test_admin_can_update_and_hide_a_product(): void
    {
        $product = Product::factory()->for($this->rankCategory, 'category')->create(['name' => 'Lunaris', 'slug' => 'lunaris']);

        $this->put(route('admin.products.update', $product), $this->validRankPayload([
            'slug' => 'lunaris',
            'price' => 120_000,
            'is_active' => null,
        ]))->assertRedirect(route('admin.products.index', ['kategori' => $this->rankCategory->id]));

        $product->refresh();
        $this->assertSame(120_000, $product->price);
        $this->assertFalse($product->is_active);
    }

    public function test_edit_form_is_prefilled_with_lines(): void
    {
        $product = Product::factory()->for($this->rankCategory, 'category')->create([
            'benefits' => ['6 /sethome', '/repair'],
            'type_attributes' => ['tier' => 3, 'color' => '#f8d045'],
        ]);

        $this->get(route('admin.products.edit', $product))
            ->assertOk()
            ->assertSee("6 /sethome\n/repair", false)
            ->assertSee('value="#f8d045"', false);
    }

    public function test_product_of_another_server_cannot_be_managed_from_the_current_server(): void
    {
        $jackalsProduct = Product::factory()->for(ProductCategory::factory()->for($this->jackals), 'category')->create();

        $this->get(route('admin.products.edit', $jackalsProduct))->assertNotFound();
        $this->put(route('admin.products.update', $jackalsProduct), $this->validRankPayload())->assertNotFound();
        $this->delete(route('admin.products.destroy', $jackalsProduct))->assertNotFound();
        $this->assertModelExists($jackalsProduct);
    }

    private function itemCategory(): ProductCategory
    {
        return ProductCategory::factory()->for($this->evertale)->ofType(ProductDisplayType::Item)->create(['slug' => 'fishing-rod']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validItemPayload(ProductCategory $category, array $overrides = []): array
    {
        return $this->validRankPayload([
            'product_category_id' => $category->id,
            'name' => 'Joran Badai',
            'discount_type' => '',
            'type_attributes' => ['rarity' => 'Epic', 'enchantments' => "Lure III\nMending"],
            ...$overrides,
        ]);
    }

    private function itemWithImages(ProductCategory $category, string ...$imagePaths): Product
    {
        return Product::factory()->for($category, 'category')->create([
            'slug' => 'joran-badai',
            'type_attributes' => ['rarity' => 'Epic'],
            'images' => $imagePaths,
        ]);
    }

    public function test_uploaded_images_are_stored_in_upload_order(): void
    {
        Storage::fake('public');

        $this->post(route('admin.products.store'), $this->validItemPayload($this->itemCategory(), [
            'gallery_images' => [UploadedFile::fake()->image('depan.png', 64, 64), UploadedFile::fake()->image('samping.jpg', 64, 64)],
        ]))->assertSessionHasNoErrors();

        $product = Product::query()->sole();

        $this->assertCount(2, $product->images);
        $this->assertStringEndsWith('.png', $product->images[0]);
        $this->assertStringEndsWith('.jpg', $product->images[1]);
        $this->assertStringStartsWith(Product::IMAGE_DIRECTORY.'/', $product->images[0]);
        Storage::disk('public')->assertExists($product->images);
        $this->assertSame(asset('storage/'.$product->images[0]), $product->coverImageUrl());
        $this->assertSame(['Lure III', 'Mending'], $product->type_attributes['enchantments']);
    }

    public function test_updating_without_image_fields_keeps_the_current_images(): void
    {
        Storage::fake('public');
        $category = $this->itemCategory();
        $product = $this->itemWithImages($category, 'products/a.png', 'products/b.png');

        $this->put(route('admin.products.update', $product), $this->validItemPayload($category, ['slug' => 'joran-badai']))
            ->assertSessionHasNoErrors();

        $this->assertSame(['products/a.png', 'products/b.png'], $product->fresh()->images);
    }

    public function test_admin_can_reorder_images_and_place_a_new_one_first(): void
    {
        Storage::fake('public');
        $category = $this->itemCategory();
        $product = $this->itemWithImages($category, 'products/a.png', 'products/b.png');

        $this->put(route('admin.products.update', $product), $this->validItemPayload($category, [
            'slug' => 'joran-badai',
            'gallery_images' => [UploadedFile::fake()->image('baru.jpg')],
            'image_order' => ['', 'new:0', 'products/b.png', 'products/a.png'],
        ]))->assertSessionHasNoErrors();

        $images = $product->fresh()->images;
        $this->assertCount(3, $images);
        $this->assertStringEndsWith('.jpg', $images[0]);
        $this->assertSame(['products/b.png', 'products/a.png'], array_slice($images, 1));
    }

    public function test_removed_images_are_deleted_and_the_rest_are_kept(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/a.png', 'x');
        Storage::disk('public')->put('products/b.png', 'x');
        $category = $this->itemCategory();
        $product = $this->itemWithImages($category, 'products/a.png', 'products/b.png');

        $this->put(route('admin.products.update', $product), $this->validItemPayload($category, [
            'slug' => 'joran-badai',
            'image_order' => ['', 'products/b.png'],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(['products/b.png'], $product->fresh()->images);
        Storage::disk('public')->assertMissing('products/a.png');
        Storage::disk('public')->assertExists('products/b.png');

        $this->put(route('admin.products.update', $product), $this->validItemPayload($category, [
            'slug' => 'joran-badai',
            'image_order' => [''],
        ]))->assertSessionHasNoErrors();

        $this->assertNull($product->fresh()->images);
        Storage::disk('public')->assertMissing('products/b.png');
    }

    public function test_image_paths_of_other_products_are_ignored(): void
    {
        Storage::fake('public');
        $category = $this->itemCategory();
        $product = $this->itemWithImages($category, 'products/a.png');

        $this->put(route('admin.products.update', $product), $this->validItemPayload($category, [
            'slug' => 'joran-badai',
            'image_order' => ['', 'products/milik-produk-lain.png', '../.env', 'new:5', 'products/a.png'],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(['products/a.png'], $product->fresh()->images);
    }

    public function test_a_product_cannot_have_more_than_the_maximum_number_of_images(): void
    {
        Storage::fake('public');
        $category = $this->itemCategory();
        $paths = array_map(fn (int $number): string => "products/{$number}.png", range(1, ProductRequest::MAX_IMAGES));
        $product = $this->itemWithImages($category, ...$paths);

        $this->put(route('admin.products.update', $product), $this->validItemPayload($category, [
            'slug' => 'joran-badai',
            'gallery_images' => [UploadedFile::fake()->image('lebih.png')],
            'image_order' => ['', ...$paths, 'new:0'],
        ]))->assertSessionHasErrors('gallery_images');

        $this->assertSame($paths, $product->fresh()->images);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_edit_form_lists_images_in_order(): void
    {
        $product = $this->itemWithImages($this->itemCategory(), 'products/b.png', 'products/a.png');

        $this->get(route('admin.products.edit', $product))
            ->assertOk()
            ->assertSeeInOrder(['Gambar produk', 'value="products/b.png"', 'value="products/a.png"'], false);
    }

    public function test_migration_moves_the_single_image_to_the_image_list_and_back(): void
    {
        $product = $this->itemWithImages($this->itemCategory());
        $migration = require database_path('migrations/2026_12_18_184709_add_images_to_products_table.php');
        $migration->down();
        DB::table('products')->where('id', $product->id)->update(['type_attributes' => json_encode(['rarity' => 'Epic', 'image_path' => 'products/lama.png'])]);

        $migration->up();

        $this->assertSame(['products/lama.png'], $product->fresh()->images);
        $this->assertSame(['rarity' => 'Epic'], $product->fresh()->type_attributes);

        $migration->down();

        $this->assertSame('products/lama.png', $product->fresh()->type_attributes['image_path']);
        $migration->up();
    }

    public function test_bundled_rank_images_are_never_deleted_when_replaced(): void
    {
        Storage::fake('public');
        $product = Product::factory()->for($this->rankCategory, 'category')->create([
            'slug' => 'lunaris',
            'type_attributes' => ['tier' => 3, 'color' => '#f8d045', 'icon_path' => 'images/ranks/lunaris-icon.png', 'prefix_path' => 'images/ranks/lunaris-prefix.png'],
        ]);

        $this->put(route('admin.products.update', $product), $this->validRankPayload([
            'slug' => 'lunaris',
            'images' => ['icon_path' => UploadedFile::fake()->image('ikon.png')],
        ]))->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertStringStartsWith(Product::IMAGE_DIRECTORY.'/', $product->type_attributes['icon_path']);
        $this->assertSame(asset('images/ranks/lunaris-prefix.png'), $product->typeImageUrl('prefix_path'));
        $this->assertFileExists(public_path('images/ranks/lunaris-icon.png'));
    }

    public function test_non_image_upload_is_rejected(): void
    {
        Storage::fake('public');

        $this->post(route('admin.products.store'), $this->validItemPayload($this->itemCategory(), [
            'gallery_images' => [UploadedFile::fake()->create('virus.php', 10, 'text/x-php')],
        ]))->assertSessionHasErrors('gallery_images.0');

        $this->assertDatabaseCount('products', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_deleting_a_product_deletes_its_uploaded_images(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/joran.png', 'x');
        $product = $this->itemWithImages($this->itemCategory(), 'products/joran.png');

        $this->delete(route('admin.products.destroy', $product))->assertSessionHas('status');

        Storage::disk('public')->assertMissing('products/joran.png');
    }

    public function test_admin_can_delete_a_product(): void
    {
        $product = Product::factory()->for($this->rankCategory, 'category')->create();

        $this->delete(route('admin.products.destroy', $product))->assertSessionHas('status');

        $this->assertModelMissing($product);
    }

    public function test_admin_can_create_a_custom_product_without_delivery_commands(): void
    {
        $this->post(route('admin.products.store'), $this->validRankPayload([
            'name' => 'Custom Rank',
            'fulfillment_mode' => 'manual',
            'delivery_commands' => '',
            'custom_fields' => [
                ['label' => 'Nama rank', 'type' => 'text', 'required' => '1', 'placeholder' => 'mis. Naga'],
                ['label' => '  ', 'type' => 'text', 'required' => '0', 'placeholder' => ''],
                ['label' => 'Warna prefix', 'type' => 'color', 'required' => '1', 'placeholder' => ''],
            ],
        ]))->assertSessionHasNoErrors();

        $product = Product::query()->where('name', 'Custom Rank')->sole();
        $this->assertTrue($product->isCustom());
        $this->assertSame([], $product->delivery_commands);
        $this->assertSame(
            [['nama-rank', 'text', true], ['warna-prefix', 'color', true]],
            array_map(fn (array $field): array => [$field['key'], $field['type']->value, $field['required']], $product->customFieldDefinitions()),
        );
    }

    public function test_custom_product_has_no_limit_on_the_number_of_form_fields(): void
    {
        $fields = array_map(fn (int $number): array => ['label' => "Isian {$number}", 'type' => 'text', 'required' => '1'], range(1, 10));

        $this->post(route('admin.products.store'), $this->validRankPayload([
            'name' => 'Custom Rank',
            'fulfillment_mode' => 'manual',
            'delivery_commands' => '',
            'custom_fields' => $fields,
        ]))->assertSessionHasNoErrors();

        $this->assertCount(10, Product::query()->where('name', 'Custom Rank')->sole()->customFieldDefinitions());
    }

    public function test_tag_product_has_no_position_choice_because_tags_always_follow_the_nickname(): void
    {
        $tagCategory = ProductCategory::factory()->for($this->evertale)->ofType(ProductDisplayType::Cosmetic)->create(['name' => 'Tags']);

        $this->get(route('admin.products.create', ['kategori' => $tagCategory->id]))
            ->assertOk()
            ->assertDontSee('Posisi tag')
            ->assertSee('Tag selalu tampil setelah nickname.');

        $this->post(route('admin.products.store'), $this->validRankPayload([
            'product_category_id' => $tagCategory->id,
            'name' => 'Rich Guy',
            'type_attributes' => ['tag_text' => '[RICHGUY]', 'color' => '#c77be6', 'tag_position' => 'prefix'],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(['tag_text' => '[RICHGUY]', 'color' => '#c77be6'], Product::query()->where('name', 'Rich Guy')->sole()->type_attributes);
    }

    public function test_custom_product_needs_at_least_one_valid_field_label(): void
    {
        $this->post(route('admin.products.store'), $this->validRankPayload([
            'fulfillment_mode' => 'manual',
            'delivery_commands' => '',
            'custom_fields' => [
                ['label' => 'Warna', 'type' => 'color', 'required' => '1'],
                ['label' => 'warna', 'type' => 'text', 'required' => '0'],
            ],
        ]))->assertSessionHasErrors('custom_fields.1.label');
    }
}
