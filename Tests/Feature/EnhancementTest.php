<?php

namespace App\Apps\Friendlink\Tests\Feature;

use App\Apps\CmsproSmtpmail\Models\SmtpmailTemplate;
use App\Apps\Friendlink\Models\FriendLink;
use App\Apps\Friendlink\ServiceProvider;
use App\Apps\Friendlink\Services\FriendLinkMailService;
use App\Models\AdminUser;
use App\Models\ConfigItem;
use App\Services\NotificationService;
use Database\Seeders\AdminRoleSeeder;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase as BaseTestCase;

/**
 * 友情链接应用增强功能测试
 *
 * 覆盖本次五项改造：
 * 1. 应用设置：配置读写白名单、switch 归一化、开启邮件开关时自动建模板；
 * 2. Logo 上传：传统图片格式与 SVG 放行、非图片与带脚本 SVG 拒绝；
 * 3. 创建时间：列表接口返回 create_time 且格式为 Y-m-d H:i:s；
 * 4. 站内通知：前台待审核申请推送通知、后台新增不推送；
 * 5. 手动通知邮件：三种场景分别命中对应模板，缺少联系邮箱时拒绝发送。
 *
 * 环境说明：
 * - 应用表由 Migrations 手工执行（迁移末尾 ALTER TABLE COMMENT 为 MySQL 专用，sqlite 忽略）；
 * - SMTP邮箱 模板表在测试中手工建表，避免依赖该应用是否随环境安装；
 * - 应用只有「已安装且启用」时框架才注册 Provider，测试里手动注册。
 */
