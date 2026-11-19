<?php

namespace App\Apps\Friendlink\Services;

use App\Apps\Friendlink\Models\FriendLink;
use App\Apps\Friendlink\Models\FriendLinkGroup;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FriendLinkService
{
    /** 检测请求总超时（秒） */
    private const DETECT_TIMEOUT = 8;

    /** 检测请求连接超时（秒） */
    private const DETECT_CONNECT_TIMEOUT = 4;

    /** 检测并发数 */
    private const DETECT_CONCURRENCY = 15;

    /**
     * 前台申请检测总超时（秒）
     *
     * 比后台批量检测更短：该检测在申请人提交表单的同步请求内完成，
     * 超时过长会让申请人以为页面卡死；超时即判定为未通过，由后端拒绝入库。
     */
    private const APPLY_TIMEOUT = 6;

    /**
     * 前台申请检测连接超时（秒）
     */
    private const APPLY_CONNECT_TIMEOUT = 3;

    protected FriendLinkMailService $mailService;

    public function __construct(FriendLinkMailService $mailService)
    {
        $this->mailService = $mailService;
    }

    public function getLinks(array $params): array
    {
        $query = FriendLink::with('group')->orderBy('sort', 'asc')->orderBy('id', 'desc');

        if (!empty($params['keyword'])) {
            $query->where(function ($q) use ($params) {
                $q->where('title', 'like', "%{$params['keyword']}%")
                    ->orWhere('url', 'like', "%{$params['keyword']}%");
            });
        }

        if (!empty($params['group_id'])) {
            $query->where('group_id', $params['group_id']);
        }

        if (isset($params['status']) && $params['status'] !== '') {
            $query->where('status', $params['status']);
        }

        if (!empty($params['apply_status'])) {
            $query->where('apply_status', $params['apply_status']);
        }

        $perPage = $params['per_page'] ?? 15;
        $paginator = $query->paginate($perPage);

        return ApiResponse::paginate($paginator);
    }

    public function getLink(int $id): array
    {
        $link = FriendLink::with('group')->find($id);

        if (!$link) {
            return ApiResponse::error(50006, '链接不存在');
        }

        return ApiResponse::success($link);
    }

    public function storeLink(array $data): array
    {
        $link = FriendLink::create($data);

        return ApiResponse::success($link->load('group'), '创建成功');
    }

    public function updateLink(int $id, array $data): array
    {
        $link = FriendLink::find($id);

        if (!$link) {
            return ApiResponse::error(50006, '链接不存在');
        }

        $updateData = [];
        $fields = ['group_id', 'title', 'url', 'logo', 'description', 'contact_email', 'sort', 'status', 'apply_status', 'apply_note'];
        foreach ($fields as $field) {
            if (array_key_exists($field, $data)) {
                $updateData[$field] = $data[$field];
            }
        }

        $link->update($updateData);

        return ApiResponse::success($link->load('group'), '更新成功');
    }

    public function destroyLink(int $id): array
    {
        $link = FriendLink::find($id);

        if (!$link) {
            return ApiResponse::error(50006, '链接不存在');
        }

        $link->delete();

        return ApiResponse::success(null, '删除成功');
    }

    public function batchDestroyLinks(array $ids): array
    {
        if (empty($ids)) {
            return ApiResponse::error(50007, '请选择要删除的链接');
        }

        $count = FriendLink::whereIn('id', $ids)->delete();

        return ApiResponse::success(null, '成功删除' . $count . '条链接');
    }

    public function reviewLink(int $id, array $data): array
    {
        $link = FriendLink::find($id);

        if (!$link) {
            return ApiResponse::error(50006, '链接不存在');
        }

        if (!in_array($link->apply_status, ['apply', 'rejected'])) {
            return ApiResponse::error(50007, '当前状态不允许审核');
        }

        $action = $data['action'] ?? '';
        if (!in_array($action, ['approve', 'reject'])) {
            return ApiResponse::error(50007, '无效的审核操作');
        }

        if ($action === 'approve') {
            $link->update([
                'apply_status' => 'approved',
                'status' => 1,
                'apply_note' => null,
            ]);
        } else {
            $link->update([
                'apply_status' => 'rejected',
                'apply_note' => $data['apply_note'] ?? '',
            ]);
        }

        // 审核完成后按场景自动发信（开关在「应用设置」中维护）：
        // 通过 → mail_audit_approved；拒绝 → mail_audit_rejected。
        // 未配置联系邮箱、SMTP邮箱不可用、发送失败均不阻断审核结果，仅附带提示。
        $mailResult = $this->sendAuditMail($link, $action);

        $message = $action === 'approve' ? '审核通过' : '已拒绝';
        if ($mailResult !== null) {
            $message .= '，' . $mailResult['message'];
        }

        return ApiResponse::success($link->load('group'), $message);
    }

    /**
     * 审核完成后的自动通知
     *
     * @param string $action approve / reject
     * @return array{success:bool,message:string}|null 未开启或无需发信时返回 null
     */
    protected function sendAuditMail(FriendLink $link, string $action): ?array
    {
        $configKey = $action === 'approve' ? 'mail_audit_approved' : 'mail_audit_rejected';

        if (! function_exists('friendlink_config_bool') || ! friendlink_config_bool($configKey, false)) {
            return null;
        }

        $scene = $action === 'approve' ? 'approved' : 'rejected';

        try {
            return $this->mailService->sendByScene($scene, $link, [
                'reason' => (string) ($link->apply_note ?? ''),
            ]);
        } catch (\Throwable $e) {
            Log::warning('[friendlink][mail] 审核通知发送异常', [
                'link_id' => $link->id,
                'scene' => $scene,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'message' => '通知邮件发送异常：' . $e->getMessage()];
        }
    }

    /**
     * 手动发送链接通知邮件（后台操作列「通知」按钮）
     *
     * @param string $scene  invalid（链接失效）/ approved（审核通过）/ rejected（审核失败）
     * @param string $reason 自定义原因，为空时回退到链接的审核备注
     */
    public function notifyLink(int $id, string $scene, string $reason = ''): array
    {
        $link = FriendLink::find($id);

        if (! $link) {
            return ApiResponse::error(50006, '链接不存在');
        }

        $result = $this->mailService->sendByScene($scene, $link, [
            'reason' => $reason !== '' ? $reason : (string) ($link->apply_note ?? ''),
        ]);

        if (! $result['success']) {
            return ApiResponse::error(50008, $result['message']);
        }

        return ApiResponse::success([
            'record_id' => $result['record_id'],
        ], $result['message']);
    }

    public function incrementClicks(int $id): array
    {
        $link = FriendLink::find($id);

        if (!$link) {
            return ApiResponse::error(50006, '链接不存在');
        }

        $link->incrementClicks();

        return ApiResponse::success(null, '记录成功');
    }

    public function applyLink(array $data): array
    {
        // 配置统一走应用 helper 读取（数据库 config_items 优先），
        // 与后台「应用设置」保存的值保持同一口径
        $enableApply = function_exists('friendlink_config_bool')
            ? friendlink_config_bool('enable_apply', true)
            : config('apps.friendlink.enable_apply', true);

        if (!$enableApply) {
            return ApiResponse::error(50007, '未开启前台申请功能');
        }

        $needReview = function_exists('friendlink_config_bool')
            ? friendlink_config_bool('apply_need_review', true)
            : config('apps.friendlink.apply_need_review', true);

        $defaultStatus = function_exists('friendlink_config')
            ? (int) friendlink_config('default_status', 1)
            : (int) config('apps.friendlink.default_status', 1);

        // 申请检测：开启后先 GET 目标站 HTML，确认其中含本站链接才允许入库。
        // 抓取地址取「显示位置」：申请人声明放在非首页页面时按该页面校验，留空按首页校验
        $detectEnabled = function_exists('friendlink_config_bool')
            ? friendlink_config_bool('apply_detect_link', false)
            : false;

        if ($detectEnabled) {
            $detectUrl = $this->resolveDetectUrl($data['display_url'] ?? null, (string) $data['url']);
            $inspect = $this->inspectUrl($detectUrl);

            if (! $inspect['passed']) {
                return ApiResponse::error(
                    50007,
                    $this->buildDetectRejectMessage($inspect)
                );
            }
        }

        $linkData = [
            'group_id' => $data['group_id'] ?? null,
            'title' => $data['title'],
            'url' => $data['url'],
            'display_url' => $data['display_url'] ?? null,
            'logo' => $data['logo'] ?? null,
            'description' => $data['description'] ?? null,
            'contact_email' => $data['contact_email'] ?? null,
            'sort' => 0,
            'status' => $needReview ? 0 : $defaultStatus,
            'apply_status' => $needReview ? 'apply' : 'approved',
        ];

        $link = FriendLink::create($linkData);

        // 新申请通知：仅「需审核」的申请触发（此时产生待审核记录，站长需登录处理）。
        // 开关、收件邮箱从配置读取；任何失败只记日志，不影响申请提交结果。
        if ($needReview) {
            $this->sendApplyNotifyMail($link);
        }

        return ApiResponse::success($link, $needReview ? '申请已提交，等待审核' : '申请成功');
    }

    /**
     * 新申请通知（发给站长）
     *
     * 触发前置校验全部收敛在此方法：开关是否开启、通知邮箱是否合法。
     * 与发送审核邮件一致的原则——失败不阻断主流程，仅写日志。
     */
    protected function sendApplyNotifyMail(FriendLink $link): void
    {
        if (! function_exists('friendlink_config_bool') || ! friendlink_config_bool('apply_notify_enable', false)) {
            return;
        }

        $notifyEmail = function_exists('friendlink_config')
            ? trim((string) friendlink_config('apply_notify_email', ''))
            : '';

        if ($notifyEmail === '' || ! filter_var($notifyEmail, FILTER_VALIDATE_EMAIL)) {
            Log::warning('[friendlink][notify] 新申请通知未发送：通知邮箱未配置或不合法', [
                'link_id' => $link->id,
                'notify_email' => $notifyEmail,
            ]);

            return;
        }

        try {
            $result = $this->mailService->sendApplyNotify($link, $notifyEmail);
            if (! $result['success']) {
                Log::warning('[friendlink][notify] 新申请通知发送失败', [
                    'link_id' => $link->id,
                    'message' => $result['message'],
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('[friendlink][notify] 新申请通知发送异常', [
                'link_id' => $link->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 组装申请检测未通过的提示文案
     *
     * 面向前台申请人，需要说清「为什么被拒」与「怎么改」，
     * 因此把技术性判定结果翻译成可操作的指引，而不是直接抛出内部错误串。
     *
     * @param array{passed:bool,message:string,main_domain:string} $inspect 检测结果
     */
    protected function buildDetectRejectMessage(array $inspect): string
    {
        $domain = $inspect['main_domain'] ?? '';
        $reason = $inspect['message'] ?? '';

        // 地址格式/协议/内网类问题：检测尚未真正发起，直接给原始原因更准确
        $precheckMessages = [
            '网站地址格式不正确',
            '仅支持 http/https 协议',
            '目标为内网或保留地址，已拒绝检测',
            '未获取到本站主域名，请先在系统配置中设置主域名',
        ];

        if (in_array($reason, $precheckMessages, true)) {
            return '申请检测未通过：' . $reason;
        }

        if (str_contains($reason, '访问失败')) {
            return '申请检测未通过：无法访问您提交的网站，请确认网站可正常打开后重新提交';
        }

        if (str_contains($reason, '访问异常：HTTP')) {
            return '申请检测未通过：您提交的网站返回异常状态（' . $reason . '），请确认网站可正常打开后重新提交';
        }

        return '申请检测未通过：未在您提交的网站页面中找到指向本站'
            . ($domain !== '' ? '（' . $domain . '）' : '')
            . '的链接。请先在贵站添加本站友情链接后再提交申请';
    }

    public function getGroups(array $params = []): array
    {
        $query = FriendLinkGroup::withCount('links')->orderBy('sort', 'asc')->orderBy('id', 'desc');

        if (isset($params['status']) && $params['status'] !== '') {
            $query->where('status', $params['status']);
        }

        $perPage = $params['per_page'] ?? 50;
        $paginator = $query->paginate($perPage);

        return ApiResponse::paginate($paginator);
    }

    public function getAllGroups(): array
    {
        $groups = FriendLinkGroup::where('status', 1)
            ->orderBy('sort', 'asc')
            ->orderBy('id', 'desc')
            ->get();

        return ApiResponse::success($groups);
    }

    public function getGroup(int $id): array
    {
        $group = FriendLinkGroup::withCount('links')->find($id);

        if (!$group) {
            return ApiResponse::error(50006, '分组不存在');
        }

        return ApiResponse::success($group);
    }

    public function storeGroup(array $data): array
    {
        if (FriendLinkGroup::where('code', $data['code'])->exists()) {
            return ApiResponse::error(50005, '分组编码已存在');
        }

        $group = FriendLinkGroup::create($data);

        return ApiResponse::success($group, '创建成功');
    }

    public function updateGroup(int $id, array $data): array
    {
        $group = FriendLinkGroup::find($id);

        if (!$group) {
            return ApiResponse::error(50006, '分组不存在');
        }

        $updateData = [];
        $fields = ['name', 'code', 'sort', 'status'];
        foreach ($fields as $field) {
            if (array_key_exists($field, $data)) {
                $updateData[$field] = $data[$field];
            }
        }

        if (isset($updateData['code']) && $updateData['code'] !== $group->code) {
            if (FriendLinkGroup::where('code', $updateData['code'])->exists()) {
                return ApiResponse::error(50005, '分组编码已存在');
            }
        }

        $group->update($updateData);

        return ApiResponse::success($group, '更新成功');
    }

    public function destroyGroup(int $id): array
    {
        $group = FriendLinkGroup::find($id);

        if (!$group) {
            return ApiResponse::error(50006, '分组不存在');
        }

        if (FriendLink::where('group_id', $id)->exists()) {
            return ApiResponse::error(50007, '该分组下存在链接，不可删除');
        }

        $group->delete();

        return ApiResponse::success(null, '删除成功');
    }

    /**
     * 批量检测友情链接页面是否回链本站主域名
     *
     * @param array<int, int> $ids 链接ID集合，为空时检测全部链接
     * @return array 统一响应结构，data 含本站主域名、检测汇总与异常明细
     */
    public function detectLinks(array $ids = []): array
    {
        $mainHost = $this->resolveMainHost();

        if ($mainHost === null) {
            return ApiResponse::error(50007, '未获取到本站主域名，请先在系统配置中设置主域名');
        }

        $query = FriendLink::query()->orderBy('sort', 'asc')->orderBy('id', 'desc');
        if (!empty($ids)) {
            $query->whereIn('id', $ids);
        }
        $links = $query->get(['id', 'title', 'url', 'display_url']);

        if ($links->isEmpty()) {
            return ApiResponse::error(50007, '没有可检测的链接');
        }

        // 先校验地址合法性，非法地址不发起请求，直接记入异常。
        // 抓取地址取「显示位置」：填了展示页面按该页面校验，留空按对方首页校验
        $errors = [];
        $targets = [];
        foreach ($links as $link) {
            $detectUrl = $this->resolveDetectUrl($link->display_url, (string) $link->url);
            $error = $this->validateTargetUrl($detectUrl);
            if ($error !== '') {
                $errors[$link->id] = $error;
                continue;
            }
            $targets[$link->id] = $detectUrl;
        }

        $responses = $this->requestPages($targets);

        $items = [];
        foreach ($links as $link) {
            $item = $this->buildDetectItem(
                $link,
                $errors[$link->id] ?? null,
                $responses[$link->id] ?? null,
                $mainHost
            );
            if (!$item['passed']) {
                $items[] = $item;
            }
        }

        $total = $links->count();
        $failed = count($items);

        return ApiResponse::success([
            'main_domain' => $mainHost,
            'total' => $total,
            'passed' => $total - $failed,
            'failed' => $failed,
            'items' => $items,
        ], $failed > 0 ? '检测完成，存在未回链本站的链接' : '检测完成，全部链接均已回链本站');
    }

    /**
     * 解析回链检测的抓取地址
     *
     * 「显示位置」填了完整页面地址则按该页面检测；留空表示展示在对方首页，
     * 取链接地址的 scheme://host 作为首页地址（去掉路径，避免误抓栏目页）。
     */
    private function resolveDetectUrl(?string $displayUrl, string $url): string
    {
        $displayUrl = trim((string) $displayUrl);

        if ($displayUrl !== '') {
            return $displayUrl;
        }

        $parts = parse_url($url);

        if (!empty($parts['scheme']) && !empty($parts['host'])) {
            return $parts['scheme'] . '://' . $parts['host'];
        }

        return $url;
    }

    /**
     * 解析本站主域名（优先后台"主域名"配置，回退 APP_URL）
     *
     * @return string|null 去除 www 前缀的纯 host，无法解析时返回 null
     */
    private function resolveMainHost(): ?string
    {
        $configured = null;
        try {
            $configured = DB::table('config_items')
                ->where('code', 'main_domain')
                ->where('status', 1)
                ->value('value');
        } catch (\Throwable) {
            $configured = null;
        }

        $host = $this->normalizeHost($configured) ?? $this->normalizeHost((string) config('app.url'));

        return $host === null ? null : $this->stripWww($host);
    }

    /**
     * 将域名配置规范化为纯 host（兼容误填协议、路径的情况）
     */
    private function normalizeHost(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $host = parse_url(str_contains($value, '://') ? $value : 'http://' . $value, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $host : null;
    }

    /**
     * 去除 www 前缀并转小写，统一比对口径
     */
    private function stripWww(string $host): string
    {
        return strtolower(preg_replace('/^www\./i', '', $host));
    }

    /**
     * 校验目标地址是否允许抓取（仅 http/https，拒绝内网与保留地址）
     *
     * @return string 空字符串表示合法，否则为异常原因
     */
    private function validateTargetUrl(string $url): string
    {
        $parts = parse_url(trim($url));

        if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
            return '网站地址格式不正确';
        }

        if (!in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return '仅支持 http/https 协议';
        }

        if ($this->isBlockedHost($parts['host'])) {
            return '目标为内网或保留地址，已拒绝检测';
        }

        return '';
    }

    /**
     * 判断主机是否指向内网或保留地址（防 SSRF）
     */
    private function isBlockedHost(string $host): bool
    {
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);

        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return true;
            }
        }

        return false;
    }

    /**
     * 并发抓取目标页面
     *
     * @param array<int, string> $targets 键为链接ID，值为目标地址
     * @return array<int, mixed> 键为链接ID，值为响应对象或异常对象
     */
    private function requestPages(array $targets, int $timeout = self::DETECT_TIMEOUT, int $connectTimeout = self::DETECT_CONNECT_TIMEOUT): array
    {
        if (empty($targets)) {
            return [];
        }

        return Http::pool(function (Pool $pool) use ($targets, $timeout, $connectTimeout) {
            foreach ($targets as $id => $url) {
                $pool->as((string) $id)
                    ->timeout($timeout)
                    ->connectTimeout($connectTimeout)
                    ->withHeaders([
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 '
                            . '(KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                        'Accept' => 'text/html,application/xhtml+xml',
                    ])
                    ->withOptions(['allow_redirects' => ['max' => 3]])
                    ->get($url);
            }
        }, self::DETECT_CONCURRENCY);
    }

    /**
     * 组装单条链接的检测结果
     */
    private function buildDetectItem(FriendLink $link, ?string $error, mixed $response, string $mainHost): array
    {
        $result = $this->evaluateResponse($error, $response, (string) $link->url, $mainHost);

        return [
            'id' => $link->id,
            'title' => $link->title,
            'url' => $link->url,
            'passed' => $result['passed'],
            'message' => $result['message'],
        ];
    }

    /**
     * 根据抓取结果判定是否已回链本站
     *
     * 批量检测（后台「检测」按钮）与单条检测（前台申请提交前校验）共用此判定，
     * 保证两处口径一致：只有页面 HTML 的超链接中确实出现本站主域名才算通过。
     *
     * @param string|null $error     地址预校验阶段的错误原因，非空时不发起判定
     * @param mixed       $response  响应对象或请求异常对象
     * @param string      $pageUrl   被检测页面地址（用于解析相对/协议相对链接）
     * @param string      $mainHost  本站主域名（已去 www、小写）
     * @return array{passed:bool,message:string}
     */
    private function evaluateResponse(?string $error, mixed $response, string $pageUrl, string $mainHost): array
    {
        if ($error !== null) {
            return ['passed' => false, 'message' => $error];
        }

        if ($response instanceof \Throwable) {
            return ['passed' => false, 'message' => '访问失败：' . mb_substr($response->getMessage(), 0, 120)];
        }

        if (!$response || !$response->successful()) {
            return ['passed' => false, 'message' => '访问异常：HTTP ' . ($response ? $response->status() : '无响应')];
        }

        if ($this->containsMainHost($response->body(), $pageUrl, $mainHost)) {
            return ['passed' => true, 'message' => '已找到本站链接'];
        }

        return ['passed' => false, 'message' => '未在页面源码中找到本站主域名链接'];
    }

    /**
     * 检测单个地址是否已回链本站（前台申请提交前校验）
     *
     * 复用批量检测的 SSRF 防护与 HTML 链接解析，仅把超时压短：
     * 该检测发生在申请人提交表单的同步请求里，不能让申请人等太久。
     *
     * @return array{passed:bool,message:string,main_domain:string}
     */
    public function inspectUrl(string $url): array
    {
        $mainHost = $this->resolveMainHost();

        if ($mainHost === null) {
            return [
                'passed' => false,
                'message' => '未获取到本站主域名，请先在系统配置中设置主域名',
                'main_domain' => '',
            ];
        }

        $error = $this->validateTargetUrl($url);
        $response = null;

        if ($error === '') {
            $responses = $this->requestPages([0 => $url], self::APPLY_TIMEOUT, self::APPLY_CONNECT_TIMEOUT);
            $response = $responses[0] ?? null;
        }

        $result = $this->evaluateResponse($error !== '' ? $error : null, $response, $url, $mainHost);

        return [
            'passed' => $result['passed'],
            'message' => $result['message'],
            'main_domain' => $mainHost,
        ];
    }

    /**
     * 判断页面 HTML 的超链接中是否包含本站主域名
     */
    private function containsMainHost(string $html, string $pageUrl, string $mainHost): bool
    {
        if ($html === '' || stripos($html, $mainHost) === false) {
            return false;
        }

        if (!preg_match_all('/<a\b[^>]*\bhref\s*=\s*("|\')(.*?)\1/isu', $html, $matches)) {
            return false;
        }

        $pageScheme = parse_url($pageUrl, PHP_URL_SCHEME) ?: 'http';

        foreach ($matches[2] as $href) {
            $host = $this->extractLinkHost(trim($href), $pageScheme);
            if ($host !== null && $this->stripWww($host) === $mainHost) {
                return true;
            }
        }

        return false;
    }

    /**
     * 从 href 中提取 host（兼容协议相对与相对路径写法）
     */
    private function extractLinkHost(string $href, string $pageScheme): ?string
    {
        if ($href === '' || $href[0] === '#') {
            return null;
        }

        if (str_starts_with($href, '//')) {
            $href = $pageScheme . ':' . $href;
        } elseif (!preg_match('#^[a-z][a-z0-9+.-]*:#i', $href)) {
            // 无协议的相对路径链接不会指向外站，直接忽略
            return null;
        }

        $host = parse_url($href, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $host : null;
    }
}
