<?php

namespace App\Apps\Friendlink;

use App\Services\HookManager;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider as BaseServiceProvider;

class ServiceProvider extends BaseServiceProvider
{
    /**
     * 应用根目录相对路径
     */
    private const APP_PATH = 'app/Apps/Friendlink';

    public function register(): void
    {
        // 加载应用级辅助函数（friendlink_config / friendlink_config_bool 等）
        // require_once 保证多次注册幂等，函数内部亦有 function_exists 双保险
        $helpers = base_path(self::APP_PATH . '/helpers.php');
        if (file_exists($helpers)) {
            require_once $helpers;
        }

        $this->mergeConfigFrom(
            base_path(self::APP_PATH . '/Config/friendlink.php'),
            'apps.friendlink'
        );
    }

    public function boot(): void
    {
        $this->registerRoutes();
        $this->loadViews();
        $this->registerHooks();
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

    protected function registerHooks(): void
    {
        try {
            $hooks = $this->app->make(HookManager::class);
            $hooksInstance = new Hooks();
            $hooksInstance->register($hooks);
        } catch (\Throwable $e) {
            // 钩子注册失败不影响应用启动
        }
    }
}
