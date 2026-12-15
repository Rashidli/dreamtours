<?php

namespace App\Support;

/**
 * Room and cabin sharing options (tour settings brief §2 and §4). A code names how many guests
 * share one room or cabin; prices for each code are set per date, per person, like before.
 *
 *  single / double / triple / quad   1–4 guests per room
 *  room_5, room_6 …                   a custom number of guests per room
 *  cabin_b_2, cabin_n_4 …             a cruise cabin with (b) or without (n) a balcony for N guests
 */
class RoomOptions
{
    public const FIXED = ['single' => 1, 'double' => 2, 'triple' => 3, 'quad' => 4];

    public const FIXED_LABELS = ['single' => 'Single', 'double' => 'Double', 'triple' => 'Triple', 'quad' => 'Quad'];

    public const MAX_GUESTS = 12;

    /** Code for a room for $guests people: the named code for 1–4, else room_N. */
    public static function roomCode(int $guests): string
    {
        return array_search($guests, self::FIXED, true) ?: 'room_'.$guests;
    }

    public static function cabinCode(bool $balcony, int $guests): string
    {
        return 'cabin_'.($balcony ? 'b' : 'n').'_'.$guests;
    }

    /** ['kind' => room|cabin, 'guests' => int, 'balcony' => ?bool] for a room / cabin code, else null. */
    public static function parse(?string $code): ?array
    {
        $code = (string) $code;
        if (isset(self::FIXED[$code])) {
            return ['kind' => 'room', 'guests' => self::FIXED[$code], 'balcony' => null];
        }
        if (preg_match('/^room_(\d{1,2})$/', $code, $m) && (int) $m[1] >= 1 && (int) $m[1] <= self::MAX_GUESTS) {
            return ['kind' => 'room', 'guests' => (int) $m[1], 'balcony' => null];
        }
        if (preg_match('/^cabin_([bn])_(\d{1,2})$/', $code, $m) && (int) $m[2] >= 1 && (int) $m[2] <= self::MAX_GUESTS) {
            return ['kind' => 'cabin', 'guests' => (int) $m[2], 'balcony' => $m[1] === 'b'];
        }

        return null;
    }

    public static function occupancy(?string $code): ?int
    {
        return self::parse($code)['guests'] ?? null;
    }

    public static function isCabin(?string $code): bool
    {
        return (self::parse($code)['kind'] ?? null) === 'cabin';
    }

    /** Customer-facing name, e.g. "Double room", "Room for 5", "Balcony cabin for 2". */
    public static function label(string $code): ?string
    {
        $o = self::parse($code);
        if (!$o) {
            return null;
        }
        if ($o['kind'] === 'cabin') {
            return ($o['balcony'] ? 'Cabin with balcony' : 'Cabin without balcony').' · '.$o['guests'].' '.($o['guests'] === 1 ? 'guest' : 'guests');
        }

        return match ($code) {
            'single' => 'Single room',
            'double' => 'Double / Twin room',
            'triple' => 'Triple room',
            'quad' => 'Quad room',
            default => 'Room for '.$o['guests'],
        };
    }

    /** Valid codes only, each once, rooms by size then cabins (balcony first) by size. */
    public static function clean(array $codes): array
    {
        return collect($codes)->map(fn ($c) => (string) $c)->filter(fn ($c) => self::parse($c) !== null)->unique()
            ->sortBy(function ($c) {
                $o = self::parse($c);

                return sprintf('%d-%d-%02d', $o['kind'] === 'cabin' ? 1 : 0, $o['balcony'] === false ? 1 : 0, $o['guests']);
            })->values()->all();
    }
}
