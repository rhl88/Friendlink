<?php

namespace App\Apps\Friendlink\Tests\Feature;

use App\Apps\Friendlink\ServiceProvider;
use App\Models\AdminUser;
use Database\Seeders\AdminRoleSeeder;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase as BaseTestCase;

/**
 * 应用设置页 switch 回填/取值回归测试
 *
 * 背景：设置页回填时对所有字段（含 switch）执行 .val(val)，
 * 把 checkbox 的 value 从默认的 'on' 污染成数据库里的 '0'/'1'；
 * 保存时若继续依赖 form.val() 取 checkbox 的 this.value 再判断 === 'on'，
 * 会导致「点开启 → 保存 → 落库仍为 0」。
 *
 * 本测试覆盖后端在数据被污染场景下的归一化鲁棒性：
 * 无论前端传来 'on'、'1'、true 还是被污染的 '0' 字符串形态，
 * 服务端都应把「用户意图为开启」正确落库；同时锁定设置 API 的正常读写契约。
 *
 * 注意：DOM/layui 层面的取值正确性由 Tests/Frontend/settings-switch.test.js 覆盖，
 * 两者配合形成「前端取值 → 后端落库」的完整回归防护。
 */
class SettingSwitchTest extends BaseTestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    protected function afterRefreshingDatabase(): void
    {
        if (! $this->app->providerIsLoaded(ServiceProvider::class)) {
            $this->app->register(ServiceProvider::class);
        }

        if (! \Illuminate\Support\Facades\Schema::hasTable('config_groups')) {
            \Illuminate\Support\Facades\Schema::create('config_groups', function ($table) {
                $table->bigIncrements('id');
                $table->string('name', 100);
                $table->string('code', 100)->unique();
                $table->string('app_id', 100)->nullable();
                $table->unsignedInteger('sort')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
            });
        }
        if (! \Illuminate\Support\Facades\Schema::hasTable('config_items')) {
            \Illuminate\Support\Facades\Schema::create('config_items', function ($table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('group_id')->default(0);
                $table->string('name', 100);
                $table->string('code', 100)->unique();
                $table->text('value')->nullable();
                $table->string('type', 50)->default('text');
                $table->unsignedInteger('sort')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
            });
        }

        $this->seed(AdminRoleSeeder::class);
        $this->seed(AdminUserSeeder::class);
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (! $this->app->providerIsLoaded(ServiceProvider::class)) {
            $this->app->register(ServiceProvider::class);
        }
        $this->admin = AdminUser::query()->where('username', 'admin')->firstOrFail();
    }

    private function seedSwitchConfigs(): void
    {
        $groupId = \Illuminate\Support\Facades\DB::table('config_groups')->insertGetId([
            'name' => '友情链接', 'code' => 'app_friendlink_friendlink_settings',
            'app_id' => 'friendlink', 'sort' => 0, 'status' => 1,
        ]);
        foreach (['enable_apply', 'apply_need_review', 'apply_detect_link',
            'mail_audit_approved', 'mail_audit_rejected'] as $key) {
            \Illuminate\Support\Facades\DB::table('config_items')->insert([
                'group_id' => $groupId, 'name' => $key,
                'code' => 'app_friendlink_' . $key, 'value' => '0',
                'type' => 'switch', 'sort' => 0, 'status' => 1,
            ]);
        }
        \Illuminate\Support\Facades\DB::table('config_items')->insert([
            'group_id' => $groupId, 'name' => 'default_status',
            'code' => 'app_friendlink_default_status', 'value' => '1',
            'type' => 'select', 'sort' => 0, 'status' => 1,
        ]);
        friendlink_forget_config_cache(['enable_apply', 'apply_need_review', 'apply_detect_link',
            'mail_audit_approved', 'mail_audit_rejected', 'default_status']);
    }

    /**
     * 开启意图的各类取值都能归一化为 '1' 落库（模拟 layui 的 'on'、'1'、true、1）
     */
    public function test_switch_on_variants_persist_as_one(): void
    {
        $this->seedSwitchConfigs();

        foreach ([['enable_apply', 'on'], ['apply_need_review', '1'],
            ['apply_detect_link', true], ['mail_audit_approved', 1]] as [$key, $val]) {
            $this->actingAs($this->admin, 'admin')
                ->putJson('/admin/friendlink/api/settings', array_merge(
                    ['default_status' => '1'],
                    [$key => $val]
                ))
                ->assertOk()
                ->assertJsonPath('code', 0);

            $this->assertSame('1', \Illuminate\Support\Facades\DB::table('config_items')
                ->where('code', 'app_friendlink_' . $key)->value('value'),
                "开关键 {$key} 收到 " . var_export($val, true) . " 应落库为 1");
        }
    }

    /**
     * 未提交 / 提交 '0' 的开关都落库为 '0'，不残留上次开启状态
     */
    public function test_switch_off_variants_persist_as_zero(): void
    {
        $this->seedSwitchConfigs();
        // 先全部置为 1
        \Illuminate\Support\Facades\DB::table('config_items')
            ->where('code', 'like', 'app_friendlink_%')
            ->where('code', 'like', '%apply%')
            ->update(['value' => '1']);

        $this->actingAs($this->admin, 'admin')
            ->putJson('/admin/friendlink/api/settings', [
                'default_status' => '1',
                'enable_apply' => '0',
            ])
            ->assertOk()
            ->assertJsonPath('code', 0);

        $this->assertSame('0', \Illuminate\Support\Facades\DB::table('config_items')
            ->where('code', 'app_friendlink_enable_apply')->value('value'));
        $this->assertSame('0', \Illuminate\Support\Facades\DB::table('config_items')
            ->where('code', 'app_friendlink_apply_need_review')->value('value'),
            '未提交的 switch 必须落库为 0');
    }

    /**
     * 保存后再读取，读接口返回值与落库值一致（覆盖「刷新后回显」的后端契约）
     */
    public function test_saved_switch_is_readable_after_refresh(): void
    {
        $this->seedSwitchConfigs();

        $this->actingAs($this->admin, 'admin')
            ->putJson('/admin/friendlink/api/settings', [
                'default_status' => '1',
                'enable_apply' => 'on',
            ])
            ->assertOk()
            ->assertJsonPath('code', 0);

        $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/friendlink/api/settings')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.enable_apply', '1');
    }
}
