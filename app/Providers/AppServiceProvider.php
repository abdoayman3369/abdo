<?php

namespace App\Providers;

use App\Services\Tenancy\CurrentStore;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CurrentStore::class);
    }

    public function boot(): void
    {
        //
    }
}
