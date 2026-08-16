# CmsPro 友情链接应用扩展指南

> 版本：1.2 | 更新日期：2026-08-12
> 适用应用：Friendlink v1.0.0+

---

## 一、概述

本文档面向 CmsPro 应用开发者，说明如何在自定义应用中调用 **Friendlink（友情链接）** 应用的 Service 层方法和模型，实现友情链接查询、点击统计、前台申请等功能。

**核心原则**：扩展接口通过 Service 层内部调用或直接使用 Eloquent 模型查询，不暴露 HTTP 端点，防止模拟提交攻击。前台展示场景可直接查询模型获取数据。

---

## 二、Friendlink 应用扩展接口

### 2.1 服务类

```php
use App\Apps\Friendlink\Services\FriendLinkService;
```

### 2.2 公开方法

#### getLinks() — 查询链接列表（分页）

```php
public function getLinks(array $params): array
```

| 参数（$params 键名） | 类型 | 必填 | 说明 |
|------|------|------|------|
| keyword | string | 否 | 搜索关键词（匹配标题或URL） |
| group_id | int | 否 | 分组ID筛选 |
| status | int | 否 | 状态筛选（0-禁用 1-启用） |
| apply_status | string | 否 | 申请状态筛选（pending/approved/rejected） |
| per_page | int | 否 | 每页数量，默认15 |

**返回值**：分页数据集，包含链接信息及关联分组数据。

#### getLink() — 查询单个链接详情

```php
public function getLink(int $id): array
```

| 参数 | 类型 | 说明 |
|------|------|------|
| id | int | 链接ID |

**异常**：链接不存在时返回错误码 50006。

#### storeLink() — 创建链接

```php
public function storeLink(array $data): array
```

| 参数（$data 键名） | 类型 | 必填 | 说明 |
|------|------|------|------|
| group_id | int | 否 | 分组ID |
| title | string | 是 | 链接标题（最大100字符） |
| url | string | 是 | 链接地址（最大500字符） |
| logo | string | 否 | Logo图片URL |
| description | string | 否 | 链接描述（最大255字符） |
| contact_email | string | 否 | 联系邮箱 |
| sort | int | 否 | 排序值，默认0 |
| status | int | 否 | 状态，默认1 |
| apply_status | string | 否 | 申请状态 |
| apply_note | string | 否 | 申请备注 |

#### updateLink() — 更新链接

```php
public function updateLink(int $id, array $data): array
```

参数同 `storeLink()`，仅更新传入的字段。

#### destroyLink() — 删除链接

```php
public function destroyLink(int $id): array
```

#### batchDestroyLinks() — 批量删除链接

```php
public function batchDestroyLinks(array $ids): array
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| ids | array | 是 | 链接ID数组 |

**异常**：`ids` 为空时返回错误码 50007（"请选择要删除的链接"）。

#### reviewLink() — 审核链接申请

```php
public function reviewLink(int $id, array $data): array
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| id | int | 是 | 链接ID |
| data.action | string | 是 | 审核操作：`approve`（通过）/ `reject`（拒绝） |
| data.apply_note | string | 否 | 拒绝原因说明 |

**前置条件**：链接的 `apply_status` 必须为 `apply` 或 `rejected`。

#### incrementClicks() — 记录点击量

```php
public function incrementClicks(int $id): array
```

用于在用户点击友情链接时增加点击计数。

#### applyLink() — 前台申请友情链接

```php
public function applyLink(array $data): array
```

| 参数（$data 键名） | 类型 | 必填 | 说明 |
|------|------|------|------|
| group_id | int | 否 | 分组ID |
| title | string | 是 | 链接标题 |
| url | string | 是 | 链接地址 |
| logo | string | 否 | Logo图片URL |
| description | string | 否 | 链接描述 |
| contact_email | string | 否 | 联系邮箱 |

