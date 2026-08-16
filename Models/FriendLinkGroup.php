<?php

namespace App\Apps\Friendlink\Models;

use App\Enums\Status;
use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FriendLinkGroup extends BaseModel
{
    protected $table = 'app_friendlink_groups';

    public const CREATED_AT = 'create_time';

    public const UPDATED_AT = 'update_time';

    protected $fillable = [
        'name',
        'code',
        'sort',
        'status',
    ];

    protected $casts = [
        'status' => Status::class,
    ];

    public function links(): HasMany
    {
        return $this->hasMany(FriendLink::class, 'group_id');
    }
}
