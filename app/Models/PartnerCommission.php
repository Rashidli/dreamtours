<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One row of the commission ledger (CRM §17). Paid rows are never edited; corrections are new adjustment rows. */
class PartnerCommission extends Model
{
    public const STATUSES = [
        'pending' => ['Pending', 'secondary', 'Booking not confirmed and paid in full yet'],
        'eligible' => ['Eligible', 'info', 'Earned — waiting for approval'],
        'approved' => ['Approved', 'primary', 'Approved — will be in the next payout'],
        'paid' => ['Paid', 'success', 'Paid to the partner'],
        'reversed' => ['Reversed', 'warning', 'Cancelled before it was paid'],
    ];

    protected $fillable = ['partner_id', 'booking_id', 'tour_departure_id', 'kind', 'rule_id', 'rule_snapshot', 'rate', 'quantity', 'amount', 'currency', 'status', 'note', 'eligible_at', 'approved_at', 'approved_by', 'payout_id', 'paid_at', 'reversed_at', 'reversed_reason'];

    protected $casts = ['rule_snapshot' => 'array', 'rate' => 'decimal:2', 'amount' => 'decimal:2', 'eligible_at' => 'datetime', 'approved_at' => 'datetime', 'paid_at' => 'datetime', 'reversed_at' => 'datetime'];

    public function partner() { return $this->belongsTo(Partner::class); }

    public function booking() { return $this->belongsTo(Booking::class); }

    public function payout() { return $this->belongsTo(PartnerPayout::class); }

    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }
}
