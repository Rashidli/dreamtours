<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A partner's promo code (sprint note 35): a booking made with it counts as the partner's sale. */
class PartnerPromoCode extends Model
{
    use Concerns\RecordsActivity;

    protected $fillable = ['partner_id', 'code', 'tour_id', 'tour_departure_id', 'is_active', 'created_by'];

    protected $casts = ['is_active' => 'boolean'];

    public function partner() { return $this->belongsTo(Partner::class); }
    public function tour() { return $this->belongsTo(Tour::class)->withTrashed(); }
    public function departure() { return $this->belongsTo(TourDeparture::class, 'tour_departure_id'); }

    public function activityLabel(): string { return 'Promo code '.$this->code; }

    public function scopeLabel(): string
    {
        if ($this->tour_departure_id) {
            return ($this->departure?->tour?->name ?? 'Trip').' on '.$this->departure?->departs_at?->format('M j, Y');
        }

        return $this->tour_id ? ($this->tour?->name ?? 'Deleted tour') : 'Any trip';
    }

    /** The active partner code typed on a booking, if it is valid for this tour and date. */
    public static function findFor(?string $code, ?int $tourId, ?int $departureId): ?self
    {
        $code = strtoupper(trim((string) $code));
        if ($code === '') {
            return null;
        }

        return self::where('code', $code)->where('is_active', true)
            ->whereHas('partner', fn ($q) => $q->where('status', 'active'))
            ->where(fn ($q) => $q->whereNull('tour_id')->orWhere('tour_id', $tourId))
            ->where(fn ($q) => $q->whereNull('tour_departure_id')->orWhere('tour_departure_id', $departureId))
            ->first();
    }
}
