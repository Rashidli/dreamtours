<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A saved dashboard (layout and preferences only). Organization dashboards have no owner; personal ones do. */
class Dashboard extends Model
{
    protected $fillable = ['name', 'purpose', 'preset_key', 'is_default', 'owner_user_id', 'shared_roles', 'shared_users', 'settings', 'created_by', 'updated_by'];

    protected $casts = ['is_default' => 'boolean', 'shared_roles' => 'array', 'shared_users' => 'array', 'settings' => 'array'];

    public function sections() { return $this->hasMany(DashboardSection::class)->orderBy('sort_order')->orderBy('id'); }
    public function widgets() { return $this->hasMany(DashboardWidget::class)->orderBy('position')->orderBy('id'); }
    public function quickActions() { return $this->hasMany(DashboardQuickAction::class)->orderBy('sort_order')->orderBy('id'); }
    public function charts() { return $this->hasMany(DashboardChart::class)->orderBy('sort_order')->orderBy('id'); }
    public function owner() { return $this->belongsTo(User::class, 'owner_user_id'); }

    public function isPersonal(): bool { return $this->owner_user_id !== null; }
}
