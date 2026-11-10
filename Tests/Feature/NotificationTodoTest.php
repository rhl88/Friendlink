<?php

namespace App\Apps\Friendlink\Tests\Feature;

use App\Apps\Friendlink\Models\FriendLink;
use App\Apps\Friendlink\ServiceProvider;
use App\Models\AdminUser;
use App\Services\NotificationService;
use Database\Seeders\AdminRoleSeeder;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase as BaseTestCase;

/**
 * 友情链接应用接入通知中心待办钩子测试
 *
 * 测试环境（sqlite :memory:）中应用由 apps 表动态加载、无记录时不注册，
 * 因此沿用 CmsproComment / CmsproShudong 先例：
 * 1. RefreshDatabase 重建系统核心表（admin_* 等）；
 * 2. 手动执行应用 Migrations（建表迁移末尾的 ALTER TABLE ... COMMENT 为
 *    MySQL 专用语句，sqlite 不支持，表已建成，此处容错跳过该语句；
 *    因应用含分组、链接两张表，建表成功性在全部迁移执行后统一校验）；
 * 3. 种子超管角色与管理员（todos() 的 permission_code 过滤要求 admin 登录态）；
 * 4. 手动注册应用 ServiceProvider 以触发 Hooks::register()。
 */
class NotificationTodoTest extends BaseTestCase
{
    use RefreshDatabase;

    protected function afterRefreshingDatabase(): void
    {
        $files = glob(__DIR__ . '/../../Migrations/*.php') ?: [];
        sort($files);

        $lastException = null;
        foreach ($files as $file) {
            $migration = require $file;
            if (is_object($migration) && method_exists($migration, 'up')) {
                try {
                    $migration->up();
                } catch (\Throwable $e) {
                    // sqlite 不支持 MySQL 专用语句（ALTER TABLE ... COMMENT），容错记录；
                    // 全部迁移执行后统一校验核心表，未建成则重新抛出 fail fast
                    $lastException = $e;
                }
            }
        }

        // 分组、链接两张核心表任一缺失说明真实建表失败，不能静默通过
        if (! Schema::hasTable('app_friendlink_groups') || ! Schema::hasTable('app_friendlink_links')) {
            throw $lastException ?? new \RuntimeException('Friendlink 应用迁移未成功建表');
        }

        $this->seed(AdminRoleSeeder::class);
        $this->seed(AdminUserSeeder::class);
    }

    protected function setUp(): void
    {
        parent::setUp();

        // register 幂等：mergeConfigFrom 可重复执行；
        // boot 时 registerHooks() 完成通知待办 Filter 注册
        if (! $this->app->providerIsLoaded(ServiceProvider::class)) {
            $this->app->register(ServiceProvider::class);
        }
    }

    public function test_pending_apply_todo_registered(): void
    {
        $this->actingAs(AdminUser::query()->where('username', 'admin')->firstOrFail(), 'admin');

        // 待审核申请必须用 'apply'：这是前台 applyLink() 实际写入的状态值，
        // 历史钩子误写成 'pending' 导致待办恒为 0，本断言用于锁定该口径
        FriendLink::create([
            'title' => '待审核友链',
            'url' => 'https://example.com/pending',
            'status' => 1,
            'apply_status' => FriendLink::APPLY_PENDING,
        ]);

        // 已通过友链不计入待审核：若钩子闭包误删 where('apply_status', ...)，
        // 全表计数将变为 2，下方 count=1 断言即失败（保证测试判别力）
        FriendLink::create([
            'title' => '已通过友链',
            'url' => 'https://example.com/approved',
            'status' => 1,
            'apply_status' => FriendLink::APPLY_APPROVED,
        ]);

        $todos = app(NotificationService::class)->todos();
        $entry = collect($todos)->firstWhere('key', 'friendlink.apply.pending');

        $this->assertNotNull($entry);
        $this->assertSame('友链申请待审核', $entry['title']);
        $this->assertSame(1, $entry['count']);
        $this->assertSame('/admin/friendlink/links', $entry['link']);
        $this->assertSame('friendlink.manage', $entry['permission_code']);
    }

    /**
     * 历史遗留的 'pending' 状态值不再被计入待办
     *
     * 老数据里可能存在 apply_status='pending' 的记录（旧版本文档曾如此描述），
     * 它们既不会出现在前台，也无法被审核流程处理，不应干扰待办计数。
     */
    public function test_legacy_pending_value_not_counted(): void
    {
        $this->actingAs(AdminUser::query()->where('username', 'admin')->firstOrFail(), 'admin');

        FriendLink::create([
            'title' => '历史脏数据',
            'url' => 'https://example.com/legacy',
            'status' => 1,
            'apply_status' => 'pending',
        ]);

        $entry = collect(app(NotificationService::class)->todos())
            ->firstWhere('key', 'friendlink.apply.pending');

        $this->assertNull($entry, '历史 pending 值不应计入待审核待办');
    }
}
