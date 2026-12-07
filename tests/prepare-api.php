<?php

// Integration fixtures live ONLY in frontend/.runtime/e2e.sqlite.
// All browser responses are produced by the unchanged Laravel API.
$frontend = dirname(__DIR__);
$expected = str_replace('\\', '/', $frontend.'/.runtime/e2e.sqlite');
if (getenv('APP_ENV') !== 'testing' || str_replace('\\', '/', (string) getenv('DB_DATABASE')) !== $expected) {
    throw new RuntimeException('Refusing to seed anything except the isolated frontend E2E database.');
}
if (!is_dir($frontend.'/.runtime')) {
    mkdir($frontend.'/.runtime', 0700, true);
}
if (!file_exists($expected)) {
    touch($expected);
}
require dirname($frontend).'/vendor/autoload.php';
$app = require dirname($frontend).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || str_replace('\\', '/', config('database.connections.sqlite.database')) !== $expected) {
    throw new RuntimeException('The isolated database configuration was not respected.');
}
Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
Spatie\Permission\Models\Role::findOrCreate('customer', 'web');
$category = App\Domain\Catalog\Models\Category::query()->firstOrCreate(['slug' => 'e2e-cakes'], ['name' => 'QA Cakes', 'is_active' => true]);
App\Domain\Catalog\Models\Category::query()->firstOrCreate(['slug' => 'e2e-empty'], ['name' => 'QA Empty Collection', 'is_active' => true]);
for ($i = 1; $i <= 14; $i++) {
    $product = App\Domain\Catalog\Models\Product::query()->firstOrCreate(['slug' => 'e2e-cake-'.$i], [
        'category_id' => $category->id,
        'name' => 'QA Chocolate Cake '.$i,
        'description' => 'Integration test product. Created only in the isolated E2E database, never in the customer catalog.',
        'status' => 'ACTIVE', 'is_featured' => $i <= 4, 'published_at' => now()->subMinutes($i),
    ]);
    foreach (['20 cm' => 150000, '24 cm' => 200000] as $name => $price) {
        $variant = App\Domain\Catalog\Models\ProductVariant::query()->firstOrCreate(['sku' => 'E2E-'.$i.'-'.str_replace(' ', '', $name)], [
            'product_id' => $product->id, 'name' => $name, 'price_amount' => $price, 'is_active' => true, 'is_default' => $price === 150000,
        ]);
        App\Domain\Inventory\Models\InventoryStock::query()->firstOrCreate(['product_variant_id' => $variant->id], ['on_hand_quantity' => 10, 'reserved_quantity' => 0]);
    }
    App\Domain\Catalog\Models\ProductAddon::query()->firstOrCreate(['product_id' => $product->id, 'name' => 'QA Birthday Plaque'], ['price_amount' => 15000, 'max_quantity' => 2, 'is_active' => true]);
}
echo "Isolated Laravel integration database ready.\n";
