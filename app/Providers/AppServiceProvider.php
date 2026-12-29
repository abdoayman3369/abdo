<?php

namespace App\Providers;

use App\Policies\ReportPolicy;
use App\Services\Tenancy\CurrentStore;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CurrentStore::class);
    }

    public function boot(): void
    {
        Gate::define('view-reports', [ReportPolicy::class, 'view']);
        Gate::define('manage-policies', function ($user) {
            $membership = app(CurrentStore::class)->membership();

            return $membership !== null && app(\App\Services\Access\IssuingPolicyResolver::class)->can($membership, 'policies.manage');
        });
    }
}
