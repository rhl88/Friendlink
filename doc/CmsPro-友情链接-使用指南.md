# CmsPro-友情链接-使用指南

> 版本：1.0.0 | 更新日期：2026-09-21
> 应用版本：1.0.2 | 应用 ID：friendlink

---

## 一、环境要求

| 项目 | 要求 |
|------|------|
| CmsPro 版本 | v5.0.0 及以上 |
| PHP 版本 | >= 8.3 |
| 数据库 | MySQL |

---

## 二、安装

### 2.1 安装步骤

1. 通过 CmsPro 后台「应用市场」安装本应用。
2. 安装过程（`Install@install`）执行迁移建表，并写入默认分组（默认分组、合作伙伴、推荐站点）。
3. 确认后台「友情链接」菜单已出现，且 2 个子菜单（链接管理、分组管理）均可访问。

### 2.2 升级与卸载

- **升级**：在应用管理执行升级，触发 `Install@upgrade` 执行迁移。
- **卸载**：后台卸载应用触发 `Install@uninstall`，回滚迁移并删除数据表。卸载前请确认不再需要历史数据。

---

## 三、功能验证

### 3.1 后台验证

| 菜单 | 路径 | 验证要点 |
|------|------|----------|
| 链接管理 | `/admin/friendlink/links` | 新增链接（标题、URL、分组、Logo、描述），审核申请，记录点击量 |
| 分组管理 | `/admin/friendlink/groups` | 新增/编辑/删除分组（编码唯一，删除前需确保分组下无链接） |

### 3.2 用户端/前端验证

- **前台申请**：访问 `/friendlinks` 页面，可查看所有已审核通过的链接（按分组展示），并在页面底部提交友情链接申请。
- **申请审核**：当 `apply_need_review=true` 时，前台提交的申请进入「待审核」状态，需在后台「链接管理」中审核（通过/拒绝）。

### 3.3 API 验证

#### 链接 API（前缀 `/admin/friendlink/api`）

| 方法 | 路径 | 说明 |
|------|------|------|
| GET | `/links` | 链接列表（`keyword`、`group_id`、`status`、`apply_status`、`per_page`） |
| GET | `/links/{id}` | 链接详情 |
| POST | `/links` | 创建链接 |
| PUT | `/links/{id}` | 更新链接 |
| DELETE | `/links/batch` | 批量删除链接 |
| DELETE | `/links/{id}` | 删除链接 |
| PUT | `/links/{id}/review` | 审核链接申请（`action`=approve/reject） |
| POST | `/links/{id}/click` | 记录点击量 |
| POST | `/links/apply` | 前台申请链接 |

#### 分组 API（前缀 `/admin/friendlink/api`）

| 方法 | 路径 | 说明 |
|------|------|------|
| GET | `/groups` | 分组列表 |
| GET | `/groups/all` | 所有启用分组 |
| GET | `/groups/{id}` | 分组详情 |
| POST | `/groups` | 创建分组 |
| PUT | `/groups/{id}` | 更新分组 |
| DELETE | `/groups/{id}` | 删除分组 |

---

## 四、卸载验证

1. 在后台「应用市场」卸载本应用。
2. 确认 `app_friendlink_*` 系列数据表已被删除。
3. 确认后台「友情链接」菜单已消失。
4. 确认前台 `/friendlinks` 页面已不可访问。

---

## 五、目录结构

```
Friendlink/
├── Config/
│   └── friendlink.php         # 配置默认值（config key：apps.friendlink）
├── Controllers/
│   └── FriendLinkController.php  # 控制器
├── Migrations/                # 数据库迁移（2 张表）
├── Models/                    # FriendLink / FriendLinkGroup
├── Routes/
│   └── web.php                # 路由定义
├── Services/
│   └── FriendLinkService.php  # 业务逻辑
├── Views/
│   ├── links/index.blade.php  # 链接管理页
│   └── groups/index.blade.php # 分组管理页
├── doc/                       # 应用文档
├── Install.php                # 安装/卸载/升级脚本
├── ServiceProvider.php        # 服务提供者
├── icon.png                   # 应用图标
└── manifest.json              # 应用清单
```

---

## 六、常见问题

**Q1：前台无法申请友情链接？**
- 确认「开启前台申请」配置（`enable_apply`）为开启状态。
- 确认前台 `/friendlinks` 页面可访问。

**Q2：申请后前台看不到链接？**
- 当「申请需审核」配置（`apply_need_review`）开启时，申请需在后台「链接管理」中审核通过后才在前台展示。
- 确认链接状态为启用（status=1）且申请状态为 approved。

**Q3：删除分组失败？**
- 分组下存在链接时不可删除，需先迁移或删除该分组下的链接。

**Q4：分组编码重复？**
- 分组编码（`code`）必须唯一，重复时返回错误码 50005。

**Q5：链接点击量不增加？**
- 确认调用了 `POST /links/{id}/click` 接口或 `incrementClicks()` 方法。

---

## 七、通知中心接入

本应用已接入后台顶栏「通知中心」的聚合型待办，无需额外配置，安装启用后自动生效。

| 条目 | 触发条件 | 跳转页面 | 权限码 |
|------|----------|----------|--------|
| 友链申请待审核 | 存在申请状态为「待审核」（apply_status=pending）的友链申请 | `/admin/friendlink/links` | `friendlink.manage` |

- 待办数量实时统计，待审核申请全部处理完成后条目自动消失（归零即隐藏）。
- 仅拥有 `friendlink.manage` 权限码的管理员（或超级管理员）可见该条目。
- 应用被禁用或卸载后，该待办条目自动摘除。

---

## 八、版本历史

| 版本 | 日期 | 变更内容 |
|------|------|----------|
| 1.0.2 | 2026-08-13 | 当前版本 |
| 1.1 | 2026-05-30 | 新增前台申请功能、UI 美化、独立展示页面 |
| 1.0 | 2026-05-30 | 初始版本 |
