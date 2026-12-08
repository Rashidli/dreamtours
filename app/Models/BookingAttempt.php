<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A website registration that reached the contact step (sprint notes 13/17). */
class BookingAttempt extends Model
{
    protected $fillable = ['submission_token', 'tour_id', 'tour_departure_id', 'first_name', 'last_name', 'email', 'phone', 'guests', 'stage', 'last_error', 'status', 'booking_id', 'lead_id', 'ip'];

    public function tour(): BelongsTo { return $this->belongsTo(Tour::class)->withTrashed(); }
    public function departure(): BelongsTo { return $this->belongsTo(TourDeparture::class, 'tour_departure_id'); }
    public function booking(): BelongsTo { return $this->belongsTo(Booking::class); }
    public function lead(): BelongsTo { return $this->belongsTo(Lead::class); }
}
