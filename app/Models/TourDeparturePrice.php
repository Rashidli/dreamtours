<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One line of a departure's price list. Room codes are a per-person price for sharing a
 * room of that size, so a double room costs 2 × price.
 */
class TourDeparturePrice extends Model
{
    use \App\Models\Concerns\RecordsActivity;

    public function activityLabel(): string { return ($this->departure?->activityLabel() ?? 'Departure').' · '.$this->label; }

    /** code => [label, occupancy (null for a per-person price)] */
    public const CODES = [
        'adult' => ['Adult', null],
        'child' => ['Child (under 12)', null],
        'infant' => ['Infant', null],
        'senior' => ['Senior (65+)', null],
        'single' => ['Single room', 1],
        'double' => ['Double / Twin room', 2],
        'triple' => ['Triple room', 3],
        'quad' => ['Quad room', 4],
    ];

    protected $fillable = ['tour_departure_id', 'code', 'price', 'sort_order'];
    protected $casts = ['price' => 'decimal:2'];

    public function departure() { return $this->belongsTo(TourDeparture::class, 'tour_departure_id'); }

    /** Name of any fare code without a tour: base fares, rooms (also custom sizes) and cruise cabins. */
    public static function labelFor(?string $code): ?string
    {
        if ($code === null || $code === '') return null;

        return \App\Support\RoomOptions::label($code) ?? (self::CODES[$code][0] ?? ucfirst(str_replace('_', ' ', $code)));
    }

    /** Adult / child / infant labels carry the tour's age limits. */
    public function getLabelAttribute(): string { $tour = $this->departure?->tour; return $tour ? $tour->priceLabel($this->code) : self::labelFor($this->code); }

    public function getOccupancyAttribute(): ?int { return \App\Support\RoomOptions::occupancy($this->code); }

    public function getIsRoomAttribute(): bool { return $this->occupancy !== null; }
}
