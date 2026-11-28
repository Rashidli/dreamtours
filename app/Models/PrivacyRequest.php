<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A person's request to see, correct or delete their personal data (CRM §24). */
class PrivacyRequest extends Model
{
    public const TYPES = ['access' => 'Copy of my data', 'correction' => 'Correct my data', 'deletion' => 'Delete my data'];

    public const STATUSES = ['new' => ['New', 'primary'], 'verified' => ['Identity checked', 'info'], 'completed' => ['Completed', 'success'], 'rejected' => ['Declined', 'secondary']];

    /** PIPEDA: respond within 30 days. */
    public const DAYS = 30;

    protected $fillable = ['type', 'customer_id', 'name', 'email', 'phone', 'details', 'source', 'due_on', 'created_by'];

    protected $casts = ['due_on' => 'date', 'verified_at' => 'datetime', 'closed_at' => 'datetime'];

    protected static function booted(): void
    {
        static::creating(function (self $r) {
            $r->reference ??= 'PR-'.strtoupper(\Illuminate\Support\Str::random(6));
            $r->due_on ??= now(\App\Support\TripTime::tz())->addDays(self::DAYS)->toDateString();
        });
    }

    public function customer() { return $this->belongsTo(Customer::class)->withTrashed(); }
    public function verifier() { return $this->belongsTo(User::class, 'verified_by'); }
    public function closer() { return $this->belongsTo(User::class, 'closed_by'); }

    public function getIsOpenAttribute(): bool
    {
        return in_array($this->status, ['new', 'verified'], true);
    }

    public function getIsOverdueAttribute(): bool
    {
        return $this->is_open && $this->due_on->lt(now(\App\Support\TripTime::tz())->startOfDay());
    }
}
