# CmsPro-友情链接-使用指南

> 版本：1.0.3 | 更新日期：2026-11-10
> 应用版本：1.0.3 | 应用 ID：friendlink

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
3. 确认后台「友情链接」菜单已出现，且 3 个子菜单（链接管理、分组管理、应用设置）均可访问。

### 2.2 邮件功能前置条件

友情链接的邮件通知依赖「SMTP邮箱」应用（`cmspro.smtpmail`），**属可选依赖**：

1. 在「应用市场」安装并启用「SMTP邮箱」。
2. 在「SMTP邮箱 → 发信账号」中至少配置一个启用状态账号，并设置默认账号。
3. 回到「友情链接 → 应用设置 → 邮件通知」，开启所需的发信开关。

未安装 SMTP邮箱 时，友情链接的其余功能不受影响，仅邮件通知无法发出（设置页顶部会给出提示）。

### 2.3 升级与卸载

- **升级**：在应用管理执行升级，触发 `Install@upgrade` 执行迁移，并补齐友情链接邮件模板。
- **卸载**：后台卸载应用触发 `Install@uninstall`，回滚迁移并删除数据表。卸载前请确认不再需要历史数据。
  - 已创建到 SMTP邮箱 的 `friendlink_*` 模板不会随卸载删除，如需清理请在「SMTP邮箱 → 邮件模板」中手动删除。

---

## 三、功能验证

### 3.1 后台验证

| 菜单 | 路径 | 验证要点 |
|------|------|----------|
| 链接管理 | `/admin/friendlink/links` | 新增链接（标题、URL、分组、Logo 上传、描述、联系邮箱），审核申请，记录点击量，查看创建时间，手动发送通知邮件 |
| 分组管理 | `/admin/friendlink/groups` | 新增/编辑/删除分组（编码唯一，删除前需确保分组下无链接） |
| 应用设置 | `/admin/friendlink/settings` | 前台申请开关、审核开关、默认状态、站点名称、审核通过/拒绝自动发信开关、邮件模板重建 |

#### Logo 上传

新增/编辑链接弹层中的 Logo 由原单行文本框改为上传控件：

- 支持 `jpg / jpeg / png / gif / bmp / webp / svg`，单文件不超过 2MB。
- 上传后即时预览，可点击「移除」清空。
- SVG 会做内容安全校验：不含 `<svg>` 结构或内含 `<script>`、事件属性（`onclick` 等）、`javascript:` 协议的文件一律拒绝，防止存储型 XSS。
- 文件存放于 `public/uploads/friendlink/logo/{Y/m/d}/`，数据库 `logo` 字段存相对 URL（`/uploads/...`）。

#### 创建时间列

列表新增「创建时间」列，取值来自数据表的 `create_time`：

- 后台「添加链接」创建记录 → 该时间为后台添加时间；
- 前台提交申请创建记录 → 该时间为申请提交时间。

两者共用同一字段，便于按时间复核申请来源与处理时效。

#### 操作列「通知」按钮

每条链接的操作列新增「通知」按钮，用于手动发送邮件通知（收件人取自该链接的「联系邮箱」）：

| 通知类型 | 使用模板编码 | 说明 |
|----------|--------------|------|
| 链接失效 | `friendlink_link_invalid` | 告知对方链接已失效或已移除本站链接 |
| 审核通过 | `friendlink_audit_approved` | 告知申请已通过、链接已上线 |
| 审核失败 | `friendlink_audit_rejected` | 告知未通过，正文带「补充说明」作为原因 |

- 「补充说明」会写入模板的 `reason` 变量；留空时回退到该链接的审核备注。
- 链接未填写联系邮箱时，按钮点击即提示无法发送。
- 发送结果（成功 / 失败原因）实时回显；发送记录可在「SMTP邮箱 → 发送日志」中查看。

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
| POST | `/links/{id}/notify` | 手动发送通知邮件（`scene`=invalid/approved/rejected，`reason` 可选） |
| POST | `/links/logo` | 上传 Logo（multipart，字段名 `file`，返回 `data.url`） |
| POST | `/links/{id}/click` | 记录点击量 |
| POST | `/links/apply` | 前台申请链接 |

#### 应用设置 API（前缀 `/admin/friendlink/api`）

