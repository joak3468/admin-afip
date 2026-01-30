<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\User;

class OperationAccess extends Model
{
    protected $fillable = [
        'user_id',
        'can_access_admin',
        'can_access_operation',
        'can_access_calendar',
        'can_see_location',
        'can_see_description',
    ];

    protected $casts = [
        'can_access_admin' => 'boolean',
        'can_access_operation' => 'boolean',
        'can_access_calendar' => 'boolean',
        'can_see_location' => 'boolean',
        'can_see_description' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
