<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DashboardQuickAction extends Model
{
    protected $fillable = ['dashboard_id', 'action_key', 'label', 'enabled', 'colour', 'sort_order'];

    protected $casts = ['enabled' => 'boolean'];
}
