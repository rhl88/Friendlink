<?php

namespace App\Apps\Friendlink;

use App\Apps\Friendlink\Models\FriendLink;
use App\Services\HookManager;

class Hooks
{
    /**
     * 应用 ID（钩子归属标记，应用禁用/卸载时框架据此批量摘除）
     */
    public const APP_ID = 'friendlink';

    public function register(HookManager $hooks): void
    {
        // 通知中心：友情链接申请待审核待办
        //
        // 状态值必须用 FriendLink::APPLY_PENDING（= apply）：
        // 前台申请写入的是 'apply'，历史上此处误写成 'pending'，
        // 导致待办计数恒为 0、条目永不出现。
        $hooks->registerFilter('admin.notifications.todos', function ($todos) {
            $todos[] = [
                'key'   => self::APP_ID . '.apply.pending',
                'title' => '友链申请待审核',
                'count' => FriendLink::where('apply_status', FriendLink::APPLY_PENDING)->count(),
                'link'  => '/admin/friendlink/links',
                'permission_code' => 'friendlink.manage',
            ];
            return $todos;
        }, 10, self::APP_ID);
    }
}
