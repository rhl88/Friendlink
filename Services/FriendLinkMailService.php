<?php

namespace App\Apps\Friendlink\Services;

use App\Apps\CmsproSmtpmail\Models\SmtpmailTemplate;
use App\Apps\Friendlink\Models\FriendLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 友情链接 · 邮件通知服务
 *
 * 职责：
 * 1. 友情链接的 4 个邮件模板（审核通过 / 审核失败 / 链接失效 / 新申请通知）落在 SMTP邮箱的模板库中，
 *    由 ensureTemplates() 幂等创建，创建后可在「SMTP邮箱 → 邮件模板」中可视化编辑，
 *    本应用不重复实现模板编辑 UI。
 * 2. 发送统一走 smtpmail_send()（CmsproSmtpmail 的跨应用调用入口），应用未安装/未启用时
 *    函数内部直接返回失败数组，不抛异常，因此本应用无需强依赖 smtpmail。
 * 3. 所有发送失败只写日志并回传失败原因，绝不阻断主流程（审核、状态切换等）。
 *
 * 模板编码是跨应用调用的唯一键，编码常量与 Install 建模板、控制器发送三处共用。
 */
class FriendLinkMailService
{
    /**
     * 模板编码：审核通过
     */
    public const TPL_APPROVED = 'friendlink_audit_approved';

    /**
     * 模板编码：审核未通过
     */
    public const TPL_REJECTED = 'friendlink_audit_rejected';

    /**
     * 模板编码：新申请通知（发给站长/管理员，收件人取后台配置的通知邮箱）
     */
    public const TPL_APPLY_NOTIFY = 'friendlink_apply_notify';

    /**
     * 模板编码：链接失效
     */
    public const TPL_INVALID = 'friendlink_link_invalid';

    /**
     * SMTP邮箱应用 ID
     */
    private const SMTPMAIL_APP_ID = 'cmspro.smtpmail';

    /**
     * 全部模板编码
     *
     * @return array<int,string>
     */
    public static function templateCodes(): array
    {
        return [self::TPL_APPROVED, self::TPL_REJECTED, self::TPL_INVALID, self::TPL_APPLY_NOTIFY];
    }

