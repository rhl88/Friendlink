# CmsPro-友情链接-特性清单

> 版本：1.0.1 | 更新日期：2026-08-31
> 应用版本：1.0.2 | 应用 ID：friendlink

---

## 一、应用体系架构

友情链接（Friendlink）应用提供友情链接管理能力，支持链接分组、前台申请审核、点击统计。

| 特性 | 说明 | 实现位置 |
|------|------|----------|
| 目录结构 | 标准应用目录（Controllers/Models/Services/Routes/Migrations/Views/Config） | `app/Apps/Friendlink/` |
| 命名空间 | `App\Apps\Friendlink\` | 各 PHP 文件头部 |
| 数据库隔离 | 数据表统一前缀 `app_friendlink_` | `Migrations/` |
| 服务提供者 | 注册路由、视图、配置 | `ServiceProvider.php` |
| 安装卸载 | 自动执行/回滚迁移、种子分组 | `Install.php` |
| 配置系统 | 友情链接设置（3 个配置项） | `manifest.json` 的 `config_groups` |
| 权限系统 | 5 项权限声明 | `manifest.json` 的 `permissions` |
| 菜单系统 | 后台「友情链接」菜单（2 个子菜单） | `manifest.json` 的 `menus` |
| 视图 | 2 个 Blade 页面 | `Views/` |
| 路由 | 后台管理路由（前缀 `/admin/friendlink`） | `Routes/web.php` |
| 数据层 | 2 个模型 + 2 张数据表 | `Models/` + `Migrations/` |
| 服务层 | 1 个服务类 | `Services/FriendLinkService.php` |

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

### 链接 API（前缀 `/api`）

| 方法 | 路径 | 控制器方法 | 说明 |
|------|------|-----------|------|
| GET | `/links` | linkList | 链接列表 |
| GET | `/links/{id}` | linkShow | 链接详情 |
| POST | `/links` | linkStore | 创建链接 |
| PUT | `/links/{id}` | linkUpdate | 更新链接 |
| DELETE | `/links/batch` | linkBatchDestroy | 批量删除链接 |
| DELETE | `/links/{id}` | linkDestroy | 删除链接 |
| POST | `/links/{id}/review` | linkReview | 审核链接申请 |
| POST | `/friendlink/api/links/{id}/click` | linkClick | 记录点击量（公开前台接口，无需登录，非 `/api` 前缀） |
| POST | `/friendlink/api/links/apply` | linkApply | 前台申请链接（公开前台接口，无需登录，受 `enable_apply` 开关控制） |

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
| logo | varchar(500) | Logo 图片 URL |
| description | varchar(255) | 链接描述 |
| contact_email | varchar(100) | 联系邮箱 |
| sort | int | 排序值 |
| clicks | int | 点击量统计 |
| status | tinyint | 状态：0-禁用 1-启用 |
| apply_status | varchar(20) | 申请状态：none/pending/approved/rejected |
| apply_note | varchar(255) | 申请备注/拒绝原因 |
| create_time | timestamp | 创建时间 |
| update_time | timestamp | 更新时间 |

### 4.3 日期格式

模型通过 `$casts` 统一输出 `Y-m-d H:i:s` 格式，符合 CmsPro 日期规范。

---

## 五、钩子系统

本应用未注册自定义钩子（Hook）扩展点。扩展能力通过 Service 层方法与模型层暴露（详见扩展指南）。

---

## 六、配置系统

### 6.1 配置来源

- **代码默认值**：`Config/friendlink.php`（config key：`apps.friendlink`）
- **后台配置项**：`manifest.json` 的 `config_groups`，安装后写入系统配置表（code 前缀 `app_friendlink_`）

### 6.2 配置项

| 配置项 code | 说明 | 类型 | 默认值 | 取值范围 |
|-------------|------|------|--------|----------|
| `app_friendlink_enable_apply` | 开启前台申请 | switch | `1` | 0/1 |
| `app_friendlink_apply_need_review` | 申请需审核 | switch | `1` | 0/1 |
| `app_friendlink_default_status` | 新链接默认状态 | select | `1` | 0/1 |

---

## 七、权限系统

`manifest.json` 声明 5 项权限：

| 权限 code | 名称 |
|-----------|------|
| `friendlink.manage` | 链接管理 |
| `friendlink.link.create` | 创建链接 |
| `friendlink.link.edit` | 编辑链接 |
| `friendlink.link.delete` | 删除链接 |
| `friendlink.group.manage` | 分组管理 |

---

## 八、安装卸载升级

`Install.php` 提供 `install()`、`uninstall()`、`upgrade()`：

- **install()**：执行 `Migrations/` 目录下所有未执行的迁移，创建 2 张数据表，并写入默认分组（默认分组、合作伙伴、推荐站点）。
- **uninstall()**：按逆序回滚所有迁移，删除数据表。
- **upgrade()**：重新执行未执行的迁移。

---

## 九、视图规范

`Views/` 目录下 2 个 Blade 页面，通过 `ServiceProvider::loadViews()` 以命名空间 `friendlink` 加载：

| 视图 | 说明 |
|------|------|
| `links/index.blade.php` | 链接管理页 |
| `groups/index.blade.php` | 分组管理页 |

---

## 十、菜单系统

`manifest.json` 的 `menus` 声明后台「友情链接」菜单（order: 88），含 2 个子菜单：

| 子菜单 | 路径 | code | order |
|--------|------|------|-------|
| 链接管理 | `/admin/friendlink/links` | `admin_friendlink_links` | 1 |
| 分组管理 | `/admin/friendlink/groups` | `admin_friendlink_groups` | 2 |

---

## 十一、版本历史

| 版本 | 日期 | 变更内容 |
|------|------|----------|
| 1.0.3 | 2026-08-31 | 链接申请与点击统计调整为公开前台 API（无需管理员登录），路径 `/friendlink/api/links/apply` 与 `/friendlink/api/links/{id}/click`（不挂 admin 前缀，避免后台形态误用）：`ServiceProvider` 新增 `registerPublicApiRoutes()`，公开路由先于后台路由组注册避免同 URI 被 `auth:admin` 组抢先匹配，服务论坛等第三方应用前台集成调用 |
| 1.0.2 | 2026-08-13 | 前台展示页与申请入口完善 |
| 1.1 | 2026-05-30 | 新增前台申请功能、UI 美化、独立展示页面 |
| 1.0 | 2026-05-30 | 初始版本 |
