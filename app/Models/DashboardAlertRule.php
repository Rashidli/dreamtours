<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A company-wide alert rule (Dashboard Settings › Alerts). conditions = {subject, logic, clauses: [{field, operator, value}]}. */
class DashboardAlertRule extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'enabled' => 'boolean', 'show_on_dashboard' => 'boolean', 'show_sidebar_badge' => 'boolean', 'email_notification' => 'boolean',
        'stop_when_resolved' => 'boolean', 'recipients' => 'array', 'conditions' => 'array',
    ];

    public function events(): HasMany
    {
        return $this->hasMany(DashboardAlertEvent::class, 'rule_id');
    }
}