| 方法 | 路径 | 说明 |
|------|------|------|
| GET | `/settings` | 读取全部配置项（含 `smtpmail_available` 环境探测结果） |
| PUT | `/settings` | 保存配置（switch 未提交视为关闭） |
| POST | `/settings/templates/rebuild` | 补齐缺失的友情链接邮件模板（不覆盖已编辑内容） |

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
│   ├── FriendLinkController.php  # 链接/分组的后台页面与 API
│   └── SettingController.php     # 应用设置页与设置 API
├── Migrations/                # 数据库迁移（2 张表）
├── Models/                    # FriendLink / FriendLinkGroup
├── Routes/
│   └── web.php                # 路由定义
├── Services/
│   ├── FriendLinkService.php      # 链接业务逻辑
│   └── FriendLinkMailService.php  # 邮件通知（模板创建 + 发送）
├── Views/
│   ├── links/index.blade.php     # 链接管理页
│   ├── groups/index.blade.php    # 分组管理页
│   └── settings/index.blade.php  # 应用设置页
├── doc/                       # 应用文档
├── helpers.php                # 应用级配置读取函数（friendlink_config 等）
├── Hooks.php                  # 通知中心待办钩子
├── Install.php                # 安装/卸载/升级脚本
├── ServiceProvider.php        # 服务提供者
├── icon.svg                   # 应用图标
└── manifest.json              # 应用清单
```

---

## 六、常见问题

**Q1：前台无法申请友情链接？**
- 确认「应用设置 → 基础设置 → 开启前台申请」（`enable_apply`）为开启状态。
- 确认前台 `/friendlinks` 页面可访问。

**Q2：申请后前台看不到链接？**
- 当「申请需审核」（`apply_need_review`）开启时，申请需在后台「链接管理」中审核通过后才在前台展示。
- 确认链接状态为启用（status=1）且申请状态为 approved。

**Q3：删除分组失败？**
- 分组下存在链接时不可删除，需先迁移或删除该分组下的链接。

**Q4：分组编码重复？**
- 分组编码（`code`）必须唯一，重复时返回错误码 50005。

**Q5：链接点击量不增加？**
- 确认调用了 `POST /links/{id}/click` 接口或 `incrementClicks()` 方法。

**Q6：点击「通知」按钮提示未填写联系邮箱？**
- 邮件通知的收件人取自链接的「联系邮箱」字段。请在编辑弹层中补填后再发送。

**Q7：开启发信开关后提示 SMTP邮箱 未启用？**
- 邮件发送依赖「SMTP邮箱」应用。请先在「应用市场」安装并启用该应用，并在其中配置可用的发信账号。
- 配置完成后可在「友情链接 → 应用设置 → 邮件通知」点击「重建友情链接邮件模板」确保模板就绪。

**Q8：邮件模板内容想改怎么办？**
- 三个模板（`friendlink_audit_approved` / `friendlink_audit_rejected` / `friendlink_link_invalid`）都存放在「SMTP邮箱 → 邮件模板」中，可直接在那边编辑主题、正文与变量。
- 友情链接应用只在模板缺失时自动创建，不会覆盖已编辑内容。

**Q9：后台收不到「友链申请待审核」提醒？**
- 该提醒由两部分组成：顶栏铃铛的**推送消息**（前台提交待审核申请时立即产生）与通知中心的**聚合待办**（实时统计待审核数量）。
- 待办条目仅对拥有 `friendlink.manage` 权限码的管理员或超级管理员可见。
- 若待审核数量为 0，聚合待办会自动消失（属正常行为），但历史推送消息仍保留在消息列表中。

---

## 七、通知中心接入

本应用接入后台顶栏「通知中心」的两类通知：**推送型消息**与**聚合型待办**。

| 类型 | 条目 | 触发条件 | 跳转页面 | 权限码 |
|------|------|----------|----------|--------|
| 推送消息 | 收到友情链接申请：{网站名称} | 新建一条申请状态为「待审核」的链接（前台提交申请） | `/admin/friendlink/links` | `friendlink.manage` |
| 聚合待办 | 友链申请待审核 | 存在申请状态为「待审核」（`apply_status=apply`）的友链 | `/admin/friendlink/links` | `friendlink.manage` |

- **推送消息**在申请提交时立即产生，级别为 `warning`，标题带网站名称，内容含网站地址；后台手动新增链接不会推送，编辑保存也不会重复推送。
- **聚合待办**数量实时统计，待审核申请全部处理完成后条目自动消失（归零即隐藏）。
- 两类通知均仅对拥有 `friendlink.manage` 权限码的管理员（或超级管理员）可见。
- 应用被禁用或卸载后，相关待办与消息自动摘除/清理。

---

## 八、版本历史

| 版本 | 日期 | 变更内容 |
|------|------|----------|
| 1.0.3 | 2026-11-10 | 后台新增「应用设置」菜单（独立设置页）；Logo 改为上传控件并支持 SVG；列表新增创建时间列；修复待审核待办状态值恒为 0 的问题并新增站内推送通知；操作列新增「通知」按钮支持链接失效/审核通过/审核失败手动发信。 |
| 1.0.2 | 2026-08-13 | 当前版本 |
| 1.1 | 2026-05-30 | 新增前台申请功能、UI 美化、独立展示页面 |
| 1.0 | 2026-05-30 | 初始版本 |
