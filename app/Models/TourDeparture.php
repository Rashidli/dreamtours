<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One scheduled date of a tour. Seats taken = seats held offline by staff + passengers on
 * every booking that is not cancelled; recountSeats() keeps reserved_seats in step.
 */
class TourDeparture extends Model
{
    use \App\Models\Concerns\RecordsActivity;

    /** Kept in step by recountSeats(); not worth a history entry of its own. */
    protected array $activityIgnore = ['reserved_seats'];

    /** Leaders, drivers, guides and coordinators on this date, leaders first. */
    public function staff() { return $this->hasMany(DepartureStaff::class)->orderByRaw("field(role, 'leader', 'guide', 'driver', 'coordinator')")->orderBy('id'); }

    /** Buses of this date, in the order staff set (CRM §5: one departure, several vehicles). */
    public function vehicles() { return $this->hasMany(DepartureVehicle::class)->orderBy('sort_order')->orderBy('id'); }

    public function hasStaff(?User $user): bool { return $user && $this->staff()->where('user_id', $user->id)->exists(); }

    public function activityLabel(): string { return trim(($this->tour?->name ?? 'Tour').' — '.$this->departs_at?->format('M j, Y g:i A')); }

    /** status => [admin label, shown to visitors, bookable] */
    public const STATUSES = [
        'available' => ['Open for booking', true, true],
        'limited' => ['Limited seats', true, true],
        'sold_out' => ['Sold out', true, false],
        'closed' => ['Closed — registration stopped', true, false],
        'hidden' => ['Hidden from the website', false, false],
        'cancelled' => ['Cancelled', false, false],
    ];

    protected $fillable = ['tour_id', 'departs_at', 'returns_at', 'price', 'old_price', 'currency', 'capacity', 'reserved_seats', 'held_seats', 'status'];
    protected $casts = ['trip_alerts_on' => 'boolean', 'departs_at' => \App\Casts\TripWallClock::class, 'returns_at' => \App\Casts\TripWallClock::class, 'price' => 'decimal:2', 'old_price' => 'decimal:2', 'capacity' => 'integer', 'reserved_seats' => 'integer', 'held_seats' => 'integer'];
    protected $appends = ['available_seats'];

    public function tour() { return $this->belongsTo(Tour::class); }
    public function prices() { return $this->hasMany(TourDeparturePrice::class)->orderBy('sort_order')->orderBy('id'); }
    public function bookings() { return $this->hasMany(Booking::class); }
    public function pickupPoints() { return $this->belongsToMany(PickupPoint::class, 'tour_departure_pickup_point')->withPivot('sort_order')->orderByPivot('sort_order'); }

    public function scopeUpcoming($query) { return $query->where('departs_at', '>=', \App\Support\TripTime::now()); }

    /** Dates a visitor may see (bookable or not), in the future. */
    public function scopeVisible($query) { return $query->upcoming()->whereIn('status', self::statusesWhere(1)); }

    /** Dates whose status allows booking; seats are checked separately. */
    public function scopeOpen($query) { return $query->upcoming()->whereIn('status', self::statusesWhere(2)); }

    public static function statusesWhere(int $flag): array
    {
        return array_keys(array_filter(self::STATUSES, fn ($s) => $s[$flag]));
    }

    /** Child and infant fares never count as the advertised "from" price. */
    public const REDUCED_FARES = ['child', 'infant'];

    /**
     * The fares customers choose from. A date priced only by its base price, or whose
     * list holds only child / infant fares, still offers an adult fare at the base price.
     */
    /**
     * The date's price list. Room and cabin prices the tour no longer offers are left out
     * (tour settings brief: registration shows only the options staff enabled); pass false
     * to keep them, e.g. to price a passenger already booked on one.
     */
    public function fares(bool $offeredOnly = true): \Illuminate\Support\Collection
    {
        $tour = $this->tour;
        $fares = $this->prices->sortBy('sort_order')
            ->filter(fn ($p) => !$offeredOnly || !$tour || !$p->is_room || $tour->offersRoom($p->code))
            ->values();
        if ($fares->whereNotIn('code', self::REDUCED_FARES)->isEmpty()) {
            $adult = new TourDeparturePrice(['code' => 'adult', 'price' => $this->price, 'sort_order' => -1]);
            $adult->setRelation('departure', $this);
            $fares->prepend($adult);
        }

        return $fares;
    }