class EnhancementTest extends BaseTestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    protected function afterRefreshingDatabase(): void
    {
        $this->runFriendlinkMigrations();
        $this->createSmtpmailTemplateTable();
        $this->createAppsTable();

        $this->seed(AdminRoleSeeder::class);
        $this->seed(AdminUserSeeder::class);
    }

    /**
     * 按 manifest 声明补建配置组与配置项
     *
     * 真实环境中这些记录由安装/升级时 AppInstallerService::registerConfigGroups 写入；
     * 测试里手工建，才能验证设置页「已存在则更新值」的路径。
     */
    private function seedConfigFromManifest(): void
    {
        $manifest = json_decode((string) file_get_contents(__DIR__ . '/../../manifest.json'), true);

        foreach ($manifest['config_groups'] ?? [] as $groupData) {
            $groupCode = 'app_friendlink_' . $groupData['name'];

            $groupId = DB::table('config_groups')->where('code', $groupCode)->value('id');
            if (! $groupId) {
                $groupId = DB::table('config_groups')->insertGetId([
                    'name' => $groupData['title'],
                    'code' => $groupCode,
                    'app_id' => 'friendlink',
                    'sort' => 0,
                    'status' => 1,
                ]);
            }

            foreach ($groupData['items'] ?? [] as $item) {
                $code = 'app_friendlink_' . $item['name'];
                if (DB::table('config_items')->where('code', $code)->exists()) {
                    continue;
                }

                DB::table('config_items')->insert([
                    'group_id' => $groupId,
                    'name' => $item['title'],
                    'code' => $code,
                    'value' => (string) ($item['value'] ?? ''),
                    'type' => $item['type'] ?? 'text',
                    'sort' => 0,
                    'status' => 1,
                ]);
            }
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (! $this->app->providerIsLoaded(ServiceProvider::class)) {
            $this->app->register(ServiceProvider::class);
        }

        $this->seedConfigFromManifest();

        $this->admin = AdminUser::query()->where('username', 'admin')->firstOrFail();
    }

    // ─────────────────────────────────────────────────────────
    // 环境准备
    // ─────────────────────────────────────────────────────────

    /**
     * 执行友情链接应用迁移
     */
    private function runFriendlinkMigrations(): void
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
                    // sqlite 不支持 MySQL 专用 COMMENT 语句，建表成功后统一校验
                    $lastException = $e;
                }
            }
        }

        if (! Schema::hasTable('app_friendlink_links') || ! Schema::hasTable('app_friendlink_groups')) {
            throw $lastException ?? new \RuntimeException('Friendlink 应用迁移未成功建表');
        }
    }

    /**
     * 手工建 SMTP邮箱 模板表（结构与真实迁移保持一致的关键字段）
     */
    private function createSmtpmailTemplateTable(): void
    {
        if (Schema::hasTable('app_cmspro_smtpmail_templates')) {
            return;
        }

        Schema::create('app_cmspro_smtpmail_templates', function ($table) {
            $table->bigIncrements('id');
            $table->string('code', 100);
            $table->string('name', 100);
            $table->string('category', 50)->default('custom');
            $table->string('subject', 255);
            $table->longText('body_html');
            $table->text('body_text')->nullable();
            $table->json('variables')->nullable();
            $table->unsignedBigInteger('account_id')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->unsignedTinyInteger('is_system')->default(0);
            $table->string('remark', 255)->default('');
            $table->timestamp('create_time')->nullable();
            $table->timestamp('update_time')->nullable();
        });
    }

    /**
     * 确保 apps 表存在且记录 SMTP邮箱 为「已启用」
     *
     * FriendLinkMailService::smtpmailAvailable() 依赖该记录判断应用可用性。
     */
    private function createAppsTable(): void
    {
        if (! Schema::hasTable('apps')) {
            Schema::create('apps', function ($table) {
                $table->bigIncrements('id');
                $table->string('app_id', 100);
                $table->string('name', 100)->nullable();
                $table->string('version', 50)->nullable();
                $table->unsignedTinyInteger('status')->default(1);
                $table->text('manifest')->nullable();
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        DB::table('apps')->insert([
            'app_id' => 'cmspro.smtpmail',
            'name' => 'SMTP邮箱',
            'version' => '1.0.3',
            'status' => 1,
        ]);

        // 友情链接应用自身也需记录（部分框架逻辑按 apps 表判定应用存在）
        DB::table('apps')->insert([
            'app_id' => 'friendlink',
            'name' => '友情链接',
            'version' => '1.0.3',
            'status' => 1,
        ]);
    }

    /**
     * 造一条友情链接记录
     */
    private function makeLink(array $attributes = []): FriendLink
    {
        return FriendLink::create(array_merge([
            'title' => '测试站点' . uniqid(),
            'url' => 'https://example.com',
            'contact_email' => 'partner@example.com',
            'sort' => 0,
            'status' => 1,
            'apply_status' => FriendLink::APPLY_NONE,
        ], $attributes));
    }

    /**
     * 写入一条配置项
     */
    private function setConfig(string $key, string $value): void
    {
        ConfigItem::updateOrCreate(
            ['code' => 'app_friendlink_' . $key],
            ['group_id' => 0, 'name' => $key, 'value' => $value, 'type' => 'text', 'status' => 1]
        );
        friendlink_forget_config_cache([$key]);
    }

    // ─────────────────────────────────────────────────────────
    // 1. 应用设置
    // ─────────────────────────────────────────────────────────

    public function test_settings_page_accessible(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->get('/admin/friendlink/settings')
            ->assertOk()
            ->assertSee('友情链接 · 应用设置', false);
    }

    public function test_settings_can_be_read(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/friendlink/api/settings')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.enable_apply', '1')
            ->assertJsonPath('data.smtpmail_available', '1');
    }

    /**
     * 保存设置：switch 未提交视为关闭，其余键按提交值落库
     */
    public function test_settings_update_normalizes_switch_and_persists(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->putJson('/admin/friendlink/api/settings', [
                'enable_apply' => 'on',
                'apply_need_review' => 'on',
                'default_status' => '0',
                'site_name' => '演示站点',
                'mail_audit_approved' => 'on',
                // mail_audit_rejected 故意不提交，应归一化为 '0'
            ]);

        $response->assertOk()->assertJsonPath('code', 0);

        $this->assertSame('1', DB::table('config_items')->where('code', 'app_friendlink_enable_apply')->value('value'));
        $this->assertSame('0', DB::table('config_items')->where('code', 'app_friendlink_default_status')->value('value'));
        $this->assertSame('演示站点', DB::table('config_items')->where('code', 'app_friendlink_site_name')->value('value'));
        $this->assertSame('1', DB::table('config_items')->where('code', 'app_friendlink_mail_audit_approved')->value('value'));
        $this->assertSame(
            '0',
            DB::table('config_items')->where('code', 'app_friendlink_mail_audit_rejected')->value('value'),
            '未提交的 switch 必须落库为 0，避免残留上次的开启状态'
        );
    }

    /**
     * 开启邮件开关时自动创建四个友情链接模板
     */
    public function test_enabling_mail_switch_creates_templates(): void
    {
        $this->assertSame(0, SmtpmailTemplate::count(), '前置条件：模板表初始为空');

        $this->actingAs($this->admin, 'admin')
            ->putJson('/admin/friendlink/api/settings', [
                'default_status' => '1',
                'mail_audit_approved' => 'on',
            ])
            ->assertOk()
            ->assertJsonPath('code', 0);

        $codes = SmtpmailTemplate::orderBy('code')->pluck('code')->all();
        $this->assertSame([
            FriendLinkMailService::TPL_APPLY_NOTIFY,
            FriendLinkMailService::TPL_APPROVED,
            FriendLinkMailService::TPL_REJECTED,
            FriendLinkMailService::TPL_INVALID,
        ], $codes);
    }

    /**
     * 重复保存不重复创建模板，且不覆盖用户已编辑的主题
     */
    public function test_ensure_templates_is_idempotent_and_keeps_edits(): void
    {
        $service = app(FriendLinkMailService::class);
        $service->ensureTemplates();

        $template = SmtpmailTemplate::where('code', FriendLinkMailService::TPL_APPROVED)->firstOrFail();
        $template->update(['subject' => '用户自定义主题']);

        $created = $service->ensureTemplates();

        $this->assertSame([], $created, '模板已存在时不应重复创建');
        $this->assertSame(4, SmtpmailTemplate::count());
        $this->assertSame(
            '用户自定义主题',
            SmtpmailTemplate::where('code', FriendLinkMailService::TPL_APPROVED)->value('subject'),
            '幂等创建不得覆盖用户编辑过的模板内容'
        );
    }

    /**
     * SMTP邮箱 未启用时不创建模板，保存接口给出明确提示
     */
    public function test_templates_not_created_when_smtpmail_disabled(): void
    {
        DB::table('apps')->where('app_id', 'cmspro.smtpmail')->update(['status' => 0]);

        $response = $this->actingAs($this->admin, 'admin')
            ->putJson('/admin/friendlink/api/settings', [
                'default_status' => '1',
                'mail_audit_approved' => 'on',
            ]);

        $response->assertOk()->assertJsonPath('code', 0);
        $this->assertStringContainsString('SMTP邮箱', $response->json('message'));
        $this->assertSame(0, SmtpmailTemplate::count());
    }

    // ─────────────────────────────────────────────────────────
    // 2. Logo 上传
    // ─────────────────────────────────────────────────────────

    public function test_logo_upload_accepts_raster_image(): void
    {
        Storage::fake('public_uploads');

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/friendlink/api/links/logo', [
                'file' => UploadedFile::fake()->image('logo.png', 120, 40),
            ]);

        $response->assertOk()->assertJsonPath('code', 0);

        $url = $response->json('data.url');
        $this->assertStringStartsWith('/uploads/friendlink/logo/', $url);
        $this->assertStringEndsWith('.png', $url);
        Storage::disk('public_uploads')->assertExists($response->json('data.path'));
    }

    public function test_logo_upload_accepts_svg(): void
    {
        Storage::fake('public_uploads');

        $svg = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64">'
            . '<rect width="64" height="64" fill="#1677ff"/></svg>';

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/friendlink/api/links/logo', [
                'file' => UploadedFile::fake()->createWithContent('logo.svg', $svg),
            ]);

        $response->assertOk()->assertJsonPath('code', 0);
        $this->assertSame('svg', $response->json('data.extension'));
        $this->assertStringEndsWith('.svg', $response->json('data.url'));
    }

    public function test_logo_upload_rejects_non_image(): void
    {
        Storage::fake('public_uploads');

        $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/friendlink/api/links/logo', [
                'file' => UploadedFile::fake()->createWithContent('evil.php', '<?php echo 1;'),
            ])
            ->assertOk()
            ->assertJsonPath('code', 40001);

        $this->assertSame([], Storage::disk('public_uploads')->allFiles());
    }

    /**
     * 带脚本的 SVG 必须拒绝：SVG 可内嵌 JS，直传等同于存储型 XSS
     */
    public function test_logo_upload_rejects_svg_with_script(): void
    {
        Storage::fake('public_uploads');

        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';

        $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/friendlink/api/links/logo', [
                'file' => UploadedFile::fake()->createWithContent('x.svg', $svg),
            ])
            ->assertOk()
            ->assertJsonPath('code', 40001)
            ->assertJsonPath('message', 'SVG 内含脚本或事件属性，已拒绝上传');
    }

    // ─────────────────────────────────────────────────────────
    // 3. 创建时间
    // ─────────────────────────────────────────────────────────

    /**
     * 列表接口返回 create_time，且格式为 Y-m-d H:i:s（非 ISO 8601）
     */
    public function test_link_list_returns_create_time_in_standard_format(): void
    {
        $link = $this->makeLink();

        $response = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/friendlink/api/links?per_page=10');

        $response->assertOk()->assertJsonPath('code', 0);

        $items = $response->json('data.items');
        $this->assertNotEmpty($items);

        $row = collect($items)->firstWhere('id', $link->id);
        $this->assertNotNull($row, '列表中应包含刚创建的链接');
        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
            (string) $row['create_time'],
            '创建时间必须是 Y-m-d H:i:s，禁止 ISO 8601'
        );
    }

    // ─────────────────────────────────────────────────────────
    // 4. 站内通知
    // ─────────────────────────────────────────────────────────

    /**
     * 前台提交待审核申请 → 推送一条站内通知
     */
    public function test_pending_apply_pushes_admin_notification(): void
    {
        app(\App\Apps\Friendlink\Services\FriendLinkService::class)->applyLink([
            'title' => '新申请站点',
            'url' => 'https://new.example.com',
            'contact_email' => 'new@example.com',
        ]);

        $rows = DB::table('admin_notifications')->get();
        $this->assertCount(1, $rows);

        $row = $rows->first();
        $this->assertSame('friendlink', $row->app_id, '通知必须携带 app_id，便于卸载清理');
        $this->assertSame('warning', $row->level);
        $this->assertStringContainsString('新申请站点', $row->title);
        $this->assertSame('/admin/friendlink/links', $row->link);
        $this->assertSame('friendlink.manage', $row->permission_code);
    }

    /**
     * 后台手动新增（apply_status=none）不推送通知
     */
    public function test_manual_link_does_not_push_notification(): void
    {
        $this->makeLink();

        $this->assertSame(0, DB::table('admin_notifications')->count());
    }

    /**
     * 编辑已存在的待审核链接不重复推送
     */
    public function test_editing_pending_link_does_not_push_again(): void
    {
        $link = $this->makeLink(['apply_status' => FriendLink::APPLY_PENDING]);
        $this->assertSame(1, DB::table('admin_notifications')->count());

        $link->update(['title' => '改名后的站点']);

        $this->assertSame(1, DB::table('admin_notifications')->count(), '编辑保存不应重复推送');
    }

    // ─────────────────────────────────────────────────────────
    // 5. 手动通知邮件
    // ─────────────────────────────────────────────────────────

    /**
     * 缺少联系邮箱时接口直接拒绝，不产生发送记录
     */
    public function test_notify_rejects_when_no_contact_email(): void
    {
        $link = $this->makeLink(['contact_email' => null]);

        $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/friendlink/api/links/' . $link->id . '/notify', ['scene' => 'invalid'])
            ->assertOk()
            ->assertJsonPath('code', 50008)
            ->assertJsonPath('message', '该链接未填写有效的联系邮箱，无法发送通知');
    }

    /**
     * 非法场景被参数校验拦截
     */
    public function test_notify_rejects_unknown_scene(): void
    {
        $link = $this->makeLink();

        $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/friendlink/api/links/' . $link->id . '/notify', ['scene' => 'bogus'])
            ->assertStatus(422);
    }

    /**
     * 链接不存在时返回业务错误
     */
    public function test_notify_rejects_missing_link(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/friendlink/api/links/999999/notify', ['scene' => 'invalid'])
            ->assertOk()
            ->assertJsonPath('code', 50006);
    }

    /**
     * 发送前自动补齐模板：即使模板被误删，手动通知也会重建后再发
     */
    public function test_notify_recreates_missing_templates(): void
    {
        $link = $this->makeLink();

        $result = app(FriendLinkMailService::class)->sendByScene('invalid', $link, ['reason' => '测试']);

        // 未配置真实发信账号时必然失败，这里只关心模板是否被补齐
        $this->assertFalse($result['success']);
        $this->assertSame(4, SmtpmailTemplate::count(), '发送前应补齐四个模板');
    }

    // ─────────────────────────────────────────────────────────
    // 附加：审核状态流转
    // ─────────────────────────────────────────────────────────

    /**
     * 审核通过后申请状态变为 approved、链接启用
     */
    public function test_review_approve_updates_status(): void
    {
        $link = $this->makeLink([
            'apply_status' => FriendLink::APPLY_PENDING,
            'status' => 0,
        ]);

        $this->actingAs($this->admin, 'admin')
            ->putJson('/admin/friendlink/api/links/' . $link->id . '/review', ['action' => 'approve'])
            ->assertOk()
            ->assertJsonPath('code', 0);

        $link->refresh();
        $this->assertSame(FriendLink::APPLY_APPROVED, $link->apply_status);
        $this->assertSame(1, (int) $link->status->value);
    }

    /**
     * 审核拒绝后保留备注，且未开启发信开关时不报错
     */
    public function test_review_reject_keeps_note_without_mail(): void
    {
        $link = $this->makeLink(['apply_status' => FriendLink::APPLY_PENDING]);

        $this->actingAs($this->admin, 'admin')
            ->putJson('/admin/friendlink/api/links/' . $link->id . '/review', [
                'action' => 'reject',
                'apply_note' => '未回链本站',
            ])
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('message', '已拒绝');

        $link->refresh();
        $this->assertSame(FriendLink::APPLY_REJECTED, $link->apply_status);
        $this->assertSame('未回链本站', $link->apply_note);
    }

    // ─────────────────────────────────────────────────────────
    // 6. 新申请通知（发给站长）
    // ─────────────────────────────────────────────────────────

    /**
     * 替换邮件服务为 mock，返回是否收到 sendApplyNotify 调用及其收件人
     *
     * @return \Mockery\MockInterface 断言用 mock
     */
    private function mockMailService(int $times, ?string $expectEmail = null): \Mockery\MockInterface
    {
        $mock = \Mockery::mock(FriendLinkMailService::class)->makePartial();
        $expectation = $mock->shouldReceive('sendApplyNotify')
            ->times($times)
            ->andReturn(['success' => true, 'message' => 'ok', 'record_id' => 1]);
        if ($expectEmail !== null) {
            $expectation->with(\Mockery::type(FriendLink::class), $expectEmail);
        }
        $this->app->instance(FriendLinkMailService::class, $mock);

        return $mock;
    }

    /**
     * 前台申请数据（需审核场景）
     */
    private function applyPayload(): array
    {
        return [
            'title' => '申请通知测试站点' . uniqid(),
            'url' => 'https://apply-notify.example.com',
            'contact_email' => 'applicant@example.com',
        ];
    }

    /**
     * 开启通知 + 需审核 + 合法邮箱 → 发送通知到配置邮箱
     */
    public function test_apply_notify_sent_when_enabled_and_need_review(): void
    {
        $this->setConfig('apply_need_review', '1');
        $this->setConfig('apply_notify_enable', '1');
        $this->setConfig('apply_notify_email', 'admin@example.com');

        $this->mockMailService(1, 'admin@example.com');

        $result = app(\App\Apps\Friendlink\Services\FriendLinkService::class)->applyLink($this->applyPayload());
        $this->assertSame(0, $result['code']);
    }

    /**
     * 关闭通知 → 不发送
     */
    public function test_apply_notify_not_sent_when_disabled(): void
    {
        $this->setConfig('apply_need_review', '1');
        $this->setConfig('apply_notify_enable', '0');
        $this->setConfig('apply_notify_email', 'admin@example.com');

        $this->mockMailService(0);

        app(\App\Apps\Friendlink\Services\FriendLinkService::class)->applyLink($this->applyPayload());
    }

    /**
     * 开启通知但邮箱为空 → 不发送
     */
    public function test_apply_notify_not_sent_when_email_empty(): void
    {
        $this->setConfig('apply_need_review', '1');
        $this->setConfig('apply_notify_enable', '1');
        $this->setConfig('apply_notify_email', '');

        $this->mockMailService(0);

        app(\App\Apps\Friendlink\Services\FriendLinkService::class)->applyLink($this->applyPayload());
    }

    /**
     * 开启通知但邮箱非法 → 不发送
     */
    public function test_apply_notify_not_sent_when_email_invalid(): void
    {
        $this->setConfig('apply_need_review', '1');
        $this->setConfig('apply_notify_enable', '1');
        $this->setConfig('apply_notify_email', 'not-an-email');

        $this->mockMailService(0);

        app(\App\Apps\Friendlink\Services\FriendLinkService::class)->applyLink($this->applyPayload());
    }

    /**
     * 无需审核（直接通过）→ 不发送通知
     */
    public function test_apply_notify_not_sent_when_no_review(): void
    {
        $this->setConfig('apply_need_review', '0');
        $this->setConfig('apply_notify_enable', '1');
        $this->setConfig('apply_notify_email', 'admin@example.com');

        $this->mockMailService(0);

        app(\App\Apps\Friendlink\Services\FriendLinkService::class)->applyLink($this->applyPayload());
    }

    /**
     * 设置页可读到新配置项，且可保存
     */
    public function test_apply_notify_settings_read_and_write(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->putJson('/admin/friendlink/api/settings', [
                'default_status' => '1',
                'apply_notify_enable' => 'on',
                'apply_notify_email' => 'boss@example.com',
            ])
            ->assertOk()
            ->assertJsonPath('code', 0);

        $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/friendlink/api/settings')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.apply_notify_enable', '1')
            ->assertJsonPath('data.apply_notify_email', 'boss@example.com');
    }
}