**行为说明**：
- 根据 `config('apps.friendlink.apply_need_review')` 配置决定是否需要审核
- 如需审核，创建时 `status=0`，`apply_status='apply'`
- 如无需审核，创建时 `status=default_status`，`apply_status='approved'`
- 前置检查 `config('apps.friendlink.enable_apply')` 是否开启前台申请功能

---

### 2.3 分组管理方法

#### getGroups() — 查询分组列表（分页）

```php
public function getGroups(array $params = []): array
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| params.status | int | 否 | 状态筛选 |
| params.per_page | int | 否 | 每页数量，默认50 |

返回数据包含每个分组的链接数量（`links_count`）。

#### getAllGroups() — 获取所有启用的分组

```php
public function getAllGroups(): array
```

返回所有 `status=1` 的分组，按排序和ID倒序排列。适用于下拉选择框等场景。

#### getGroup() — 查询单个分组详情

```php
public function getGroup(int $id): array
```

#### storeGroup() / updateGroup() / destroyGroup() — 分组增删改

```php
public function storeGroup(array $data): array   // 创建分组
public function updateGroup(int $id, array $data): array  // 更新分组
public function destroyGroup(int $id): array     // 删除分组
```

**分组字段**：

| 字段 | 类型 | 必填 | 说明 |
|------|------|------|------|
| name | string | 是 | 分组名称（最大50字符） |
| code | string | 是 | 分组编码（唯一标识，最大50字符） |
| sort | int | 否 | 排序值，默认0 |
| status | int | 否 | 状态，默认1 |

**约束**：`code` 字段必须唯一；删除分组前需确保该分组下无链接。

---

## 三、模型层直接查询（推荐用于前台展示）

对于首页展示、页面底部链接等只读场景，建议直接使用 Eloquent 模型查询，避免 Service 层的包装开销：

### 3.1 FriendLink 模型

```php
use App\Apps\Friendlink\Models\FriendLink;
```

**示例：获取所有已启用的友情链接**

```php
$links = FriendLink::where('status', 1)
    ->orderBy('sort', 'asc')
    ->orderBy('id', 'desc')
    ->get();
```

**示例：按分组获取链接**

```php
$links = FriendLink::with('group')
    ->where('status', 1)
    ->where('group_id', $groupId)
    ->orderBy('sort', 'asc')
    ->get();
```

**示例：记录点击量**

```php
$link = FriendLink::find($id);
if ($link) {
    $link->incrementClicks();
}
```

### 3.2 FriendLinkGroup 模型

```php
use App\Apps\Friendlink\Models\FriendLinkGroup;
```

**示例：获取所有启用的分组及对应链接**

```php
$groups = FriendLinkGroup::with(['links' => function ($query) {
        $query->where('status', 1)
            ->orderBy('sort', 'asc');
    }])
    ->where('status', 1)
    ->orderBy('sort', 'asc')
    ->get();
```

---

## 四、调用示例

### 4.1 在首页显示友情链接（推荐UI - 带标题和更多链接）

```blade
{{-- 友情链接（首页精简版，最多显示10条） --}}
@php
    $friendLinks = [];
    try {
        $friendLinks = \App\Apps\Friendlink\Models\FriendLink::where('status', 1)
            ->orderBy('sort', 'asc')
            ->orderBy('id', 'desc')
            ->take(10)  // 首页只显示前10条
            ->get()
            ->toArray();
    } catch (\Exception $e) {
        $friendLinks = [];
    }
@endphp

@if(count($friendLinks) > 0)
<div class="section" style="background: var(--bg-gray); padding: 30px 0;">
    <div class="section-inner">
        <div class="section-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 class="section-title" style="margin: 0; font-size: 18px;">友情链接</h3>
            <a href="{{ url('/friendlinks') }}" class="more-link" style="color: var(--primary); text-decoration: none; font-size: 14px;">更多 &gt;&gt;</a>
        </div>
        <div class="friend-links" style="display: flex; flex-wrap: wrap; gap: 12px 24px;">
            @foreach($friendLinks as $link)
                <a href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer"
                   class="friend-link-item"
                   style="color: #666; text-decoration: none; font-size: 14px; transition: color 0.3s;"
                   onmouseover="this.style.color='var(--primary)'"
                   onmouseout="this.style.color='#666'">{{ $link['title'] }}</a>
            @endforeach
        </div>
    </div>
