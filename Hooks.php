<?php

namespace App\Apps\Friendlink;

use App\Apps\Friendlink\Models\FriendLink;
use App\Services\HookManager;

class Hooks
{
    public function register(HookManager $hooks): void
    {
        // 通知中心：友情链接申请待审核待办
        $hooks->registerFilter('admin.notifications.todos', function ($todos) {
            $todos[] = [
                'key'   => 'friendlink.apply.pending',
                'title' => '友链申请待审核',
                'count' => FriendLink::where('apply_status', 'pending')->count(),
                'link'  => '/admin/friendlink/links',
                'permission_code' => 'friendlink.manage',
            ];
            return $todos;
        }, 10, 'friendlink');
    }
}
