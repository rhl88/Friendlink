<?php

namespace App\Apps\Friendlink;

use App\Apps\Friendlink\Controllers\FriendLinkController;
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
        // 公开前台路由需先于后台路由组注册，避免被 auth:admin 组的同 URI 路由抢先匹配
        $this->registerPublicApiRoutes();
        $this->registerRoutes();
        $this->loadViews();
    }

    /**
     * 公开前台 API：友链申请与点击统计（无需管理员登录）
     *
     * 路径不挂在 admin/ 前缀下，供论坛等第三方应用前台直接调用；
     * 申请受 enable_apply 配置开关控制，点击统计仅累加计数。
     */
    protected function registerPublicApiRoutes(): void
    {
        Route::prefix('friendlink/api')
            ->middleware(['web'])
            ->group(function () {
                Route::post('links/apply', [FriendLinkController::class, 'linkApply']);
                Route::post('links/{id}/click', [FriendLinkController::class, 'linkClick']);
            });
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