</div>
@endif
```

**特点**：
- ✅ 显示"友情链接"标题 + "更多 >>"链接（跳转到独立页面）
- ✅ 限制显示10条链接，避免首页过长
- ✅ Flex布局自动换行，响应式设计
- ✅ Hover效果：鼠标悬停时变色

### 4.2 友情链接独立展示页面（按分组显示）

系统已内置 `/friendlinks` 路由，访问该页面可查看所有友情链接，按分组展示。

**控制器**：`App\Http\Controllers\Home\FriendLinkController`

**视图**：`resources/views/home/friendlinks.blade.php`

**功能特性**：
- 📁 按分组分类显示（如"合作伙伴"、"行业媒体"等）
- 🎨 卡片式布局，展示 Logo、标题、描述
- 🔗 外链图标指示，点击新窗口打开
- 📱 响应式网格布局（自适应列数）
- ⚡ Hover 动画效果（边框高亮、阴影、上浮）
- 🚫 未分组链接单独归类为"其他链接"

**数据查询逻辑**：

```php
// 查询所有启用的分组及对应链接
$groups = FriendLinkGroup::with(['links' => function ($query) {
        $query->where('status', 1)
            ->orderBy('sort', 'asc')
            ->orderBy('id', 'desc');
    }])
    ->where('status', 1)
    ->orderBy('sort', 'asc')
    ->get();

// 查询未归组的链接（group_id 为空或指向不存在/已禁用的分组）
$ungroupedLinks = FriendLink::where('status', 1)
    ->where(function ($query) {
        $query->whereNull('group_id')
            ->orWhereNotIn('group_id', FriendLinkGroup::where('status', 1)->pluck('id')->toArray());
    })
    ->orderBy('sort', 'asc')
    ->get();
```

### 4.3 在页脚简单显示友情链接（文字列表）

```blade
{{-- 友情链接（页脚简化版） --}}
@php
    $footerLinks = [];
    try {
        $footerLinks = \App\Apps\Friendlink\Models\FriendLink::where('status', 1)
            ->orderBy('sort', 'asc')
            ->take(20)  // 页脚显示更多条目
            ->get()
            ->toArray();
    } catch (\Exception $e) {
        $footerLinks = [];
    }
@endphp

@if(count($footerLinks) > 0)
<div class="footer-friendlinks">
    <span style="font-weight: bold; margin-right: 12px;">友情链接：</span>
    @foreach($footerLinks as $link)
        <a href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer"
           style="color: #999; margin-right: 16px; text-decoration: none; font-size: 13px;"
           onmouseover="this.style.color='var(--primary)'"
           onmouseout="this.style.color='#999'">{{ $link['title'] }}</a>
    @endforeach
</div>
@endif
```

### 4.4 在其他应用的 Service 中调用

```php
<?php

namespace App\Apps\MyApp\Services;

use App\Apps\Friendlink\Services\FriendLinkService;

class LinkDisplayService
{
    protected $friendLinkService;

    public function __construct(FriendLinkService $friendLinkService)
    {
        $this->friendLinkService = $friendLinkService;
    }

    public function getApprovedLinks(?int $groupId = null): array
    {
        $params = [
            'status' => 1,
            'apply_status' => 'approved',
            'per_page' => 100,
        ];

        if ($groupId) {
            $params['group_id'] = $groupId;
        }

        return $this->friendLinkService->getLinks($params);
    }

