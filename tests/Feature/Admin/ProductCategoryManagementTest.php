<?php

namespace Tests\Feature\Admin;

use App\Http\Middleware\ResolveAdminServer;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\Models\User;
use App\ProductDisplayType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductCategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    private Server $evertale;

    private Server $jackals;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        $this->evertale = Server::factory()->create(['name' => 'EvertaleMC', 'slug' => 'evertalemc', 'sort_order' => 1]);
        $this->jackals = Server::factory()->comingSoon()->create(['name' => 'JackalsID', 'slug' => 'jackalsid', 'sort_order' => 2]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return [
            'name' => 'Crate Key',
            'slug' => '',
            'icon' => 'gift',
            'display_type' => ProductDisplayType::Item->value,
            'description' => 'Kunci untuk membuka crate.',
            'sort_order' => 5,
            'is_active' => '1',
            ...$overrides,
        ];
    }

    public function test_index_lists_only_categories_of_the_first_server_by_default(): void
    {
        ProductCategory::factory()->for($this->evertale)->create(['name' => 'Rank Evertale']);
        ProductCategory::factory()->for($this->jackals)->create(['name' => 'Kits Jackals']);

        $response = $this->get(route('admin.product-categories.index'));

        $response->assertOk();
        $response->assertSee('Rank Evertale');
        $response->assertDontSee('Kits Jackals');
    }

    public function test_switching_server_scopes_the_category_list_and_returns_to_the_menu(): void
    {
        ProductCategory::factory()->for($this->evertale)->create(['name' => 'Rank Evertale']);
        ProductCategory::factory()->for($this->jackals)->create(['name' => 'Kits Jackals']);

        $response = $this->put(route('admin.server.update'), [
            'server_id' => $this->jackals->id,
            'return_to' => route('admin.product-categories.index'),
        ]);

        $response->assertRedirect(route('admin.product-categories.index'));
        $response->assertSessionHas(ResolveAdminServer::SESSION_KEY, $this->jackals->id);

        $this->get(route('admin.product-categories.index'))
            ->assertSee('Kits Jackals')
            ->assertDontSee('Rank Evertale');
    }

    public function test_switching_server_never_redirects_outside_the_admin_panel(): void
    {
        $this->put(route('admin.server.update'), [
            'server_id' => $this->jackals->id,
            'return_to' => 'https://example.com/phishing',
        ])->assertRedirect(route('admin.dashboard'));
    }

    public function test_admin_can_create_a_category_with_an_automatic_slug(): void
    {
        $response = $this->post(route('admin.product-categories.store'), $this->validPayload());

        $response->assertRedirect(route('admin.product-categories.index'));
        $response->assertSessionHas('status');
        $this->assertDatabaseHas('product_categories', [
            'server_id' => $this->evertale->id,
            'name' => 'Crate Key',
            'slug' => 'crate-key',
            'display_type' => 'item',
            'is_active' => true,
        ]);
    }

    public function test_same_slug_is_allowed_on_a_different_server_but_not_on_the_same_one(): void
    {
        ProductCategory::factory()->for($this->jackals)->create(['slug' => 'rank']);
        ProductCategory::factory()->for($this->evertale)->create(['slug' => 'tags']);

        $this->post(route('admin.product-categories.store'), $this->validPayload(['name' => 'Rank', 'slug' => 'rank']))
            ->assertSessionHasNoErrors();

        $this->post(route('admin.product-categories.store'), $this->validPayload(['name' => 'Tags', 'slug' => 'tags']))
            ->assertSessionHasErrors('slug');
    }

    public function test_bundle_type_is_shown_but_cannot_be_chosen_yet(): void
    {
        $this->get(route('admin.product-categories.create'))
            ->assertOk()
            ->assertSee('value="bundle"', false)
            ->assertSee('Segera');

        $this->post(route('admin.product-categories.store'), $this->validPayload(['display_type' => 'bundle']))
            ->assertSessionHasErrors('display_type');

        $this->assertDatabaseCount('product_categories', 0);
    }

    public function test_invalid_icon_is_rejected(): void
    {
        $this->post(route('admin.product-categories.store'), $this->validPayload(['icon' => 'not-an-icon']))
            ->assertSessionHasErrors('icon');
    }

    public function test_admin_can_update_and_hide_a_category(): void
    {
        $category = ProductCategory::factory()->for($this->evertale)->create(['name' => 'Tags', 'slug' => 'tags']);

        $response = $this->put(route('admin.product-categories.update', $category), $this->validPayload([
            'name' => 'Tag Chat',
            'slug' => 'tags',
            'is_active' => null,
        ]));

        $response->assertRedirect(route('admin.product-categories.index'));
        $this->assertSame('Tag Chat', $category->fresh()->name);
        $this->assertFalse($category->fresh()->is_active);
    }

    public function test_category_of_another_server_cannot_be_edited_from_the_current_server(): void
    {
        $jackalsCategory = ProductCategory::factory()->for($this->jackals)->create();

        $this->get(route('admin.product-categories.edit', $jackalsCategory))->assertNotFound();
        $this->delete(route('admin.product-categories.destroy', $jackalsCategory))->assertNotFound();
    }

    public function test_empty_category_can_be_deleted(): void
    {
        $category = ProductCategory::factory()->for($this->evertale)->create();

        $this->delete(route('admin.product-categories.destroy', $category))
            ->assertRedirect(route('admin.product-categories.index'))
            ->assertSessionHas('status');

        $this->assertModelMissing($category);
    }

    public function test_category_with_products_cannot_be_deleted(): void
    {
        $category = ProductCategory::factory()->for($this->evertale)->create();
        Product::factory()->for($category, 'category')->create();

        $this->delete(route('admin.product-categories.destroy', $category))
            ->assertRedirect(route('admin.product-categories.index'))
            ->assertSessionHas('error');

        $this->assertModelExists($category);
    }
}
