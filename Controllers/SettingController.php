<?php

namespace App\Apps\Friendlink\Controllers;

use App\Apps\Friendlink\Services\FriendLinkMailService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\AdminUser;
use App\Models\ConfigGroup;
use App\Models\ConfigItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * 后台 · 友情链接应用设置
 *
 * 遵循开发文档后台设置页规范：
 * 1. 白名单强制 —— 只处理 ALLOWED_KEYS 中的键（与 manifest.json config_groups 完全一致），
 *    禁止 all()/except() 落库，防越权写入；
 * 2. switch 兜底 —— checkbox 未勾选时浏览器不提交，必须在 SWITCH_KEYS 中显式归一化为 '1'/'0'；
 * 3. group_id 真实解析 —— 补建 ConfigItem 时按 manifest 查 config_groups 表取真实主键，
 *    写 0 会触发唯一索引冲突；
 * 4. 保存后清应用配置缓存，保证 friendlink_config() 立即读到新值；
 * 5. 开启任一邮件开关时自动创建友情链接邮件模板（已存在则跳过）。
 */
class SettingController extends Controller
{
    /**
     * 应用 ID
     */
    private const APP_ID = 'friendlink';

    /**
     * 应用根目录相对路径（解析 manifest 用）
     */
    private const APP_PATH = 'app/Apps/Friendlink';

    /**
     * 配置项 code 前缀
     */
    private const CONFIG_PREFIX = 'app_friendlink_';

    /**
     * 允许写入的配置键白名单
     *
     * 必须与 manifest.json 的 config_groups[].items[].name 完全一致。
     */
    private const ALLOWED_KEYS = [
        // 基础设置
        'enable_apply',
        'apply_need_review',
        'apply_detect_link',
        'default_status',
        'apply_notify_enable',
        'apply_notify_email',
        // 邮件通知设置
        'site_name',
        'mail_audit_approved',
        'mail_audit_rejected',
    ];

    /**
     * switch 类型的配置键（未提交视为关闭）
     */
    private const SWITCH_KEYS = [
        'enable_apply',
        'apply_need_review',
        'apply_detect_link',
        'apply_notify_enable',
        'mail_audit_approved',
        'mail_audit_rejected',
    ];

    /**
     * 邮件类开关：任一开启时需要保证模板已创建
     */
    private const MAIL_KEYS = [
        'apply_notify_enable',
        'mail_audit_approved',
        'mail_audit_rejected',
    ];

    protected FriendLinkMailService $mailService;

    public function __construct(FriendLinkMailService $mailService)
    {
        $this->mailService = $mailService;
    }

    /**
     * 设置页
     */
    public function index()
    {
        return view('friendlink::settings.index');
    }

    /**
     * 读取当前配置
     */
    public function getSettings()
    {
        $settings = [];
        foreach (self::ALLOWED_KEYS as $key) {
            $settings[$key] = (string) friendlink_config($key, '');
        }

        // 附加环境状态，供前端提示邮件功能是否可用
        $settings['smtpmail_available'] = $this->mailService->smtpmailAvailable() ? '1' : '0';
        $settings['template_codes'] = implode(',', FriendLinkMailService::templateCodes());

        return response()->json(ApiResponse::success($settings));
    }

