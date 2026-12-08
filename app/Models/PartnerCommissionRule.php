<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Flat commission per passenger (CRM §17): for one partner or all, for one trip date, one tour or a price band, or the
 * default. A "booster" (sprint note 35) adds an extra amount per passenger once a partner sold min_passengers on one date.
 */
class PartnerCommissionRule extends Model
{
    use \App\Models\Concerns\RecordsActivity;

    protected $fillable = ['kind', 'partner_id', 'tour_id', 'tour_departure_id', 'min_passengers', 'min_price', 'max_price', 'amount_per_passenger', 'is_active', 'updated_by'];

    protected $casts = ['is_active' => 'boolean', 'min_price' => 'decimal:2', 'max_price' => 'decimal:2', 'amount_per_passenger' => 'decimal:2'];

    public function partner() { return $this->belongsTo(Partner::class); }

    public function tour() { return $this->belongsTo(Tour::class)->withTrashed(); }

    public function departure() { return $this->belongsTo(TourDeparture::class, 'tour_departure_id'); }

    /** "Niagara Falls", "Trips CAD 80–119.99", or "Any trip". */
    public function scopeLabel(): string
    {
        if ($this->tour_departure_id) {
            return ($this->departure?->tour?->name ?? 'Trip').' on '.$this->departure?->departs_at?->format('M j, Y');
        }
        if ($this->tour_id) {
            return $this->tour?->name ?? 'Deleted tour';
        }
        if ($this->min_price !== null || $this->max_price !== null) {
            return 'Trips '.($this->min_price !== null ? money($this->min_price) : 'up to').($this->max_price !== null ? ($this->min_price !== null ? '–' : ' ').money($this->max_price) : ' and up');
        }

        return 'Any trip';
    }
}