    public function getFromPriceAttribute(): float
    {
        if (!$this->relationLoaded('prices') || $this->prices->isEmpty()) return (float) $this->price;
        $full = $this->prices->whereNotIn('code', self::REDUCED_FARES);

        return (float) ($full->isNotEmpty() ? $full->min('price') : $this->price);
    }
    public function getHasRoomPricingAttribute(): bool { return $this->prices->contains(fn ($p) => $p->is_room); }
    public function getAvailableSeatsAttribute(): int { return max(0, $this->capacity - $this->reserved_seats); }

    /** Status as visitors see it: an open date with no seats left is sold out. */
    public function getPublicStatusAttribute(): string
    {
        return in_array($this->status, self::statusesWhere(2), true) && $this->available_seats <= 0 ? 'sold_out' : $this->status;
    }

    public function getIsBookableAttribute(): bool
    {
        return $this->departs_at?->isFuture() && in_array($this->public_status, self::statusesWhere(2), true);
    }

    public function getStatusLabelAttribute(): string { return self::STATUSES[$this->public_status][0] ?? ucfirst($this->status); }

    /** Pickup points for this date: its own list, else the tour's, else every active point. */
    public function availablePickupPoints()
    {
        $own = $this->pickupPoints->where('is_active', true);
        if ($own->isNotEmpty()) return $own->values();
        $tour = $this->tour?->pickupPoints?->where('is_active', true) ?? collect();
        return $tour->isNotEmpty() ? $tour->values() : PickupPoint::where('is_active', true)->with('translations')->orderBy('sort_order')->get();
    }

    /**
     * Sprint note 36: on a date with more than one bus, how full each bus is for the website. Seats are counted as
     * filling the buses in order (the seating board decides the real seats later), so it stays consistent with
     * the date's total. Empty when the date has one bus or none.
     *
     * @return array<int, array{label: string, seats: int, left: int}>
     */
    public function busAvailability(): array
    {
        $buses = $this->relationLoaded('vehicles') ? $this->vehicles : $this->vehicles()->get();
        if ($buses->count() < 2) {
            return [];
        }
        $taken = max(0, $this->capacity - $this->available_seats);
        $out = [];
        foreach ($buses->sortBy('sort_order') as $bus) {
            $seats = count($bus->openSeatLabels());
            $used = min($seats, $taken);
            $taken -= $used;
            $out[] = ['label' => (string) $bus->label, 'seats' => $seats, 'left' => $seats - $used];
        }

        return $out;
    }

    /** Seats taken by live bookings (a lap infant is a passenger without a seat). */
    public function bookedSeats(): int
    {
        return (int) $this->bookings()->where('status', '!=', 'cancelled')->sum('seat_count');
    }

    /** Recompute reserved seats from live bookings; call after any booking change on this date. */
    /** Bookings of this date that are not cancelled. */
    public function activeBookingsCount(): int { return $this->bookings()->where('status', '!=', 'cancelled')->count(); }

    public function recountSeats(): void
    {
        // Seats held for someone until a deadline (sprint note 25) are taken too.
        $holds = (int) SeatHold::where('tour_departure_id', $this->id)->where('status', 'active')->sum('seats');
        $this->forceFill(['reserved_seats' => $this->held_seats + $holds + $this->bookedSeats()])->saveQuietly();
        \App\Support\Alerts::checkCapacity($this);
    }

    /** The real day plan of this date (CRM §13). */
    public function stops() { return $this->hasMany(DepartureStop::class)->orderBy('day_number')->orderByRaw('arrive_at is null, arrive_at')->orderBy('sort_order'); }
}
