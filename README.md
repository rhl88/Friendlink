# 友情链接应用文档

> 应用ID：`friendlink` | 文档版本：1.0.8 | 应用版本：1.0.8 | 依赖：PHP ≥ 8.3, CmsPro ≥ 5.0.0

- 友情链接管理应用，支持链接分组、前台申请审核、点击统计、邮件通知。
- 基于 CMSPRO 运行，请先安装 [CMSPRO](https://www.cmspro.cn/help/2)。

## 1. 应用概述

- **后台管理**：链接管理（含 Logo 上传、创建时间、点击量、审核、手动邮件通知）、分组管理、应用设置。
- **前台展示**：系统 `/friendlinks` 页面按分组展示已通过链接，并提交友情链接申请。
- **申请检测**：可开启提交前 GET 抓取对方页面校验是否已回链本站（含 SSRF 防护）。
- **邮件通知**：弱依赖「SMTP邮箱」应用，支持新申请提醒站长、审核通过/拒绝自动发信与手动通知。
- **通知中心**：待审核申请推送消息 + 聚合待办。
- **数据层**：`app_friendlink_*` 前缀隔离，2 张数据表（links / groups）+ 2 个模型。
- **配置系统**：`friendlink_config()` 数据库优先读取，后台独立设置页维护。
- **权限系统**：5 项权限声明。

## 2. 目录结构

```
Friendlink/
├── Config/friendlink.php          # 默认配置值
├── Controllers/
│   ├── FriendLinkController.php   # 链接/分组的后台页面与 API
│   └── SettingController.php      # 应用设置页与设置 API
├── Migrations/                    # 应用表迁移（app_friendlink_ 前缀）
├── Models/                        # FriendLink / FriendLinkGroup
├── Routes/web.php                 # 路由定义（前缀 /admin/friendlink）
├── Services/
│   ├── FriendLinkService.php      # 链接业务逻辑
│   └── FriendLinkMailService.php  # 邮件通知
├── Tests/
│   ├── Feature/                   # Laravel 功能测试
│   └── Frontend/                  # 设置页 switch 取值回归测试（Node）
├── Views/
│   ├── links/index.blade.php      # 链接管理页
│   ├── groups/index.blade.php     # 分组管理页
│   └── settings/index.blade.php   # 应用设置页
├── doc/                           # 应用文档
├── helpers.php                    # 应用级配置读取函数
├── Hooks.php                      # 通知中心待办钩子
├── Install.php                    # 安装/卸载/升级逻辑
├── ServiceProvider.php            # 服务提供者
└── manifest.json                  # 应用元数据唯一声明源
```

## 3. 应用文档

| 文档 | 说明 |
|------|------|
| [CmsPro-友情链接-特性清单.md](doc/CmsPro-友情链接-特性清单.md) | 应用特性与对应实现位置 |
| [CmsPro-友情链接-使用指南.md](doc/CmsPro-友情链接-使用指南.md) | 安装、配置、功能验证与常见问题 |
| [CmsPro-友情链接应用扩展指南.md](doc/CmsPro-友情链接应用扩展指南.md) | 配置项、服务调用、钩子点等扩展接口说明 |
