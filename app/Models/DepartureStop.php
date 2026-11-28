<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One stop of a departure's real day plan (CRM §13). Times are stored in UTC and shown in Toronto time. */
class DepartureStop extends Model
{
    protected $fillable = ['tour_departure_id', 'tour_itinerary_item_id', 'day_number', 'sort_order', 'name', 'meeting_place', 'arrive_at', 'return_at', 'instructions', 'leader_notes', 'map_url', 'is_cancelled', 'updated_by'];

    protected $casts = ['arrive_at' => 'datetime', 'return_at' => 'datetime', 'is_cancelled' => 'boolean'];

    public function departure() { return $this->belongsTo(TourDeparture::class, 'tour_departure_id'); }

    public function changes() { return $this->hasMany(DepartureStopChange::class)->latest('id'); }
}
