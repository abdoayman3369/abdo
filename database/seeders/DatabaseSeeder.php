<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Cashbox;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Manufacturer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\StockBalance;
use App\Models\Store;
use App\Models\StoreUserPermission;
use App\Models\User;
use App\Services\Auth\StoreProvisioner;
use App\Services\Inventory\StockPoster;
use App\Services\Tenancy\CurrentStore;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $provisioner = app(StoreProvisioner::class);

        $owner = User::query()->create([
            'name' => 'هدى منصور',
            'email' => 'owner@nilewear.test',
            'phone' => '01000000001',
            'password' => 'password',
            'is_active' => true,
        ]);

        $cairo = $provisioner->createStore([
            'name' => 'نايل وير - المعادي',
            'code' => 'CAI',
            'phone' => '0220000001',
            'address' => 'شارع 9، المعادي، القاهرة',
            'tax_number' => '123-456-789',
        ], $owner);

        $alexOwner = User::query()->create([
            'name' => 'كريم فؤاد',
            'email' => 'alex.owner@nilewear.test',
            'phone' => '01000000002',
            'password' => 'password',
            'is_active' => true,
        ]);
        $alex = $provisioner->createStore([
            'name' => 'نايل وير - سان ستيفانو',
            'code' => 'ALX',
            'phone' => '0330000001',
            'address' => 'سان ستيفانو، الإسكندرية',
            'tax_number' => '987-654-321',
        ], $alexOwner);

        $owner->current_store_id = $cairo->id;
        $owner->save();
        $alexOwner->current_store_id = $alex->id;
        $alexOwner->save();

        $this->seedStoreTeam($cairo, $owner);
        $this->seedCatalog($cairo);
        $this->seedCatalog($alex);
    }

    private function seedStoreTeam(Store $store, User $owner): void
    {
        $roles = Role::query()->withoutGlobalScopes()->where('store_id', $store->id)->pluck('id', 'slug');
        $people = [
            ['مدير الفرع', 'manager@nilewear.test', 'manager'],
            ['كاشير الصباح', 'cashier@nilewear.test', 'cashier'],
            ['محاسب الفرع', 'accountant@nilewear.test', 'accountant'],
            ['أمين المخزن', 'warehouse@nilewear.test', 'warehouse_keeper'],
        ];

        foreach ($people as [$name, $email, $slug]) {
            $user = User::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => 'password',
                'is_active' => true,
                'current_store_id' => $store->id,
            ]);
            StoreUserPermission::query()->withoutGlobalScopes()->create([
                'store_id' => $store->id,
                'user_id' => $user->id,
                'role_id' => $roles[$slug],
                'status' => 'active',
            ]);
        }
    }

    private function seedCatalog(Store $store): void
    {
        app(CurrentStore::class)->set($store);

        $atlas = Manufacturer::query()->create([
            'name' => 'مصنع أطلس للملابس',
            'contact_name' => 'سامي عبد الله',
            'phone' => '01011112222',
            'tax_id' => 'TX-ATL-100',
            'commercial_id' => 'CR-4411',
            'payment_terms' => '30 يوم',
            'opening_balance' => 0,
            'current_balance' => 0,
        ]);
        $cairoCotton = Manufacturer::query()->create([
            'name' => 'قطن القاهرة',
            'contact_name' => 'منى حسن',
            'phone' => '01033334444',
            'tax_id' => 'TX-COT-200',
            'payment_terms' => '15 يوم',
            'opening_balance' => 0,
            'current_balance' => 0,
        ]);

        Customer::query()->create([
            'name' => 'سارة محمود',
            'phone' => '01120000001',
            'address' => 'مدينة نصر',
            'credit_limit' => 8000,
            'opening_balance' => 0,
            'current_balance' => 0,
        ]);

        $men = Category::query()->create(['name' => 'رجالي', 'slug' => 'men']);
        $women = Category::query()->create(['name' => 'حريمي', 'slug' => 'women']);
        $nile = Brand::query()->create(['name' => 'Nile Wear', 'slug' => 'nile-wear']);
        $delta = Brand::query()->create(['name' => 'Delta Cotton', 'slug' => 'delta-cotton']);

        $tee = Product::query()->create([
            'category_id' => $men->id,
            'brand_id' => $nile->id,
            'name' => 'تيشيرت قطن أساسي',
            'code' => 'TEE-BASIC',
        ]);
        $dress = Product::query()->create([
            'category_id' => $women->id,
            'brand_id' => $delta->id,
            'name' => 'فستان صيفي',
            'code' => 'DRS-SUM',
        ]);

        $rows = [
            [$tee, $atlas, 'TEE-BLK-M', '6220000000011', 'SS', 'TEE-01', 'أسود', 'M', 'قطن', 180, 349, 20],
            [$tee, $atlas, 'TEE-BLK-L', '6220000000012', 'SS', 'TEE-01', 'أسود', 'L', 'قطن', 180, 349, 20],
            [$tee, $atlas, 'TEE-WHT-M', '6220000000013', 'SS', 'TEE-01', 'أبيض', 'M', 'قطن', 180, 349, 15],
            [$dress, $cairoCotton, 'DRS-BLU-S', '6220000000021', 'SS', 'DRS-07', 'أزرق', 'S', 'كتان', 420, 890, 8],
            [$dress, $cairoCotton, 'DRS-BLU-M', '6220000000022', 'SS', 'DRS-07', 'أزرق', 'M', 'كتان', 420, 890, 8],
            [$tee, $atlas, 'TEE-GRY-M-FW', '6220000000031', 'FW', 'TEE-09', 'رمادي', 'M', 'ميلتون', 210, 399, 12],
        ];

        $stock = app(StockPoster::class);
        foreach ($rows as [$product, $manufacturer, $sku, $barcode, $season, $model, $color, $size, $fabric, $cost, $price, $qty]) {
            $variant = ProductVariant::query()->create([
                'product_id' => $product->id,
                'manufacturer_id' => $manufacturer->id,
                'sku' => $store->code.'-'.$sku,
                'barcode' => $store->code === 'CAI' ? $barcode : '9'.$barcode,
                'season' => $season,
                'model_code' => $model,
                'color' => $color,
                'size' => $size,
                'fabric' => $fabric,
                'default_cost_price' => $cost,
                'default_sale_price' => $price,
                'average_cost' => $cost,
                'min_stock_alert' => 3,
            ]);
            StockBalance::query()->create(['product_variant_id' => $variant->id]);
            $stock->move([
                'product_variant_id' => $variant->id,
                'manufacturer_id' => $manufacturer->id,
                'movement_type' => 'purchase_in',
                'direction' => 'in',
                'quantity' => $qty,
                'unit_cost' => $cost,
                'business_date' => now('Africa/Cairo')->toDateString(),
            ]);
        }

        Cashbox::query()->where('kind', 'cash')->first();
        app(CurrentStore::class)->set(null);
    }
}
