<?php

namespace App\Apps\Friendlink\Tests\Feature;

use App\Apps\Friendlink\Models\FriendLink;
use App\Apps\Friendlink\ServiceProvider;
use App\Apps\Friendlink\Services\FriendLinkService;
use App\Models\AdminUser;
use App\Models\ConfigItem;
use Database\Seeders\AdminRoleSeeder;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase as BaseTestCase;

/**
 * 友情链接 · 申请检测功能测试
 *
 * 需求：应用设置新增「申请检测本站链接」开关，开启后提交申请时先 GET 目标站 HTML，
 * 确认页面中已存在指向本站的链接才允许入库。
 *
 * 覆盖要点：
 * 1. 开关关闭（默认）：完全不发起 HTTP 请求，申请直接入库；
 * 2. 开关开启 + 目标站含本站链接：申请通过；
 * 3. 开关开启 + 目标站不含本站链接：拒绝入库，且提示可操作；
 * 4. 开关开启 + 目标站访问失败/超时：拒绝入库；
 * 5. 协议相对/相对路径写法也能正确识别；
 * 6. SSRF 防护仍然生效：内网地址不发请求直接拒绝；
 * 7. 设置页可读写该开关。
 */
class ApplyDetectTest extends BaseTestCase
{
    use RefreshDatabase;

    /** 本站主域名（通过 config_items 的 main_domain 注入，避免依赖 APP_URL） */
    private const MAIN_DOMAIN = 'cmspro.test';

