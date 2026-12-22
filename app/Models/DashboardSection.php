<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DashboardSection extends Model
{
    protected $fillable = ['dashboard_id', 'key', 'title', 'sort_order', 'is_collapsed', 'is_visible'];

    protected $casts = ['is_collapsed' => 'boolean', 'is_visible' => 'boolean'];

    public function dashboard() { return $this->belongsTo(Dashboard::class); }
    public function widgets() { return $this->hasMany(DashboardWidget::class, 'section_id')->orderBy('position'); }
}
