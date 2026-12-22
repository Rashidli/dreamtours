<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DashboardChart extends Model
{
    protected $fillable = ['dashboard_id', 'template_key', 'name', 'source', 'metric', 'group_by', 'chart_type', 'date_range', 'compare_with', 'category_id', 'booking_status', 'show_values', 'show_percentages', 'show_legend', 'colour_scheme', 'width', 'enabled', 'sort_order'];

    protected $casts = ['show_values' => 'boolean', 'show_percentages' => 'boolean', 'show_legend' => 'boolean', 'enabled' => 'boolean'];
}
