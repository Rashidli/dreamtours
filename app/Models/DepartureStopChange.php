<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A time change on the day: old and new time, who, why, and how many guests were told (CRM §13). Never edited. */
class DepartureStopChange extends Model
{
    public const UPDATED_AT = null;

    public const FIELDS = ['arrive_at' => 'Arrival', 'return_at' => 'Back on the bus', 'cancelled' => 'Stop cancelled'];

    protected $fillable = ['departure_stop_id', 'field', 'old_value', 'new_value', 'reason', 'notified', 'recipients', 'changed_by'];

    protected $casts = ['old_value' => 'datetime', 'new_value' => 'datetime', 'notified' => 'boolean'];

    public function stop() { return $this->belongsTo(DepartureStop::class, 'departure_stop_id'); }

    public function user() { return $this->belongsTo(User::class, 'changed_by'); }

    /** Messages sent for this change, by status (the "customers contacted" and exceptions). */
    public function messages() { return Message::where('source', 'stop_change:'.$this->id); }
}
