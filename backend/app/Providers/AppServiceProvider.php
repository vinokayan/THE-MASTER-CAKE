<?php

namespace App\Providers;

use App\Domain\Cart\Models\Cart;
use App\Domain\Catalog\Models\Product;
use App\Domain\Inventory\Models\InventoryStock;
use App\Domain\Order\Models\Order;
use App\Policies\CartPolicy;
use App\Policies\InventoryStockPolicy;
use App\Policies\OrderPolicy;
use App\Policies\ProductPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(Cart::class, CartPolicy::class);
        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(InventoryStock::class, InventoryStockPolicy::class);

        RateLimiter::for('login', function (Request $request): Limit {
            return Limit::perMinute(5)->by(sprintf(
                '%s|%s',
                $request->ip(),
                mb_strtolower((string) $request->input('email')),
            ));
        });

        RateLimiter::for('register', function (Request $request): Limit {
            return Limit::perMinute(3)->by($request->ip());
        });

        RateLimiter::for('payment-proof', function (Request $request): Limit {
            return Limit::perMinute(10)->by(sprintf(
                '%s|%s',
                $request->user()?->getKey() ?? 'guest',
                $request->ip(),
            ));
        });
    }
}
