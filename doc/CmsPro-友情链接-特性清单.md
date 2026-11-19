# CmsPro-友情链接-特性清单

> 版本：1.0.8 | 更新日期：2026-11-19
> 应用版本：1.0.8 | 应用 ID：friendlink

---

## 一、应用体系架构

友情链接（Friendlink）应用提供友情链接管理能力，支持链接分组、前台申请审核、点击统计、邮件通知。

| 特性 | 说明 | 实现位置 |
|------|------|----------|
| 目录结构 | 标准应用目录（Controllers/Models/Services/Routes/Migrations/Views/Config） | `app/Apps/Friendlink/` |
| 命名空间 | `App\Apps\Friendlink\` | 各 PHP 文件头部 |
| 数据库隔离 | 数据表统一前缀 `app_friendlink_` | `Migrations/` |
| 服务提供者 | 注册路由、视图、配置，加载应用 helper | `ServiceProvider.php` |
| 安装卸载 | 自动执行/回滚迁移、种子分组、升级补建邮件模板 | `Install.php` |
| 配置系统 | 友情链接设置（9 个配置项，后台独立设置页维护，含申请通知） | `manifest.json` 的 `config_groups` |
| 权限系统 | 5 项权限声明 | `manifest.json` 的 `permissions` |
| 菜单系统 | 后台「友情链接」菜单（3 个子菜单） | `manifest.json` 的 `menus` |
| 视图 | 3 个 Blade 页面 | `Views/` |
| 路由 | 后台管理路由（前缀 `/admin/friendlink`） | `Routes/web.php` |
| 数据层 | 2 个模型 + 2 张数据表 | `Models/` + `Migrations/` |
| 服务层 | 2 个服务类（链接业务 + 邮件通知） | `Services/` |
| 扩展接口 | 通知中心待办钩子 + 应用级配置函数 | `Hooks.php` + `helpers.php` |

---

## 二、三终端全覆盖

本应用为纯后台管理应用，仅覆盖**后台终端**，不涉及用户端与前端（API）终端。

| 终端 | 覆盖情况 | 说明 |
|------|----------|------|
| 后台 | ✅ | 链接管理、分组管理两个页面 |
| 用户端 | ❌ | 不涉及（前台申请功能由系统 `/friendlinks` 页面承载） |
| 前端（API） | ❌ | 不涉及（后台 API 仅服务于后台页面） |

---

## 三、路由系统

路由定义于 `Routes/web.php`，由 `ServiceProvider.php::registerRoutes()` 注册，前缀为 `/admin/friendlink`，中间件为 `['web', 'auth:admin']`。

### 视图路由

| 方法 | 路径 | 控制器方法 | 说明 |
|------|------|-----------|------|
| GET | `/links` | FriendLinkController::linkIndex | 链接管理页 |
| GET | `/groups` | FriendLinkController::groupIndex | 分组管理页 |
| GET | `/settings` | SettingController::index | 应用设置页 |

### 链接 API（前缀 `/api`）

| 方法 | 路径 | 控制器方法 | 说明 |
|------|------|-----------|------|
| GET | `/links` | linkList | 链接列表 |
| GET | `/links/{id}` | linkShow | 链接详情 |
| POST | `/links` | linkStore | 创建链接 |
| POST | `/links/detect` | linkDetect | 批量检测链接页面是否回链本站主域名（不传 `ids` 则检测全部） |
| POST | `/links/logo` | linkLogoUpload | 上传 Logo（图片含 SVG，存 `public/uploads/friendlink/logo/`） |
| PUT | `/links/{id}` | linkUpdate | 更新链接 |
| DELETE | `/links/batch` | linkBatchDestroy | 批量删除链接 |
| DELETE | `/links/{id}` | linkDestroy | 删除链接 |
| PUT | `/links/{id}/review` | linkReview | 审核链接申请 |
| POST | `/links/{id}/notify` | linkNotify | 手动发送通知邮件（invalid/approved/rejected） |
| POST | `/links/{id}/click` | linkClick | 记录点击量 |
| POST | `/links/apply` | linkApply | 前台申请链接（集成方应通过 `FriendLinkService::applyLink()` 服务层调用，不直接暴露 HTTP 端点） |

### 设置 API（前缀 `/api`）

| 方法 | 路径 | 控制器方法 | 说明 |
|------|------|-----------|------|
| GET | `/settings` | SettingController::getSettings | 读取配置（含 smtpmail 可用性探测） |
| PUT | `/settings` | SettingController::update | 保存配置（白名单 + switch 归一化） |
| POST | `/settings/templates/rebuild` | SettingController::rebuildTemplates | 补齐缺失的邮件模板 |

### 分组 API（前缀 `/api`）

| 方法 | 路径 | 控制器方法 | 说明 |
|------|------|-----------|------|
| GET | `/groups` | groupList | 分组列表 |
| GET | `/groups/all` | groupAll | 所有启用分组 |
| GET | `/groups/{id}` | groupShow | 分组详情 |
| POST | `/groups` | groupStore | 创建分组 |
| PUT | `/groups/{id}` | groupUpdate | 更新分组 |
| DELETE | `/groups/{id}` | groupDestroy | 删除分组 |

---

## 四、数据层

### 4.1 模型

| 模型 | 命名空间 | 数据表 | 说明 |
|------|----------|--------|------|
| `FriendLink` | `App\Apps\Friendlink\Models\FriendLink` | `app_friendlink_links` | 友情链接 |
| `FriendLinkGroup` | `App\Apps\Friendlink\Models\FriendLinkGroup` | `app_friendlink_groups` | 友情链接分组 |

### 4.2 数据表

#### `app_friendlink_groups`（分组表）

| 字段 | 类型 | 说明 |
|------|------|------|
| id | bigint | 主键ID |
| name | varchar(50) | 分组名称 |
| code | varchar(50) | 分组编码（唯一索引） |
| sort | int | 排序值 |
| status | tinyint | 状态：0-禁用 1-启用 |
| create_time | timestamp | 创建时间 |
| update_time | timestamp | 更新时间 |

#### `app_friendlink_links`（链接表）

| 字段 | 类型 | 说明 |
|------|------|------|
| id | bigint | 主键ID |
| group_id | bigint | 分组ID（可为空） |
| title | varchar(100) | 链接标题 |
| url | varchar(500) | 链接地址 |
| display_url | varchar(500) | 显示位置：对方展示本站链接的页面地址，空=对方首页；回链检测按该页面抓取 |
| logo | varchar(500) | Logo 图片 URL |
| description | varchar(255) | 链接描述 |
| contact_email | varchar(100) | 联系邮箱 |
| sort | int | 排序值 |
| clicks | int | 点击量统计 |
| status | tinyint | 状态：0-禁用 1-启用 |
| apply_status | varchar(20) | 申请状态：none/apply/approved/rejected |
| apply_note | varchar(255) | 申请备注/拒绝原因 |
| create_time | timestamp | 创建时间 |
| update_time | timestamp | 更新时间 |

### 4.3 日期格式

模型通过 `$casts` 统一输出 `Y-m-d H:i:s` 格式，符合 CmsPro 日期规范。`create_time` 即列表「创建时间」列的数据来源——后台添加与前台申请共用该字段。

---

## 五、钩子系统

本应用注册 1 个通知中心待办钩子，归属 `friendlink`：

| 钩子 | 类型 | 条目 key | 说明 |
|------|------|----------|------|
| `admin.notifications.todos` | Filter | `friendlink.apply.pending` | 实时统计 `apply_status=apply` 的链接数量，跳转 `/admin/friendlink/links`，权限码 `friendlink.manage` |

> 历史问题修正：早期版本此处误写 `apply_status='pending'`，而前台申请实际写入 `'apply'`，导致待办计数恒为 0。现统一使用 `FriendLink::APPLY_PENDING` 常量。

**推送型通知**（非钩子实现，由模型事件产生）：`FriendLink::booted()` 监听 `created`，当新建记录的 `apply_status` 为待审核时调用 `NotificationService::push()` 推送一条 `warning` 级消息。

---

## 六、配置系统

### 6.1 配置来源

- **代码默认值**：`Config/friendlink.php`（config key：`apps.friendlink`）
- **后台配置项**：`manifest.json` 的 `config_groups`，安装后写入系统配置表（code 前缀 `app_friendlink_`）
- **读取入口**：`helpers.php` 的 `friendlink_config()` / `friendlink_config_bool()`，数据库优先、配置文件兜底；后台设置保存后调用 `friendlink_forget_config_cache()` 清缓存

### 6.2 配置项

| 配置项 code | 说明 | 类型 | 默认值 | 取值范围 |
|-------------|------|------|--------|----------|
| `app_friendlink_enable_apply` | 开启前台申请 | switch | `1` | 0/1 |
| `app_friendlink_apply_need_review` | 申请需审核 | switch | `1` | 0/1 |
| `app_friendlink_apply_detect_link` | 申请检测本站链接 | switch | `0` | 0/1 |
| `app_friendlink_default_status` | 新链接默认状态 | select | `1` | 0/1 |
| `app_friendlink_apply_notify_enable` | 申请通知（新申请提醒站长） | switch | `0` | 0/1，仅待审核申请触发 |
| `app_friendlink_apply_notify_email` | 通知邮箱 | text | 空 | 最长 100 字符，留空/非法则不发送 |
| `app_friendlink_site_name` | 站点名称 | text | 空 | 最长 100 字符，空则回退系统应用名 |
| `app_friendlink_mail_audit_approved` | 审核通过发送邮件 | switch | `0` | 0/1 |
| `app_friendlink_mail_audit_rejected` | 审核拒绝发送邮件 | switch | `0` | 0/1 |

---

## 七、邮件通知（可选依赖 SMTP邮箱）

邮件能力全部落在 `Services/FriendLinkMailService.php`，通过 `smtpmail_send()` 调用 SMTP邮箱应用发信，**不修改 SMTP邮箱 任何代码**。

### 7.1 模板清单

模板存放于 SMTP邮箱 的模板表，编码由本应用定义，`is_system=1`（禁删）、`category=friendlink`：

| 模板编码 | 名称 | 触发入口 |
|----------|------|----------|
| `friendlink_apply_notify` | 友情链接 · 新申请通知 | 前台提交待审核申请时自动（开关开启），收件人为后台配置的通知邮箱 |
| `friendlink_audit_approved` | 友情链接 · 审核通过 | 审核通过时自动（开关开启）／操作列「通知」手动 |
| `friendlink_audit_rejected` | 友情链接 · 审核未通过 | 审核拒绝时自动（开关开启）／操作列「通知」手动 |
| `friendlink_link_invalid` | 友情链接 · 链接失效通知 | 操作列「通知」手动 |

- `ensureTemplates()` 幂等创建：已存在一律跳过，不覆盖用户在 SMTP邮箱 中编辑的内容。
- 创建时机：开启任一邮件开关时、应用升级时、手动发送前兜底。
- 用户可在「SMTP邮箱 → 邮件模板」可视化编辑主题与正文。

### 7.2 模板变量

| 变量 | 说明 |
|------|------|
| `site_name` | 站点名称（取 `friendlink_config('site_name')`，空则回退 `config('app.name')`） |
| `link_title` | 网站名称 |
| `link_url` | 网站地址 |
| `link_logo` | Logo URL |
| `link_description` | 网站描述 |
| `apply_note` | 审核备注 |
| `reason` | 失败/失效原因（手动通知的「补充说明」优先，空则回退审核备注） |
| `contact_email` | 收件邮箱 |
| `year` / `date` / `datetime` | 内置变量，由 TemplateRenderer 自动注入 |

### 7.3 容错策略

- SMTP邮箱 未安装/未启用：`smtpmailAvailable()` 返回 false，发送直接返回失败原因，**不抛异常**。
- 审核流程中的自动发信失败：仅写日志，审核结果照常返回，提示信息附带发信结果。
- 模板被误删：发送前自动补建。
- 收件邮箱缺失或格式非法：前置拦截，返回明确文案。

---

## 八、权限系统

`manifest.json` 声明 5 项权限：

| 权限 code | 名称 |
|-----------|------|
| `friendlink.manage` | 链接管理 |
| `friendlink.link.create` | 创建链接 |
| `friendlink.link.edit` | 编辑链接 |
| `friendlink.link.delete` | 删除链接 |
| `friendlink.group.manage` | 分组管理 |

---

## 九、安装卸载升级

`Install.php` 提供 `install()`、`uninstall()`、`upgrade()`：

- **install()**：执行 `Migrations/` 目录下所有未执行的迁移，创建 2 张数据表，并写入默认分组（默认分组、合作伙伴、推荐站点）。安装阶段**不**创建邮件模板（SMTP邮箱 可能尚未安装）。
- **uninstall()**：按逆序回滚所有迁移，删除数据表；SMTP邮箱 中已创建的 `friendlink_*` 模板保留不删。
- **upgrade()**：执行未执行的迁移，并调用 `ensureMailTemplates()` 补齐邮件模板。

---

## 十、视图规范

`Views/` 目录下 3 个 Blade 页面，通过 `ServiceProvider::loadViews()` 以命名空间 `friendlink` 加载：

| 视图 | 说明 |
|------|------|
| `links/index.blade.php` | 链接管理页（Logo 上传、创建时间列、通知按钮） |
| `groups/index.blade.php` | 分组管理页 |
| `settings/index.blade.php` | 应用设置页（基础设置 / 邮件通知两个 Tab） |

---

## 十一、菜单系统

`manifest.json` 的 `menus` 声明后台「友情链接」菜单（order: 88），含 3 个子菜单：

| 子菜单 | 路径 | order |
|--------|------|-------|
| 链接管理 | `/admin/friendlink/links` | 1 |
| 分组管理 | `/admin/friendlink/groups` | 2 |
| 应用设置 | `/admin/friendlink/settings` | 3 |

---

## 十二、版本历史

| 版本 | 日期 | 变更内容 |
|------|------|----------|
| 1.0.8 | 2026-11-19 | 新增「申请通知」配置项（开关+通知邮箱）与 `friendlink_apply_notify` 模板：前台待审核申请提交时发邮件提醒站长，收件人为配置邮箱；新增对应前后端回归测试 |
| 1.0.7 | 2026-11-19 | 修复设置页 switch 开关保存不生效：回填跳过 switch 字段的 `.val()`（避免污染 checkbox value），保存改读 `checked` 归一化；新增前端取值回归测试与后端 switch 归一化/回读测试 |
| 1.0.6 | 2026-11-10 | 新增「显示位置」（`display_url`）：后台新增/编辑表单支持填写对方展示本站链接的页面地址，前台申请表单新增显示位置选择（首页可选、其他页面必填地址）；申请检测与批量检测按显示位置抓取校验，留空按对方首页 |
| 1.0.5 | 2026-11-10 | 后台新增「应用设置」独立菜单与设置页（7 个配置项）；Logo 由文本框改为上传控件并支持 SVG（含脚本校验）；列表新增「创建时间」列；修复待审核待办状态值错误（pending→apply）并新增推送型站内通知；操作列新增「通知」按钮，支持链接失效/审核通过/审核失败三种手动邮件通知；接入 SMTP邮箱 模板体系（3 个模板自动创建）；设置新增「申请检测本站链接」开关，开启后前台提交申请先 GET 目标站页面校验是否已回链本站（复用批量检测的 SSRF 防护，检测不通过或抓取失败均拒绝入库） |
| 1.0.4 | 2026-10-28 | 链接管理新增「检测」功能：工具栏「检测」按钮批量并发抓取友情链接页面源码，校验是否包含本站主域名链接，未回链的链接以异常明细弹层展示；仅检测不落库，附 SSRF 防护（限 http/https、拒绝内网与保留地址） |
| 1.0.3 | 2026-08-31 | 论坛前台集成方案调整：子域名部署下应用全局路由会被绑定域名 catch-all 兜底路由拦截（404），故不再暴露公开 HTTP 申请端点，改为论坛应用自身端点 `POST /api/forum/friendlink/apply` 内部调用 `FriendLinkService::applyLink()`，`ServiceProvider` 撤销公开路由注册 |
| 1.0.2 | 2026-08-13 | 前台展示页与申请入口完善 |
| 1.1 | 2026-05-30 | 新增前台申请功能、UI 美化、独立展示页面 |
| 1.0 | 2026-05-30 | 初始版本 |