    /**
     * 保存配置
     */
    public function update(Request $request)
    {
        if (! $this->hasPermission('friendlink.manage')) {
            return response()->json(ApiResponse::error(40301, '无权修改应用设置'));
        }

        $validated = $request->validate([
            'enable_apply' => 'nullable',
            'apply_need_review' => 'nullable',
            'apply_detect_link' => 'nullable',
            'default_status' => 'required|in:0,1',
            'apply_notify_enable' => 'nullable',
            'apply_notify_email' => 'nullable|string|max:100',
            'site_name' => 'nullable|string|max:100',
            'mail_audit_approved' => 'nullable',
            'mail_audit_rejected' => 'nullable',
        ], [
            'default_status.required' => '请选择新链接默认状态',
            'default_status.in' => '新链接默认状态取值不合法',
            'apply_notify_email.max' => '通知邮箱不能超过 100 个字符',
            'site_name.max' => '站点名称不能超过 100 个字符',
        ]);

        // switch 字段兜底：未提交视为关闭
        foreach (self::SWITCH_KEYS as $key) {
            $validated[$key] = $this->normalizeSwitch($validated[$key] ?? null);
        }

        $groupMap = $this->resolveConfigGroupMap();

        foreach (self::ALLOWED_KEYS as $key) {
            if (! array_key_exists($key, $validated)) {
                continue;
            }

            $this->saveConfigItem($key, (string) $validated[$key], $groupMap);
        }

        friendlink_forget_config_cache(self::ALLOWED_KEYS);

        // 邮件开关开启时自动创建模板（幂等，已存在不覆盖用户编辑）
        $created = [];
        $mailEnabled = false;
        foreach (self::MAIL_KEYS as $key) {
            if ($validated[$key] === '1') {
                $mailEnabled = true;
            }
        }

        if ($mailEnabled) {
            $created = $this->mailService->ensureTemplates();
        }

        $message = '设置保存成功';
        if ($mailEnabled && ! $this->mailService->smtpmailAvailable()) {
            $message .= '；但 SMTP邮箱 应用未启用，邮件暂时无法发出';
        } elseif ($created !== []) {
            $message .= '；已自动创建 ' . count($created) . ' 个友情链接邮件模板';
        }

        return response()->json(ApiResponse::success(['created_templates' => $created], $message));
    }

    /**
     * 手动重建友情链接邮件模板（模板被误删后的恢复入口）
     */
    public function rebuildTemplates()
    {
        if (! $this->hasPermission('friendlink.manage')) {
            return response()->json(ApiResponse::error(40301, '无权操作应用设置'));
        }

        if (! $this->mailService->smtpmailAvailable()) {
            return response()->json(ApiResponse::error(50007, 'SMTP邮箱应用未安装或未启用，无法创建模板'));
        }

        $created = $this->mailService->ensureTemplates();

        return response()->json(ApiResponse::success(
            ['created_templates' => $created],
            $created === [] ? '模板已存在，无需重建' : '已创建 ' . count($created) . ' 个邮件模板'
        ));
    }

    /**
     * 写入单个配置项（存在则更新值，不存在则按 manifest 结构补建）
     *
     * @param array<string,int> $groupMap 键名 → 配置组 ID
     */
    protected function saveConfigItem(string $key, string $value, array $groupMap): void
    {
        $code = self::CONFIG_PREFIX . $key;
        $item = ConfigItem::where('code', $code)->first();

        if ($item !== null) {
            $item->update(['value' => $value]);

            return;
        }

        $groupId = $groupMap[$key] ?? 0;
        if ($groupId <= 0) {
            Log::warning('[friendlink][setting] 配置项所属分组未找到，跳过补建：' . $code);

            return;
        }

        ConfigItem::create([
            'group_id' => $groupId,
            'name' => $key,
            'code' => $code,
            'value' => $value,
            'type' => 'text',
            'sort' => 0,
            'status' => 1,
        ]);
    }

    /**
     * 解析「配置键名 → 配置组 ID」映射（以 manifest 声明为基准查真实主键）
     *
     * @return array<string,int>
     */
    protected function resolveConfigGroupMap(): array
    {
        $manifestPath = base_path(self::APP_PATH . '/manifest.json');
        if (! file_exists($manifestPath)) {
            return [];
        }

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        if (! is_array($manifest)) {
            return [];
        }

        $map = [];
        foreach ($manifest['config_groups'] ?? [] as $group) {
            $groupCode = self::CONFIG_PREFIX . ($group['name'] ?? '');
            $groupId = (int) ConfigGroup::where('code', $groupCode)->value('id');
            if ($groupId <= 0) {
                continue;
            }

            foreach ($group['items'] ?? [] as $item) {
                if (isset($item['name'])) {
                    $map[$item['name']] = $groupId;
                }
            }
        }

        return $map;
    }

    /**
     * switch 值归一化（兼容 layui 的 'on'、'1'、JSON true）
     */
    protected function normalizeSwitch(mixed $value): string
    {
        return in_array($value, ['on', 'true', true, 1, '1'], true) ? '1' : '0';
    }

    /**
     * 校验当前管理员是否具备指定权限（超管由 AdminUser::hasPermission 内放行）
     */
    protected function hasPermission(string $code): bool
    {
        /** @var AdminUser|null $user */
        $user = auth('admin')->user();

        return $user !== null && $user->hasPermission($code);
    }
}