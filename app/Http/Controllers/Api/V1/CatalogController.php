<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Catalog\LookupVariantRequest;
use App\Http\Requests\Api\V1\Catalog\StoreBrandRequest;
use App\Http\Requests\Api\V1\Catalog\StoreCategoryRequest;
use App\Http\Requests\Api\V1\Catalog\StoreProductRequest;
use App\Http\Requests\Api\V1\Catalog\StoreVariantRequest;
use App\Http\Requests\Api\V1\Catalog\UpdateBrandRequest;
use App\Http\Requests\Api\V1\Catalog\UpdateCategoryRequest;
use App\Http\Requests\Api\V1\Catalog\UpdateProductRequest;
use App\Http\Requests\Api\V1\Catalog\UpdateVariantRequest;
use App\Http\Resources\Api\V1\BrandResource;
use App\Http\Resources\Api\V1\CategoryResource;
use App\Http\Resources\Api\V1\MessageResource;
use App\Http\Resources\Api\V1\ProductResource;
use App\Http\Resources\Api\V1\VariantResource;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockBalance;
use App\Support\ApiException;
use Illuminate\Support\Str;

class CatalogController extends Controller
{
    public function categories()
    {
        $this->authorize('viewAny', Category::class);

        return CategoryResource::collection(Category::query()->orderBy('name')->get());
    }

    public function storeCategory(StoreCategoryRequest $request)
    {
        $this->authorize('create', Category::class);
        $data = $request->validated();
        $data['slug'] = $data['slug'] ?? Str::slug($data['name']);

        return (new CategoryResource(Category::query()->create($data)))->response()->setStatusCode(201);
    }

    public function updateCategory(UpdateCategoryRequest $request, Category $category)
    {
        $this->authorize('update', $category);
        $category->update($request->validated());

        return new CategoryResource($category);
    }

    public function destroyCategory(Category $category)
    {
        $this->authorize('delete', $category);
        $category->delete();

        return new MessageResource(['message' => 'Deleted.']);
    }

    public function brands()
    {
        $this->authorize('viewAny', Brand::class);

        return BrandResource::collection(Brand::query()->orderBy('name')->get());
    }

    public function storeBrand(StoreBrandRequest $request)
    {
        $this->authorize('create', Brand::class);
        $data = $request->validated();
        $data['slug'] = $data['slug'] ?? Str::slug($data['name']);

        return (new BrandResource(Brand::query()->create($data)))->response()->setStatusCode(201);
    }

    public function updateBrand(UpdateBrandRequest $request, Brand $brand)
    {
        $this->authorize('update', $brand);
        $brand->update($request->validated());

        return new BrandResource($brand);
    }

    public function destroyBrand(Brand $brand)
    {
        $this->authorize('delete', $brand);
        $brand->delete();

        return new MessageResource(['message' => 'Deleted.']);
    }

    public function products()
    {
        $this->authorize('viewAny', Product::class);

        return ProductResource::collection(Product::query()->with('variants.stockBalance')->orderBy('name')->get());
    }

    public function storeProduct(StoreProductRequest $request)
    {
        $this->authorize('create', Product::class);

        return (new ProductResource(Product::query()->create($request->validated())))->response()->setStatusCode(201);
    }

    public function showProduct(Product $product)
    {
        $this->authorize('view', $product);

        return new ProductResource($product->load('variants.stockBalance'));
    }

    public function updateProduct(UpdateProductRequest $request, Product $product)
    {
        $this->authorize('update', $product);
        $product->update($request->validated());

        return new ProductResource($product);
    }

    public function destroyProduct(Product $product)
    {
        $this->authorize('delete', $product);
        $product->delete();

        return new MessageResource(['message' => 'Deleted.']);
    }

    public function variants()
    {
        $this->authorize('viewAny', ProductVariant::class);

        return VariantResource::collection(ProductVariant::query()->with('stockBalance')->orderBy('sku')->get());
    }

    public function lookup(LookupVariantRequest $request)
    {
        $this->authorize('viewAny', ProductVariant::class);
        $variant = ProductVariant::query()->with('stockBalance')->where('barcode', $request->validated('barcode'))->first();
        if (! $variant) {
            throw new ApiException('Variant not found.', 'variant_not_found', 404);
        }

        return new VariantResource($variant);
    }

    public function storeVariant(StoreVariantRequest $request)
    {
        $this->authorize('create', ProductVariant::class);
        $data = $request->validated();
        $data['average_cost'] = $data['default_cost_price'];
        $variant = ProductVariant::query()->create($data);
        StockBalance::query()->create(['product_variant_id' => $variant->id]);

        return (new VariantResource($variant->load('stockBalance')))->response()->setStatusCode(201);
    }

    public function showVariant(ProductVariant $variant)
    {
        $this->authorize('view', $variant);

        return new VariantResource($variant->load('stockBalance'));
    }

    public function updateVariant(UpdateVariantRequest $request, ProductVariant $variant)
    {
        $this->authorize('update', $variant);
        $variant->update($request->validated());

        return new VariantResource($variant->fresh('stockBalance'));
    }

    public function destroyVariant(ProductVariant $variant)
    {
        $this->authorize('delete', $variant);
        $variant->delete();

        return new MessageResource(['message' => 'Deleted.']);
    }
}
