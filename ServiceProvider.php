<?php

namespace App\Apps\Friendlink;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider as BaseServiceProvider;

class ServiceProvider extends BaseServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            base_path('app/Apps/Friendlink/Config/friendlink.php'),
            'apps.friendlink'
        );
    }

    public function boot(): void
    {
        $this->registerRoutes();
        $this->loadViews();
    }

    protected function registerRoutes(): void
    {
        Route::prefix('admin/friendlink')
            ->namespace('App\Apps\Friendlink\Controllers')
            ->middleware(['web', 'auth:admin'])
            ->group(base_path('app/Apps/Friendlink/Routes/web.php'));
    }

    protected function loadViews(): void
    {
        $this->loadViewsFrom(
            base_path('app/Apps/Friendlink/Views'),
            'friendlink'
        );
    }
}
