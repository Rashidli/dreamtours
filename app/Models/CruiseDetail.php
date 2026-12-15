<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMediaUrls;
use Illuminate\Database\Eloquent\Model;

/**
 * Cruise information for a tour (tour settings brief §3): line and ship, embarkation and
 * disembarkation, nights and sea days, ports of call in sailing order, onboard experience
 * and the day-by-day sailing. Dates are the local wall-clock times staff typed.
 */
class CruiseDetail extends Model
{
    use \App\Models\Concerns\RecordsActivity, ResolvesMediaUrls;

    protected $fillable = ['tour_id', 'company', 'ship_name', 'ship_photos', 'departure_port', 'embark_at', 'arrival_port', 'disembark_at', 'cruise_nights', 'sea_days', 'ports', 'amenities', 'dining', 'itinerary', 'cabin_type', 'documents'];

    protected $casts = ['documents' => 'array', 'ship_photos' => 'array', 'ports' => 'array', 'itinerary' => 'array', 'embark_at' => 'datetime', 'disembark_at' => 'datetime', 'cruise_nights' => 'integer', 'sea_days' => 'integer'];

    public function tour() { return $this->belongsTo(Tour::class); }

    public function activityLabel(): string { return ($this->tour?->name ?? 'Tour').' · cruise details'; }

    /** Public URLs of the ship photos, in upload order. */
    public function shipPhotoUrls(): array
    {
        return $this->mediaUrls($this->ship_photos);
    }

    /** Countries visited, in sailing order, each once. */
    public function countries(): array
    {
        return collect($this->ports ?? [])->pluck('country')->map(fn ($c) => trim((string) $c))->filter()->unique()->values()->all();
    }
}
