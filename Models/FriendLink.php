<?php

namespace App\Apps\Friendlink\Models;

use App\Enums\Status;
use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FriendLink extends BaseModel
{
    protected $table = 'app_friendlink_links';

    public const CREATED_AT = 'create_time';

    public const UPDATED_AT = 'update_time';

    protected $fillable = [
        'group_id',
        'title',
        'url',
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
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(FriendLinkGroup::class, 'group_id');
    }

    public function incrementClicks(): void
    {
        $this->increment('clicks');
    }
}
