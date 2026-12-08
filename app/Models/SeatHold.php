<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Seats held for a named person until a deadline (sprint note 24). Active holds count as taken seats. */
class SeatHold extends Model
{
    use Concerns\RecordsActivity;

    public const STATUSES = ['active' => ['Held', 'warning'], 'expired' => ['Expired', 'secondary'], 'released' => ['Released', 'secondary'], 'booked' => ['Booked', 'success']];

    protected $fillable = ['tour_departure_id', 'customer_id', 'name', 'email', 'phone', 'seats', 'expires_at', 'status', 'note', 'proof_path', 'proof_at', 'proof_verified_at', 'proof_verified_by', 'booking_id', 'created_by', 'closed_at'];

    protected $casts = ['expires_at' => 'datetime', 'proof_at' => 'datetime', 'proof_verified_at' => 'datetime', 'closed_at' => 'datetime', 'seats' => 'integer'];

    protected static function booted(): void
    {
        static::creating(fn (SeatHold $h) => $h->reference ??= 'H-'.strtoupper(Str::random(6)));
    }

    public function departure() { return $this->belongsTo(TourDeparture::class, 'tour_departure_id'); }
    public function customer() { return $this->belongsTo(Customer::class)->withTrashed(); }
    public function booking() { return $this->belongsTo(Booking::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function verifier() { return $this->belongsTo(User::class, 'proof_verified_by'); }

    public function scopeActive($q) { return $q->where('status', 'active'); }

    public function activityLabel(): string { return "Seat hold {$this->reference} — {$this->name}"; }
}
