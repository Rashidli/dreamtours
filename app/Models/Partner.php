<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A referral / agent partner (CRM §17). Its code makes the permanent public referral link: /?ref=CODE. */
class Partner extends Model
{
    use \App\Models\Concerns\RecordsActivity;

    public const STATUSES = ['active' => ['Active', 'success'], 'paused' => ['Paused', 'warning'], 'inactive' => ['Inactive', 'secondary']];

    protected $fillable = ['code', 'name', 'company', 'email', 'phone', 'status', 'payout_instructions', 'notes', 'created_by'];

    public function activityLabel(): string { return $this->name.' ('.$this->code.')'; }

    public function rules() { return $this->hasMany(PartnerCommissionRule::class); }

    public function commissions() { return $this->hasMany(PartnerCommission::class); }

    public function payouts() { return $this->hasMany(PartnerPayout::class)->latest('paid_on'); }

    public function bookings() { return $this->hasMany(Booking::class); }

    public function customers() { return $this->hasMany(Customer::class); }

    public function leads() { return $this->hasMany(Lead::class); }

    public function users() { return $this->hasMany(User::class); }

    public function promoCodes() { return $this->hasMany(PartnerPromoCode::class)->orderByDesc('is_active')->orderBy('code'); }

    public function referralUrl(): string { return url('/').'?ref='.$this->code; }
}
