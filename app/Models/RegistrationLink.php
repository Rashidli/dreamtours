<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A private registration link for one departure (CRM §18). See App\Support\RegistrationLinks for the rules.
 * Not to be confused with a permanent public referral link (§17).
 */
class RegistrationLink extends Model
{
    protected $fillable = ['token_hash', 'token_encrypted', 'tour_departure_id', 'customer_id', 'partner_id', 'source', 'note', 'single_use', 'expires_at', 'opened_at', 'uses', 'used_at', 'booking_id', 'revoked_at', 'revoked_by', 'replaced_by', 'created_by'];

    protected $hidden = ['token_hash', 'token_encrypted'];

    protected $casts = ['single_use' => 'boolean', 'expires_at' => 'datetime', 'opened_at' => 'datetime', 'used_at' => 'datetime', 'revoked_at' => 'datetime'];

    public function departure() { return $this->belongsTo(TourDeparture::class, 'tour_departure_id'); }

    public function customer() { return $this->belongsTo(Customer::class); }

    public function booking() { return $this->belongsTo(Booking::class); }

    public function partner() { return $this->belongsTo(Partner::class); }

    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    public function revoker() { return $this->belongsTo(User::class, 'revoked_by'); }

    /** active | opened | used | expired | revoked — what staff see. */
    public function state(): string
    {
        return match (true) {
            (bool) $this->revoked_at => 'revoked',
            $this->single_use && $this->used_at !== null => 'used',
            $this->expires_at->isFuture() => $this->opened_at ? 'opened' : 'active',
            default => \App\Support\RegistrationLinks::stillOpenForSubmission($this) ? 'opened' : 'expired',
        };
    }
}
