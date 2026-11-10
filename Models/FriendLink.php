<?php

namespace App\Apps\Friendlink\Models;

use App\Enums\Status;
use App\Models\BaseModel;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Log;

class FriendLink extends BaseModel
{
    protected $table = 'app_friendlink_links';

    public const CREATED_AT = 'create_time';

    public const UPDATED_AT = 'update_time';

    /**
     * 申请状态：后台添加（非前台申请）
     */
    public const APPLY_NONE = 'none';

    /**
     * 申请状态：待审核（前台提交且需要审核）
     */
    public const APPLY_PENDING = 'apply';

    /**
     * 申请状态：审核通过
     */
    public const APPLY_APPROVED = 'approved';

    /**
     * 申请状态：已拒绝
     */
    public const APPLY_REJECTED = 'rejected';

    /**
     * 应用 ID —— 站内通知归属标记，卸载/禁用时框架据此清理
     */
    public const APP_ID = 'friendlink';

    protected $fillable = [
        'group_id',
        'title',
        'url',
        'display_url',
        'logo',
        'description',
        'contact_email',
        'sort',
        'clicks',
        'status',
        'apply_status',
        'apply_note',
    ];

    protected $casts = [
        'status' => Status::class,
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    /**
     * 模型事件：前台提交待审核申请时，向后台通知中心推送一条站内消息
     *
     * 只在「新建且申请状态为待审核」时推送：
     * - 后台手动新增（apply_status=none）不推送，避免管理员自己操作也收到提醒；
     * - 编辑保存不推送，避免重复提醒；
     * - 推送异常只写日志，绝不影响链接入库主流程。
     */
    protected static function booted(): void
    {
        static::created(function (FriendLink $link) {
            if ((string) $link->apply_status !== self::APPLY_PENDING) {
                return;
            }

            try {
                app(NotificationService::class)->push([
                    'title' => '收到友情链接申请：' . mb_substr((string) $link->title, 0, 60),
                    'content' => '网站「' . $link->title . '」（' . $link->url . '）提交了友情链接申请，等待审核。',
                    'link' => '/admin/friendlink/links',
                    'level' => 'warning',
                    'app_id' => self::APP_ID,
                    'permission_code' => 'friendlink.manage',
                ]);
            } catch (\Throwable $e) {
                Log::warning('[friendlink][notification] 待审核申请通知推送失败', [
                    'link_id' => $link->id,
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(FriendLinkGroup::class, 'group_id');
    }

    public function incrementClicks(): void
    {
        $this->increment('clicks');
    }
}
