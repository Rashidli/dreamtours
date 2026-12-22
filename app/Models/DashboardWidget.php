<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One widget instance: a catalog widget with its own title, display, period and filters. Removing it removes only this row. */
class DashboardWidget extends Model
{
    protected $fillable = ['dashboard_id', 'section_id', 'type_key', 'enabled', 'title', 'display', 'date_basis', 'date_range', 'filters', 'show_customer_count', 'show_comparison', 'comparison_period', 'colour', 'width', 'click_url', 'visible_roles', 'position', 'mobile_position', 'mobile_hidden', 'is_locked'];

    protected $casts = ['enabled' => 'boolean', 'filters' => 'array', 'show_customer_count' => 'boolean', 'show_comparison' => 'boolean', 'visible_roles' => 'array', 'mobile_hidden' => 'boolean', 'is_locked' => 'boolean', 'position' => 'integer', 'mobile_position' => 'integer'];

    public function dashboard() { return $this->belongsTo(Dashboard::class); }
    public function section() { return $this->belongsTo(DashboardSection::class, 'section_id'); }
}