    public function recordClick(int $linkId): void
    {
        try {
            $this->friendLinkService->incrementClicks($linkId);
        } catch (\Exception $e) {
            Log::warning('记录友情链接点击失败', ['link_id' => $linkId, 'error' => $e->getMessage()]);
        }
    }
}
```

### 4.3 通过 app() 容器调用

```php
$friendLinkService = app(\App\Apps\Friendlink\Services\FriendLinkService::class);

$result = $friendLinkService->getAllGroups();
$groups = $result['data'];
```

### 4.4 在其他应用中提交友情链接申请

```php
<?php

namespace App\Apps\MyApp\Services;

use App\Apps\Friendlink\Services\FriendLinkService;

class PartnerService
{
    protected $friendLinkService;

    public function __construct(FriendLinkService $friendLinkService)
    {
        $this->friendLinkService = $friendLinkService;
    }

    public function submitFriendLink(string $title, string $url, ?string $email = null): array
    {
        return $this->friendLinkService->applyLink([
            'title' => $title,
            'url' => $url,
            'contact_email' => $email,
            'description' => '来自 MyApp 应用的友情链接申请',
        ]);
    }
}
```

---

## 五、配置项说明

Friendlink 应用的配置文件位于 `app/Apps/Friendlink/Config/friendlink.php`：

| 配置项 | 类型 | 默认值 | 说明 |
|--------|------|--------|------|
| enable_apply | bool | true | 是否开启前台申请功能 |
| apply_need_review | bool | true | 申请是否需要后台审核 |
| default_status | int | 1 | 无需审核时的默认状态（0-禁用 1-启用） |

**读取配置**：

```php
$enableApply = config('apps.friendlink.enable_apply'); // true/false
$needReview = config('apps.friendlink.apply_need_review'); // true/false
```

---

## 六、注意事项

### 6.1 前置检查

调用扩展接口前，建议先检查 Friendlink 应用是否已安装并启用：

```php
use App\Models\AppModel;