    private AdminUser $admin;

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
                    // sqlite 不支持 MySQL 专用 COMMENT 语句，建表成功后统一校验
                    $lastException = $e;
                }
            }
        }

        if (! Schema::hasTable('app_friendlink_links') || ! Schema::hasTable('app_friendlink_groups')) {
            throw $lastException ?? new \RuntimeException('Friendlink 应用迁移未成功建表');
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

        // 检测类用例禁止真实外网请求：未被 fake 命中的请求直接抛异常，
        // 避免 DNS/外网抖动影响测试结果（本机对不存在域名解析要等 11 秒超时）。
        Http::preventStrayRequests();

        $this->admin = AdminUser::query()->where('username', 'admin')->firstOrFail();

        // 固定本站主域名为 cmspro.test，使检测口径与断言不依赖运行环境。
        // 种子数据里可能已有 main_domain 记录，必须覆盖而非追加：
        // resolveMainHost() 用 value() 取第一条，追加会命中旧值。
        DB::table('config_items')->updateOrInsert(
            ['code' => 'main_domain'],
            [
                'group_id' => 0,
                'name' => '主域名',
                'value' => self::MAIN_DOMAIN,
                'type' => 'text',
                'status' => 1,
            ]
        );

        $this->seedConfigGroup();
    }

    /**
     * 补建 manifest 声明的配置组
     *
     * 真实环境由安装/升级流程写入；设置页保存时按 manifest 里声明的组名查真实分组 ID，
     * 缺组会跳过补建，因此测试必须先建好这个组，才能验证配置落库。
     */
    private function seedConfigGroup(): void
    {
        $manifest = json_decode((string) file_get_contents(__DIR__ . '/../../manifest.json'), true);

        foreach ($manifest['config_groups'] ?? [] as $groupData) {
            $groupCode = 'app_friendlink_' . $groupData['name'];

            if (DB::table('config_groups')->where('code', $groupCode)->exists()) {
                continue;
            }

            DB::table('config_groups')->insert([
                'name' => $groupData['title'],
                'code' => $groupCode,
                'app_id' => 'friendlink',
                'sort' => 0,
                'status' => 1,
            ]);
        }
    }

    /**
     * 写入应用配置
     */
    private function setConfig(string $key, string $value): void
    {
        ConfigItem::updateOrCreate(
            ['code' => 'app_friendlink_' . $key],
            ['group_id' => 0, 'name' => $key, 'value' => $value, 'type' => 'switch', 'status' => 1]
        );
        friendlink_forget_config_cache([$key]);
    }

    /**
     * 构造申请数据
     */
    private function applyPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => '申请站点',
            'url' => 'https://www.example.com',
            'contact_email' => 'partner@example.com',
        ], $overrides);
    }

    /**
     * 含本站链接的正常页面
     */
    private function htmlWithBacklink(): string
    {
        return '<html><body><h1>合作伙伴</h1>'
            . '<a href="https://' . self::MAIN_DOMAIN . '/">' . self::MAIN_DOMAIN . '</a>'
            . '</body></html>';
    }

    // ─────────────────────────────────────────────────────────
    // 开关关闭：不发起请求
    // ─────────────────────────────────────────────────────────

    public function test_detect_disabled_by_default_allows_apply_without_request(): void
    {
        Http::fake(); // 若发起任何请求即会命中 fake，但仍允许；关键是断言请求数为 0

        $result = app(FriendLinkService::class)->applyLink($this->applyPayload());

        $this->assertSame(0, $result['code'], '开关关闭时申请应直接通过');
        Http::assertNothingSent();
        $this->assertSame(1, FriendLink::count());
    }

    // ─────────────────────────────────────────────────────────
    // 开关开启：通过 / 拒绝
    // ─────────────────────────────────────────────────────────

    public function test_detect_enabled_allows_apply_when_backlink_found(): void
    {
        $this->setConfig('apply_detect_link', '1');
        Http::fake([
            'www.example.com*' => Http::response($this->htmlWithBacklink(), 200),
        ]);

        $result = app(FriendLinkService::class)->applyLink($this->applyPayload());

        $this->assertSame(0, $result['code'], '页面含本站链接时应允许申请');
        $this->assertSame(1, FriendLink::count());

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'www.example.com')
                && $request->method() === 'GET';
        });
    }

    public function test_detect_enabled_rejects_apply_when_backlink_missing(): void
    {
        $this->setConfig('apply_detect_link', '1');
        Http::fake([
            'www.example.com*' => Http::response('<html><body><a href="https://other.site/">别的站</a></body></html>', 200),
        ]);

        $result = app(FriendLinkService::class)->applyLink($this->applyPayload());

        $this->assertSame(50007, $result['code'], '未找到本站链接时必须拒绝');
        $this->assertStringContainsString('未在您提交的网站页面中找到指向本站', $result['message']);
        $this->assertStringContainsString(self::MAIN_DOMAIN, $result['message'], '提示应告诉申请人本站域名');
        $this->assertSame(0, FriendLink::count(), '被拒绝的申请不得入库');
    }

    public function test_detect_enabled_rejects_apply_when_target_unreachable(): void
    {
        $this->setConfig('apply_detect_link', '1');
        Http::fake([
            'www.example.com*' => Http::response('', 500),
        ]);

        $result = app(FriendLinkService::class)->applyLink($this->applyPayload());

        $this->assertSame(50007, $result['code']);
        $this->assertStringContainsString('返回异常状态', $result['message']);
        $this->assertSame(0, FriendLink::count());
    }

    public function test_detect_enabled_rejects_apply_when_connection_fails(): void
    {
        $this->setConfig('apply_detect_link', '1');
        Http::fake([
            'www.example.com*' => Http::failedConnection(),
        ]);

        $result = app(FriendLinkService::class)->applyLink($this->applyPayload());

        $this->assertSame(50007, $result['code']);
        $this->assertStringContainsString('无法访问您提交的网站', $result['message']);
        $this->assertSame(0, FriendLink::count());
    }

    // ─────────────────────────────────────────────────────────
    // 链接写法兼容
    // ─────────────────────────────────────────────────────────

    /**
     * 协议相对写法（//domain/path）也应被识别为回链
     */
    public function test_detect_recognizes_protocol_relative_link(): void
    {
        $this->setConfig('apply_detect_link', '1');
        Http::fake([
            'www.example.com*' => Http::response(
                '<html><body><a href="//' . self::MAIN_DOMAIN . '/about">友情链接</a></body></html>',
                200
            ),
        ]);

        $result = app(FriendLinkService::class)->applyLink($this->applyPayload());

        $this->assertSame(0, $result['code'], '协议相对写法应被识别');
        $this->assertSame(1, FriendLink::count());
    }

    /**
     * 带 www 前缀的本站链接也应命中（主域名比对前会去 www）
     */
    public function test_detect_recognizes_www_variant(): void
    {
        $this->setConfig('apply_detect_link', '1');
        Http::fake([
            'www.example.com*' => Http::response(
                '<html><body><a href="https://www.' . self::MAIN_DOMAIN . '/">本站</a></body></html>',
                200
            ),
        ]);

        $result = app(FriendLinkService::class)->applyLink($this->applyPayload());

        $this->assertSame(0, $result['code'], '带 www 的写法应被识别');
    }

    // ─────────────────────────────────────────────────────────
    // 显示位置（display_url）检测联动
    // ─────────────────────────────────────────────────────────

    /**
     * 申请时填写了显示位置：检测应抓取该页面而非站点首页
     */
    public function test_detect_uses_display_url_when_provided(): void
    {
        $this->setConfig('apply_detect_link', '1');
        Http::fake([
            'www.example.com*' => Http::response($this->htmlWithBacklink(), 200),
        ]);

        $result = app(FriendLinkService::class)->applyLink($this->applyPayload([
            'url' => 'https://www.example.com/blog',
            'display_url' => 'https://www.example.com/links.html',
        ]));

        $this->assertSame(0, $result['code']);
        Http::assertSent(function ($request) {
            return $request->url() === 'https://www.example.com/links.html';
        });
        $this->assertSame(
            'https://www.example.com/links.html',
            FriendLink::first()->display_url,
            '显示位置应随申请一并入库'
        );
    }

    /**
     * 显示位置留空：视为展示在对方首页，检测抓取站点首页（去掉路径与 query）
     */
    public function test_detect_falls_back_to_homepage_when_display_url_empty(): void
    {
        $this->setConfig('apply_detect_link', '1');
        Http::fake([
            'www.example.com*' => Http::response($this->htmlWithBacklink(), 200),
        ]);

        $result = app(FriendLinkService::class)->applyLink($this->applyPayload([
            'url' => 'https://www.example.com/blog/post?id=1',
        ]));

        $this->assertSame(0, $result['code']);
        Http::assertSent(function ($request) {
            return $request->url() === 'https://www.example.com';
        });
        $this->assertNull(FriendLink::first()->display_url);
    }

    /**
     * 批量检测同样按「显示位置」抓取：填了展示页面按该页面校验
     */
    public function test_batch_detect_uses_display_url(): void
    {
        FriendLink::create([
            'title' => '伙伴站',
            'url' => 'https://www.example.com',
            'display_url' => 'https://www.example.com/friendly',
            'status' => 1,
            'apply_status' => 'approved',
        ]);

        Http::fake([
            'www.example.com*' => Http::response($this->htmlWithBacklink(), 200),
        ]);

        $result = app(FriendLinkService::class)->detectLinks();
        $this->assertSame(0, $result['code']);
        $this->assertSame(0, $result['data']['failed'], '展示页面已回链时批量检测应通过');
        Http::assertSent(function ($request) {
            return $request->url() === 'https://www.example.com/friendly';
        });
    }

    // ─────────────────────────────────────────────────────────
    // SSRF 防护回归
    // ─────────────────────────────────────────────────────────

    /**
     * 内网地址必须在不发起请求的前提下被拒绝，防止被用作内网探测
     */
    public function test_detect_blocks_internal_address_without_request(): void
    {
        $this->setConfig('apply_detect_link', '1');
        Http::fake();

        $result = app(FriendLinkService::class)->applyLink(
            $this->applyPayload(['url' => 'http://127.0.0.1/admin'])
        );

        $this->assertSame(50007, $result['code']);
        $this->assertStringContainsString('内网或保留地址', $result['message']);
        Http::assertNothingSent();
        $this->assertSame(0, FriendLink::count());
    }

    // ─────────────────────────────────────────────────────────
    // 单条检测方法直测
    // ─────────────────────────────────────────────────────────

    public function test_inspect_url_returns_main_domain_and_result(): void
    {
        Http::fake([
            'www.example.com*' => Http::response($this->htmlWithBacklink(), 200),
        ]);

        $result = app(FriendLinkService::class)->inspectUrl('https://www.example.com');

        $this->assertTrue($result['passed']);
        $this->assertSame(self::MAIN_DOMAIN, $result['main_domain']);
        $this->assertSame('已找到本站链接', $result['message']);
    }

    // ─────────────────────────────────────────────────────────
    // 设置页读写
    // ─────────────────────────────────────────────────────────

    public function test_settings_page_shows_detect_switch(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->get('/admin/friendlink/settings');

        $response->assertOk();
        // 设置页表单标签为「申请检测」；完整名称「申请检测本站链接」仅在 manifest 中
        $response->assertSee('申请检测', false);
        $response->assertSee('name="apply_detect_link"', false);
    }

    public function test_settings_can_toggle_detect_switch(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->putJson('/admin/friendlink/api/settings', [
                'default_status' => '1',
                'apply_detect_link' => 'on',
            ])
            ->assertOk()
            ->assertJsonPath('code', 0);

        $this->assertSame(
            '1',
            DB::table('config_items')->where('code', 'app_friendlink_apply_detect_link')->value('value')
        );
        $this->assertTrue(friendlink_config_bool('apply_detect_link', false));
    }

    /**
     * 关闭开关时同样需要落库为 0（未勾选的 switch 不会提交）
     */
    public function test_settings_can_disable_detect_switch(): void
    {
        $this->setConfig('apply_detect_link', '1');

        $this->actingAs($this->admin, 'admin')
            ->putJson('/admin/friendlink/api/settings', [
                'default_status' => '1',
                // apply_detect_link 不提交 → 应归一化为 0
            ])
            ->assertOk();

        $this->assertSame(
            '0',
            DB::table('config_items')->where('code', 'app_friendlink_apply_detect_link')->value('value')
        );
        $this->assertFalse(friendlink_config_bool('apply_detect_link', true));
    }
}