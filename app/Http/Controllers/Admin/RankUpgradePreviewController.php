<?php

namespace App\Http\Controllers\Admin;

use App\DiscountType;
use App\FulfillmentMode;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveAdminServer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Server;
use App\Services\RankUpgrade;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Proyeksi harga upgrade di form produk rank: isian yang belum disimpan dihitung dengan rumus checkout (RankUpgrade).
 * Tidak menyimpan apa pun.
 */
class RankUpgradePreviewController extends Controller
{
    public function __invoke(Request $request, RankUpgrade $rankUpgrade): View
    {
        $priceRules = ['nullable', 'integer', 'min:0', 'max:'.Order::MAXIMUM_PAYMENT];
        $validated = $request->validate([
            'product_id' => ['nullable', 'integer'],
            'product_category_id' => ['required', 'integer'],
            'name' => ['nullable', 'string', 'max:60'],
            'fulfillment_mode' => ['nullable', Rule::enum(FulfillmentMode::class)],
            'type_attributes.tier' => ['nullable', 'integer', 'min:0', 'max:99'],
            'price' => $priceRules,
            'discount_type' => ['nullable', Rule::enum(DiscountType::class)],
            'discount_value' => $priceRules,
            'duration_days' => ['nullable', 'integer', 'min:1'],
            'duration_prices' => ['nullable', 'array'],
            'duration_prices.*.price' => $priceRules,
            'duration_prices.*.discount_type' => ['nullable', Rule::enum(DiscountType::class)],
            'duration_prices.*.discount_value' => $priceRules,
        ]);

        /** @var Server $server */
        $server = $request->attributes->get(ResolveAdminServer::REQUEST_ATTRIBUTE);
        $category = $server->productCategories()->findOrFail($validated['product_category_id']);
        $saved = isset($validated['product_id']) ? $category->products()->find($validated['product_id']) : null;
        $saved?->setRelation('category', $category);

        $draft = $saved === null ? new Product : clone $saved;
        $draft->fill([
            'name' => $validated['name'] ?? 'Rank ini',
            'fulfillment_mode' => $validated['fulfillment_mode'] ?? FulfillmentMode::Automatic,
            'type_attributes' => ['tier' => (int) ($validated['type_attributes']['tier'] ?? 0)],
            'price' => $validated['price'] ?? 0,
            'discount_type' => $validated['discount_type'] ?? null,
            'discount_value' => $validated['discount_value'] ?? null,
            'duration_days' => $validated['duration_days'] ?? null,
            'duration_prices' => $validated['duration_prices'] ?? null,
        ])->setRelation('category', $category);

        return view('admin.products.upgrade-preview', [
            'category' => $category,
            'draft' => $draft,
            'preview' => $category->usesRankUpgrade() ? $rankUpgrade->previewFor($draft, $saved) : null,
            'isUpgradeActive' => $rankUpgrade->isActive($category->server),
        ]);
    }
}
