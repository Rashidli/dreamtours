<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One occurrence of an alert rule for one subject: active → (dismissed) → resolved when the condition clears. */
class DashboardAlertEvent extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['first_triggered_at' => 'datetime', 'last_seen_at' => 'datetime', 'last_notified_at' => 'datetime', 'resolved_at' => 'datetime', 'current_value' => 'float', 'threshold_value' => 'float'];

    public function rule(): BelongsTo
    {
        return $this->belongsTo(DashboardAlertRule::class, 'rule_id');
    }
}
