<?php

namespace App\Apps\Friendlink\Services;

use App\Apps\Friendlink\Models\FriendLink;
use App\Apps\Friendlink\Models\FriendLinkGroup;
use App\Http\Responses\ApiResponse;

class FriendLinkService
{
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

        return ApiResponse::success($link->load('group'), $action === 'approve' ? '审核通过' : '已拒绝');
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
        $enableApply = config('apps.friendlink.enable_apply', true);
        if (!$enableApply) {
            return ApiResponse::error(50007, '未开启前台申请功能');
        }

        $needReview = config('apps.friendlink.apply_need_review', true);
        $defaultStatus = config('apps.friendlink.default_status', 1);

        $linkData = [
            'group_id' => $data['group_id'] ?? null,
            'title' => $data['title'],
            'url' => $data['url'],
            'logo' => $data['logo'] ?? null,
            'description' => $data['description'] ?? null,
            'contact_email' => $data['contact_email'] ?? null,
            'sort' => 0,
            'status' => $needReview ? 0 : $defaultStatus,
            'apply_status' => $needReview ? 'apply' : 'approved',
        ];

        $link = FriendLink::create($linkData);

        return ApiResponse::success($link, $needReview ? '申请已提交，等待审核' : '申请成功');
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
}
