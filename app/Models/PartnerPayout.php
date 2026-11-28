<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Money paid to a partner for approved commissions, with the method, reference and evidence (CRM §17). */
class PartnerPayout extends Model
{
    protected $fillable = ['partner_id', 'amount', 'currency', 'paid_on', 'method', 'reference', 'evidence_path', 'note', 'created_by'];

    protected $casts = ['paid_on' => 'date', 'amount' => 'decimal:2'];

    public function partner() { return $this->belongsTo(Partner::class); }

    public function commissions() { return $this->hasMany(PartnerCommission::class, 'payout_id'); }

    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
}