$friendlinkApp = AppModel::where('app_id', 'friendlink')->first();
if (!$friendlinkApp || $friendlinkApp->status !== 1) {
    throw new \RuntimeException('友情链接应用未安装或未启用');
}
```

### 6.2 安全性考虑

- **XSS 防护**：输出链接标题时，Blade 模板会自动转义 `{{ $link->title }}`，无需额外处理
- **链接安全**：外部链接务必添加 `target="_blank"` 和 `rel="noopener noreferrer"` 防止 reverse tabnabbing 攻击
- **URL 校验**：创建链接时应校验 URL 格式合法性，防止 XSS 注入

### 6.3 性能优化

- **缓存策略**：友情链接数据变更频率低，建议对前台展示数据进行缓存：
  
  ```php
  $links = Cache::remember('friendlinks:approved', 3600, function () {
      return FriendLink::where('status', 1)
          ->where('apply_status', 'approved')
          ->orderBy('sort', 'asc')
          ->get();
  });
  ```

- **缓存失效**：在审核通过/拒绝、启用/禁用链接时清除缓存：

  ```php
  Cache::forget('friendlinks:approved');
  ```

- **批量查询**：避免在循环中单条查询，优先使用 `with()` 预加载关联数据

### 6.4 点击统计优化

高并发场景下，`incrementClicks()` 可能成为性能瓶颈，可考虑以下方案：

**方案一：异步队列**

```php
public function incrementClicksAsync(int $linkId): void
{
    RecordFriendLinkClickJob::dispatch($linkId);
}
```

**方案二：Redis 计数器 + 定时同步**

```php
Redis::incr("friendlink:clicks:{$linkId}");
// 定时任务批量同步到数据库
```

### 6.5 错误处理

| 异常类型 | 触发条件 | 处理建议 |
|----------|----------|----------|
| 链接不存在（错误码50006） | ID 无效或已删除 | 提示用户链接不存在，检查 ID 有效性 |
| 当前状态不允许审核（错误码50007） | apply_status 不符合条件 | 检查链接当前状态后再操作 |
| 分组编码已存在（错误码50005） | code 重复 | 提示用户更换编码 |
| 未开启前台申请功能 | enable_apply=false | 提示用户该功能暂未开放 |
| 该分组下存在链接 | 删除非空分组 | 先迁移或删除分组下的链接 |

---

## 七、数据表参考

### Friendlink 应用

| 表名 | 说明 |
|------|------|
| `app_friendlink_groups` | 友情链接分组表 |
| `app_friendlink_links` | 友情链接表 |

### app_friendlink_groups 字段说明

| 字段 | 类型 | 说明 |
|------|------|------|
| id | bigint | 主键ID |
| name | varchar(50) | 分组名称 |
| code | varchar(50) | 分组编码（唯一索引） |
| sort | int | 排序值，越小越靠前 |
| status | tinyint | 状态：0-禁用 1-启用 |
| create_time | timestamp | 创建时间 |
| update_time | timestamp | 更新时间 |

### app_friendlink_links 字段说明

| 字段 | 类型 | 说明 |
|------|------|------|
| id | bigint | 主键ID |
| group_id | bigint | 分组ID（外键，可为空） |
| title | varchar(100) | 链接标题 |
| url | varchar(500) | 链接地址 |
| logo | varchar(500) | Logo图片URL |
| description | varchar(255) | 链接描述 |
| contact_email | varchar(100) | 联系邮箱 |
| sort | int | 排序值，越小越靠前 |
| clicks | int | 点击量统计 |
| status | tinyint | 状态：0-禁用 1-启用 |
| apply_status | varchar(20) | 申请状态：none/pending/approved/rejected |
| apply_note | varchar(255) | 申请备注/拒绝原因 |
| create_time | timestamp | 创建时间 |
| update_time | timestamp | 更新时间 |

**索引**：

| 索引名 | 字段 | 用途 |
|--------|------|------|
| app_friendlink_groups_status_index | status | 按状态筛选分组 |
| app_friendlink_links_group_id_index | group_id | 按分组查询链接 |
| app_friendlink_links_status_index | status | 按状态筛选链接 |
| app_friendlink_links_apply_status_index | apply_status | 按申请状态筛选 |

---

## 八、典型应用场景

### 8.1 首页友情链接展示

适用于企业官网、CMS 系统首页底部的友情链接区域，展示合作伙伴、行业友链等。

### 8.2 页脚统一链接区

全站页脚展示固定的友情链接列表，通常按分组分类显示（如"合作伙伴"、"行业媒体"、"推荐网站"等）。

### 8.3 合作伙伴互换链接

在用户注册/入驻流程中，集成友情链接申请功能，实现自动化的链接交换。

### 8.4 SEO 友链管理

结合 SEO 优化需求，通过后台管理友情链接，控制外链质量，提升搜索引擎排名。

---

## 九、前台申请功能

### 9.1 功能概述

系统内置了**前台友情链接申请功能**，访问者可以在 `/friendlinks` 页面底部提交友情链接申请。

**功能特性**：
- ✅ **表单验证**：必填字段校验、URL格式验证、邮箱格式验证
- ✅ **分类选择**：自动加载所有启用的分组供选择
- ✅ **状态反馈**：成功/失败提示信息
- ✅ **数据回填**：表单提交失败时保留用户输入
- ✅ **安全防护**：CSRF Token 防护、XSS 过滤

### 9.2 访问路径

| 项目 | 值 |
|------|-----|
| 页面地址 | `GET /friendlinks` |
| 提交接口 | `POST /friendlinks/apply` |
| 控制器 | `App\Http\Controllers\Home\FriendLinkController` |
| 视图文件 | `resources/views/home/friendlinks.blade.php` |

### 9.3 申请表单字段

| 字段 | 类型 | 必填 | 说明 |
|------|------|------|------|
| title | text | 是 | 网站标题（最大100字符） |
| url | url | 是 | 网站地址（必须为有效URL） |
| logo | url | 否 | 网站 Logo 图片地址 |
| contact_email | email | 否 | 联系邮箱 |
| group_id | select | 否 | 所属分类（从分组表动态加载） |
| description | textarea | 否 | 网站简介（最大255字符） |

### 9.4 后端处理逻辑

**控制器方法** ：

```php
public function apply(Request $request)
{
    // 1. 表单验证
    $validated = $request->validate([...]);

    // 2. 调用 FriendLinkService 处理业务逻辑
    $friendLinkService = app(FriendLinkService::class);
    $result = $friendLinkService->applyLink($validated);

    // 3. 根据结果重定向或返回错误
    if ($result['code'] === 0) {
        return redirect('/friendlinks')->with('success', '...');
    }
    return back()->withErrors(['error' => '...']);
}
```

**业务规则**（由 FriendLinkService::applyLink() 实现）：

| 配置项 | 行为 |
|--------|------|
| `enable_apply = false` | 返回错误"未开启前台申请功能" |
| `apply_need_review = true` | 创建链接时 `status=0, apply_status='apply'`，需后台审核 |
| `apply_need_review = false` | 创建链接时 `status=1, apply_status='approved'`，直接启用 |

### 9.5 UI 设计特点

**页面布局**：

```
┌─────────────────────────────────────────────────────┐
│              友情链接展示区域（上半部分）              │
│         按分组显示所有已审核通过的链接                 │
└─────────────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────┐
│     渐变背景区域                                     │
│  ┌───────────────────────────────────────────────┐  │
│  │          申请友情链接                          │  │
│  │   欢迎交换友情链接，提交后1-3个工作日审核       │  │
│  └───────────────────────────────────────────────┘  │
│                                                      │
│  ┌───────────────────────────────────────────────┐  │
│  │  [网站标题*]      [网站地址*]                   │  │  ← 两列网格
│  │  [Logo URL]       [联系邮箱]                    │  │
│  │  [所属分类 ▼]                                   │  │
│  │  [网站简介________________]                     │  │  ← 文本域
│  │           [ 提交申请 ]                         │  │  ← 居中按钮
│  └───────────────────────────────────────────────┘  │
└─────────────────────────────────────────────────────┘
```

**交互特性**：
- 🎨 渐变背景区分内容区域和表单区域
- 📝 输入框 Focus 时边框高亮为主题色
- ⚠️ 实时字段级错误提示（红色文字）
- ✅ 成功提示（绿色背景 + 左边框）
- 🔒 CSRF Token 自动防护
- 💾 表单失败时数据回填（`old()` 函数）

### 9.6 自定义配置

如需修改申请功能的默认行为，编辑配置文件：

```php
// app/Apps/Friendlink/Config/friendlink.php
return [
    'enable_apply' => true,        // 是否开启申请功能
    'apply_need_review' => true,   // 是否需要审核
    'default_status' => 1,         // 无需审核时的默认状态
];
```

### 9.7 后台审核流程

当 `apply_need_review = true` 时，管理员需要在后台审核：

1. 登录管理后台 → 应用管理 → 友情链接
2. 查看"待审核"状态的链接列表
3. 点击"审核"按钮：
   - **通过**：设置 `status=1, apply_status='approved'`
   - **拒绝**：设置 `apply_status='rejected'`，填写拒绝原因
4. 审核后链接在前台立即生效或隐藏

---

## 十、版本历史

| 版本 | 日期 | 说明 |
|------|------|------|
| 1.0 | 2026-05-30 | 初始版本，包含完整的扩展接口文档和使用示例 |
| 1.1 | 2026-05-30 | 新增前台申请功能、UI美化、独立展示页面 |
| 1.2 | 2026-08-12 | 文档审查更新：补充 `batchDestroyLinks()` 批量删除接口说明；统一文档头部版本号 |
