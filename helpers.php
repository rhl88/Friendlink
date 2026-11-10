<?php

/**
 * 友情链接 · 应用级辅助函数
 *
 * 由 ServiceProvider::register() 通过 require_once 加载（composer.json 只自动加载
 * 框架级 app/helpers.php）。所有函数用 function_exists 包裹并带 friendlink_ 前缀，
 * 保证重复加载幂等、不与其他应用冲突。
 *
 * 背景：早期版本直接读 config('apps.friendlink.*')，只能拿到 Config/friendlink.php 的
 * 静态默认值，后台保存的配置项（config_items 表）不生效；本文件统一读取口径为
 * 「数据库 config_items 优先，回退配置文件」。
 */

use App\Models\ConfigItem;
use Illuminate\Support\Facades\Cache;

if (! function_exists('friendlink_config')) {
    /**
     * 读取本应用配置值（优先数据库 config_items，回退 Config/friendlink.php）
     *
     * 配置项 code 规则：app_ + app_id + _ + name，即 app_friendlink_<key>。
     *
     * @param string $key     配置键名（不含前缀），如 mail_audit_approved
     * @param mixed  $default 兜底默认值
     * @return mixed 配置值
     */
    function friendlink_config(string $key, mixed $default = null): mixed
    {
        return Cache::remember('friendlink:config:' . $key, 3600, function () use ($key, $default) {
            try {
                $value = ConfigItem::where('code', 'app_friendlink_' . $key)->value('value');
                if ($value !== null && $value !== '') {
                    return $value;
                }
            } catch (\Throwable $e) {
                // 数据库不可用（安装前、迁移中）时静默降级到配置文件
            }

            return config('apps.friendlink.' . $key, $default);
        });
    }
}

if (! function_exists('friendlink_forget_config_cache')) {
    /**
     * 清除本应用配置缓存（后台设置保存后调用，确保立即生效）
     *
     * @param array<int,string> $keys 需要清理的配置键名列表（不含前缀）
     */
    function friendlink_forget_config_cache(array $keys): void
    {
        foreach ($keys as $key) {
            Cache::forget('friendlink:config:' . $key);
        }
    }
}

if (! function_exists('friendlink_config_bool')) {
    /**
     * 将配置值统一归一化为布尔值（兼容 '1' / '0' / true / false / 'on'）
     *
     * @param string $key     配置键名（不含前缀）
     * @param bool   $default 兜底默认值
     */
    function friendlink_config_bool(string $key, bool $default = false): bool
    {
        $value = friendlink_config($key, $default ? '1' : '0');

        return in_array($value, ['1', 'on', 'true', true, 1], true);
    }
}