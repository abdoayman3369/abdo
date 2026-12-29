<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\VariantResource;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockBalance;
use App\Support\ApiException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CatalogController extends Controller
{
    public function categories()
    {
        return Category::query()->orderBy('name')->get();
    }

    public function storeCategory(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string'], 'parent_id' => ['nullable', 'integer'], 'slug' => ['nullable', 'string']]);
        $data['slug'] = $data['slug'] ?? Str::slug($data['name']);

        return response()->json(Category::query()->create($data), 201);
    }

    public function updateCategory(Request $request, Category $category)
    {
        $category->update($request->validate(['name' => ['sometimes', 'string'], 'parent_id' => ['nullable', 'integer'], 'slug' => ['sometimes', 'string']]));

        return $category;
    }

    public function destroyCategory(Category $category)
    {
        $category->delete();

        return response()->json(['message' => 'Deleted.']);
    }

    public function brands()
    {
        return Brand::query()->orderBy('name')->get();
    }

    public function storeBrand(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string'], 'slug' => ['nullable', 'string']]);
        $data['slug'] = $data['slug'] ?? Str::slug($data['name']);

        return response()->json(Brand::query()->create($data), 201);
    }

    public function updateBrand(Request $request, Brand $brand)
    {
        $brand->update($request->validate(['name' => ['sometimes', 'string'], 'slug' => ['sometimes', 'string']]));

        return $brand;
    }

    public function destroyBrand(Brand $brand)
    {
        $brand->delete();

        return response()->json(['message' => 'Deleted.']);
    }

    public function products()
    {
        return Product::query()->with('variants')->orderBy('name')->get();
    }

    public function storeProduct(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string'],
            'code' => ['required', 'string'],
            'category_id' => ['nullable', 'integer'],
            'brand_id' => ['nullable', 'integer'],
            'description' => ['nullable', 'string'],
        ]);

        return response()->json(Product::query()->create($data), 201);
    }

    public function showProduct(Product $product)
    {
        return $product->load('variants.stockBalance');
    }

    public function updateProduct(Request $request, Product $product)
    {
        $product->update($request->validate([
            'name' => ['sometimes', 'string'],
            'code' => ['sometimes', 'string'],
            'category_id' => ['nullable', 'integer'],
            'brand_id' => ['nullable', 'integer'],
            'description' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ]));

        return $product;
    }

    public function destroyProduct(Product $product)
    {
        $product->delete();

        return response()->json(['message' => 'Deleted.']);
    }

    public function variants()
    {
        return VariantResource::collection(ProductVariant::query()->with('stockBalance')->orderBy('sku')->get());
    }

    public function lookup(Request $request)
    {
        $data = $request->validate(['barcode' => ['required', 'string']]);
        $variant = ProductVariant::query()->with('stockBalance')->where('barcode', $data['barcode'])->first();
        if (! $variant) {
            throw new ApiException('Variant not found.', 'variant_not_found', 404);
        }

        return new VariantResource($variant);
    }

    public function storeVariant(Request $request)
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'manufacturer_id' => ['required', 'integer'],
            'sku' => ['required', 'string'],
            'barcode' => ['nullable', 'string'],
            'season' => ['required', 'in:SS,FW,All'],
            'model_code' => ['nullable', 'string'],
            'color' => ['nullable', 'string'],
            'size' => ['nullable', 'string'],
            'fabric' => ['nullable', 'string'],
            'default_cost_price' => ['required', 'numeric'],
            'default_sale_price' => ['required', 'numeric'],
            'min_stock_alert' => ['nullable', 'integer'],
        ]);
        $data['average_cost'] = $data['default_cost_price'];
        $variant = ProductVariant::query()->create($data);
        StockBalance::query()->create(['product_variant_id' => $variant->id]);

        return (new VariantResource($variant->load('stockBalance')))->response()->setStatusCode(201);
    }

    public function showVariant(ProductVariant $variant)
    {
        return new VariantResource($variant->load('stockBalance'));
    }

    public function updateVariant(Request $request, ProductVariant $variant)
    {
        $variant->update($request->validate([
            'manufacturer_id' => ['sometimes', 'integer'],
            'sku' => ['sometimes', 'string'],
            'barcode' => ['nullable', 'string'],
            'season' => ['sometimes', 'in:SS,FW,All'],
            'model_code' => ['nullable', 'string'],
            'color' => ['nullable', 'string'],
            'size' => ['nullable', 'string'],
            'fabric' => ['nullable', 'string'],
            'default_cost_price' => ['sometimes', 'numeric'],
            'default_sale_price' => ['sometimes', 'numeric'],
            'min_stock_alert' => ['sometimes', 'integer'],
            'is_active' => ['sometimes', 'boolean'],
        ]));

        return new VariantResource($variant->fresh('stockBalance'));
    }

    public function destroyVariant(ProductVariant $variant)
    {
        $variant->delete();

        return response()->json(['message' => 'Deleted.']);
    }
}
