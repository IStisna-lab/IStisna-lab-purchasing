<?php

namespace App\Providers;

use App\Models\Order;
use App\Policies\OrderPolicy;
use Illuminate\Support\Facades\Gate;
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
        // Master data (user) & hapus order: khusus admin
        Gate::define('manage-master-data', function ($user) {
            return $user->hasRole('admin');
        });

        // Supplier: dikelola oleh admin, pic, dan purchase
        Gate::define('manage-supplier', function ($user) {
            return $user->hasAnyRole(['admin', 'pic', 'purchase']);
        });

        Gate::policy(Order::class, OrderPolicy::class);
    }
}
