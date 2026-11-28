<?php

namespace App\Casts;

use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Trip times are kept as the Toronto wall-clock time staff typed ("7:30" means 7:30 AM in Toronto), stored as-is.
 * Reading them as Toronto times makes every comparison with the real clock correct (isFuture, isPast, isToday,
 * lt(now())), while formatting shows exactly what was typed. Writing never converts: the wall clock is kept.
 */
class TripWallClock implements CastsAttributes
{
    public const TZ = 'America/Toronto';

    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        return $value === null ? null : Carbon::createFromFormat('Y-m-d H:i:s', substr((string) $value, 0, 19), self::TZ);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        // A Carbon/DateTime keeps its own wall clock (no timezone conversion); a string is taken as typed.
        return $value instanceof DateTimeInterface ? $value->format('Y-m-d H:i:s') : Carbon::parse((string) $value)->format('Y-m-d H:i:s');
    }
}