    /**
     * SMTP邮箱是否可用（已安装且已启用）
     *
     * 判定口径与 smtpmail_enabled() 一致：应用记录存在且 status=1。
     * 这里不直接调用 smtpmail_enabled()，避免该函数未加载时（smtpmail 未启用）报错。
     */
    public function smtpmailAvailable(): bool
    {
        try {
            if (! class_exists(\App\Apps\CmsproSmtpmail\Services\MailService::class)) {
                return false;
            }

            return DB::table('apps')
                ->where('app_id', self::SMTPMAIL_APP_ID)
                ->where('status', 1)
                ->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 幂等创建友情链接邮件模板（已存在则跳过，不覆盖用户已编辑的内容）
     *
     * 调用时机：
     * - 安装/升级（Install::install / upgrade）
     * - 后台「应用设置」开启「审核通过发送邮件」等任一邮件开关时自动补建
     * - 手动发送邮件前兜底（模板被误删后仍能发送）
     *
     * @return array<int,string> 本次实际创建的模板编码
     */
    public function ensureTemplates(): array
    {
        if (! $this->smtpmailAvailable() || ! Schema::hasTable('app_cmspro_smtpmail_templates')) {
            return [];
        }

        $created = [];
        foreach ($this->templateDefinitions() as $definition) {
            if (SmtpmailTemplate::where('code', $definition['code'])->exists()) {
                continue;
            }

            try {
                SmtpmailTemplate::create($definition + [
                    'variables' => $definition['variables'],
                    'account_id' => null,
                    'status' => 1,
                    // 归属友情链接业务，仍标记为系统内置：避免在模板列表被误删；
                    // 编码不可改的约束由 TemplateService::update() 统一保证
                    'is_system' => 1,
                    'remark' => '友情链接应用邮件模板，可在本页编辑主题与正文；删除后将由友情链接应用自动重建',
                ]);

                $created[] = $definition['code'];
            } catch (\Throwable $e) {
                Log::warning('[friendlink][mail] 创建邮件模板失败', [
                    'code' => $definition['code'],
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $created;
    }

    /**
     * 按场景发送友情链接邮件
     *
     * @param string     $scene 场景：approved / rejected / invalid
     * @param FriendLink $link  链接模型
     * @param array      $extra 附加变量：reason（失败/失效原因）
     * @return array{success:bool,message:string,record_id:int}
     */
    public function sendByScene(string $scene, FriendLink $link, array $extra = []): array
    {
        $codeMap = [
            'approved' => self::TPL_APPROVED,
            'rejected' => self::TPL_REJECTED,
            'invalid' => self::TPL_INVALID,
        ];

        $code = $codeMap[$scene] ?? '';
        if ($code === '') {
            return ['success' => false, 'message' => '未知的邮件通知场景', 'record_id' => 0];
        }

        return $this->sendTemplate($link, $code, $extra);
    }

    /**
     * 发送「新申请通知」到站长配置的通知邮箱
     *
     * 与发给申请人的审核邮件不同：收件人取自 apply_notify_email 配置，
     * 而非链接的 contact_email，因此不复用 sendTemplate()。
     *
     * @param FriendLink $link     刚入库的待审核申请
     * @param string     $toEmail  站长通知邮箱（调用方已完成合法性校验）
     * @return array{success:bool,message:string,record_id:int}
     */
    public function sendApplyNotify(FriendLink $link, string $toEmail): array
    {
        $email = trim($toEmail);
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => '通知邮箱配置不合法，无法发送新申请通知', 'record_id' => 0];
        }

        if (! $this->smtpmailAvailable()) {
            return ['success' => false, 'message' => 'SMTP邮箱应用未安装或未启用，无法发送新申请通知', 'record_id' => 0];
        }

        $this->ensureTemplates();

        if (! function_exists('smtpmail_send')) {
            return ['success' => false, 'message' => 'SMTP邮箱应用未加载发信函数，请检查应用是否已启用', 'record_id' => 0];
        }

        $vars = [
            'site_name' => (string) friendlink_config('site_name', '') ?: (string) config('app.name', 'CmsPro'),
            'link_title' => (string) $link->title,
            'link_url' => (string) $link->url,
            'link_description' => (string) ($link->description ?? ''),
            'contact_email' => (string) ($link->contact_email ?? ''),
            'apply_note' => (string) ($link->apply_note ?? ''),
        ];

        try {
            $result = smtpmail_send(self::TPL_APPLY_NOTIFY, $email, $vars, [
                'queue' => false,
                'source' => 'friendlink',
                'operator' => 'system',
            ]);

            $success = (bool) ($result['success'] ?? false);

            return [
                'success' => $success,
                'message' => $success
                    ? '新申请通知已发送至 ' . $email
                    : (string) ($result['message'] ?? '新申请通知发送失败'),
                'record_id' => (int) ($result['record_id'] ?? 0),
            ];
        } catch (\Throwable $e) {
            Log::error('[friendlink][mail] 新申请通知发送异常', [
                'link_id' => $link->id,
                'to' => $email,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'message' => '新申请通知发送异常：' . $e->getMessage(), 'record_id' => 0];
        }
    }

    /**
     * 按模板编码向链接的联系邮箱发送邮件
     *
     * @param array $extra 额外模板变量，覆盖默认变量（如 reason）
     * @return array{success:bool,message:string,record_id:int}
     */
    public function sendTemplate(FriendLink $link, string $templateCode, array $extra = []): array
    {
        $email = trim((string) $link->contact_email);
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => '该链接未填写有效的联系邮箱，无法发送通知', 'record_id' => 0];
        }

        if (! $this->smtpmailAvailable()) {
            return ['success' => false, 'message' => 'SMTP邮箱应用未安装或未启用，请先安装并启用「SMTP邮箱」应用', 'record_id' => 0];
        }

        // 模板被误删时兜底重建，避免手动通知直接失败。
        // 必须放在 smtpmail_send() 可用性判断之前：模板表与模型由本应用直接操作，
        // 不依赖 smtpmail 的 helpers.php 是否已加载。
        $this->ensureTemplates();

        if (! function_exists('smtpmail_send')) {
            return ['success' => false, 'message' => 'SMTP邮箱应用未加载发信函数，请检查应用是否已启用', 'record_id' => 0];
        }

        $vars = array_merge([
            'site_name' => (string) friendlink_config('site_name', '') ?: (string) config('app.name', 'CmsPro'),
            'link_title' => (string) $link->title,
            'link_url' => (string) $link->url,
            'link_logo' => (string) ($link->logo ?? ''),
            'link_description' => (string) ($link->description ?? ''),
            'apply_note' => (string) ($link->apply_note ?? ''),
            'reason' => (string) ($extra['reason'] ?? ($link->apply_note ?? '')),
            'contact_email' => $email,
        ], $extra);

        try {
            // 手动通知面向单个收件人，强制同步发送以便后台立即看到结果
            $result = smtpmail_send($templateCode, $email, $vars, [
                'queue' => false,
                'source' => 'friendlink',
                'operator' => (string) (auth('admin')->user()?->username ?? 'system'),
            ]);

            $success = (bool) ($result['success'] ?? false);

            return [
                'success' => $success,
                'message' => $success
                    ? '邮件已发送至 ' . $email
                    : (string) ($result['message'] ?? '邮件发送失败'),
                'record_id' => (int) ($result['record_id'] ?? 0),
            ];
        } catch (\Throwable $e) {
            Log::error('[friendlink][mail] 邮件发送异常', [
                'link_id' => $link->id,
                'template' => $templateCode,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'message' => '邮件发送异常：' . $e->getMessage(), 'record_id' => 0];
        }
    }

    /**
     * 三个模板的完整定义（首次创建时写入，之后用户在 SMTP邮箱 中自行编辑）
     *
     * 变量占位符遵循 TemplateRenderer 约定：{{var}} 转义输出、{{{var}}} 原样输出；
     * 内置 site_name / year / date / datetime 由渲染器自动注入。
     *
     * @return array<int,array<string,mixed>>
     */
    protected function templateDefinitions(): array
    {
        return [
            [
                'code' => self::TPL_APPROVED,
                'name' => '友情链接 · 审核通过',
                'category' => 'friendlink',
                'subject' => '【{{site_name}}】友情链接申请已通过审核',
                'body_html' => $this->wrapHtml(
                    '<h2 style="margin:0 0 16px;font-size:20px;color:#1f2329;">友情链接申请已通过</h2>'
                    . '<p style="margin:0 0 12px;">您好，您在 {{site_name}} 提交的友情链接申请已审核通过，链接已正式上线。</p>'
                    . '<table cellpadding="0" cellspacing="0" style="margin:0 0 16px;font-size:14px;color:#4e5969;">'
                    . '<tr><td style="padding:4px 12px 4px 0;color:#86909c;">网站名称</td><td>{{link_title}}</td></tr>'
                    . '<tr><td style="padding:4px 12px 4px 0;color:#86909c;">网站地址</td><td><a href="{{link_url}}" style="color:#1e9fff;">{{link_url}}</a></td></tr>'
                    . '<tr><td style="padding:4px 12px 4px 0;color:#86909c;">审核时间</td><td>{{datetime}}</td></tr>'
                    . '</table>'
                    . '<p style="margin:0 0 8px;">欢迎在您的站点保留本站链接，如需调整展示信息请直接回复本邮件。</p>'
                ),
                'body_text' => "友情链接申请已通过\n\n您好，您在 {{site_name}} 提交的友情链接申请已审核通过，链接已正式上线。\n网站名称：{{link_title}}\n网站地址：{{link_url}}\n审核时间：{{datetime}}\n\n—— {{site_name}}",
                'variables' => [
                    ['name' => 'link_title', 'label' => '网站名称'],
                    ['name' => 'link_url', 'label' => '网站地址'],
                    ['name' => 'link_description', 'label' => '网站描述'],
                ],
            ],
            [
                'code' => self::TPL_REJECTED,
                'name' => '友情链接 · 审核未通过',
                'category' => 'friendlink',
                'subject' => '【{{site_name}}】友情链接申请审核结果通知',
                'body_html' => $this->wrapHtml(
                    '<h2 style="margin:0 0 16px;font-size:20px;color:#1f2329;">友情链接申请未通过</h2>'
                    . '<p style="margin:0 0 12px;">您好，您在 {{site_name}} 提交的友情链接申请经审核未通过。</p>'
                    . '<table cellpadding="0" cellspacing="0" style="margin:0 0 16px;font-size:14px;color:#4e5969;">'
                    . '<tr><td style="padding:4px 12px 4px 0;color:#86909c;">网站名称</td><td>{{link_title}}</td></tr>'
                    . '<tr><td style="padding:4px 12px 4px 0;color:#86909c;">网站地址</td><td><a href="{{link_url}}" style="color:#1e9fff;">{{link_url}}</a></td></tr>'
                    . '<tr><td style="padding:4px 12px 4px 0;color:#86909c;">未通过原因</td><td>{{reason}}</td></tr>'
                    . '</table>'
                    . '<p style="margin:0 0 8px;">您可以在调整站点后重新提交申请，或直接回复本邮件与我们沟通。</p>'
                ),
                'body_text' => "友情链接申请未通过\n\n您好，您在 {{site_name}} 提交的友情链接申请经审核未通过。\n网站名称：{{link_title}}\n网站地址：{{link_url}}\n未通过原因：{{reason}}\n\n您可以在调整站点后重新提交申请。\n—— {{site_name}}",
                'variables' => [
                    ['name' => 'link_title', 'label' => '网站名称'],
                    ['name' => 'link_url', 'label' => '网站地址'],
                    ['name' => 'reason', 'label' => '未通过原因'],
                ],
            ],
            [
                'code' => self::TPL_INVALID,
                'name' => '友情链接 · 链接失效通知',
                'category' => 'friendlink',
                'subject' => '【{{site_name}}】友情链接已失效，请及时恢复',
                'body_html' => $this->wrapHtml(
                    '<h2 style="margin:0 0 16px;font-size:20px;color:#1f2329;">友情链接已失效</h2>'
                    . '<p style="margin:0 0 12px;">您好，我们检测到贵站在 {{site_name}} 的友情链接已失效或已移除本站链接。</p>'
                    . '<table cellpadding="0" cellspacing="0" style="margin:0 0 16px;font-size:14px;color:#4e5969;">'
                    . '<tr><td style="padding:4px 12px 4px 0;color:#86909c;">网站名称</td><td>{{link_title}}</td></tr>'
                    . '<tr><td style="padding:4px 12px 4px 0;color:#86909c;">网站地址</td><td><a href="{{link_url}}" style="color:#1e9fff;">{{link_url}}</a></td></tr>'
                    . '<tr><td style="padding:4px 12px 4px 0;color:#86909c;">失效原因</td><td>{{reason}}</td></tr>'
                    . '</table>'
                    . '<p style="margin:0 0 8px;">请在本站恢复正常链接后回复本邮件，我们将在核实后继续保留展示。</p>'
                ),
                'body_text' => "友情链接已失效\n\n您好，我们检测到贵站在 {{site_name}} 的友情链接已失效或已移除本站链接。\n网站名称：{{link_title}}\n网站地址：{{link_url}}\n失效原因：{{reason}}\n\n请在本站恢复正常链接后回复本邮件。\n—— {{site_name}}",
                'variables' => [
                    ['name' => 'link_title', 'label' => '网站名称'],
                    ['name' => 'link_url', 'label' => '网站地址'],
                    ['name' => 'reason', 'label' => '失效原因'],
                ],
            ],
            [
                'code' => self::TPL_APPLY_NOTIFY,
                'name' => '友情链接 · 新申请通知',
                'category' => 'friendlink',
                'subject' => '【{{site_name}}】收到新的友情链接申请，请及时审核',
                'body_html' => $this->wrapHtml(
                    '<h2 style="margin:0 0 16px;font-size:20px;color:#1f2329;">收到新的友情链接申请</h2>'
                    . '<p style="margin:0 0 12px;">您的站点 {{site_name}} 收到一条新的友情链接申请，等待审核。</p>'
                    . '<table cellpadding="0" cellspacing="0" style="margin:0 0 16px;font-size:14px;color:#4e5969;">'
                    . '<tr><td style="padding:4px 12px 4px 0;color:#86909c;">网站名称</td><td>{{link_title}}</td></tr>'
                    . '<tr><td style="padding:4px 12px 4px 0;color:#86909c;">网站地址</td><td><a href="{{link_url}}" style="color:#1e9fff;">{{link_url}}</a></td></tr>'
                    . '<tr><td style="padding:4px 12px 4px 0;color:#86909c;">网站描述</td><td>{{link_description}}</td></tr>'
                    . '<tr><td style="padding:4px 12px 4px 0;color:#86909c;">联系邮箱</td><td>{{contact_email}}</td></tr>'
                    . '<tr><td style="padding:4px 12px 4px 0;color:#86909c;">申请时间</td><td>{{datetime}}</td></tr>'
                    . '</table>'
                    . '<p style="margin:0 0 8px;">请登录后台「友情链接 → 链接管理」进行审核。</p>'
                ),
                'body_text' => "收到新的友情链接申请\n\n您的站点 {{site_name}} 收到一条新的友情链接申请，等待审核。\n网站名称：{{link_title}}\n网站地址：{{link_url}}\n网站描述：{{link_description}}\n联系邮箱：{{contact_email}}\n申请时间：{{datetime}}\n\n请登录后台「友情链接 → 链接管理」进行审核。\n—— {{site_name}}",
                'variables' => [
                    ['name' => 'link_title', 'label' => '网站名称'],
                    ['name' => 'link_url', 'label' => '网站地址'],
                    ['name' => 'link_description', 'label' => '网站描述'],
                    ['name' => 'contact_email', 'label' => '申请人联系邮箱'],
                ],
            ],
        ];
    }

    /**
     * 统一的邮件外壳（保证三封邮件视觉一致，内联样式兼容主流邮箱客户端）
     */
    protected function wrapHtml(string $inner): string
    {
        return '<div style="font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Arial,sans-serif;'
            . 'max-width:600px;margin:0 auto;padding:24px;color:#1f2329;line-height:1.7;font-size:14px;">'
            . $inner
            . '<hr style="border:none;border-top:1px solid #e5e6eb;margin:20px 0 12px;">'
            . '<p style="margin:0;color:#86909c;font-size:12px;">本邮件由 {{site_name}} 自动发送，请勿直接回复。</p>'
            . '<p style="margin:4px 0 0;color:#86909c;font-size:12px;">&copy; {{year}} {{site_name}}</p>'
            . '</div>';
    }
}