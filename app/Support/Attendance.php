<?php

namespace App\Support;

use App\Models\BookingPassenger;
use App\Models\PassengerAttendanceEvent;
use App\Models\TourDeparture;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Check-in on the day (CRM §11, AT-08). A passenger with no mark is "expected".
 * Moving forward (expected → arrived → boarded, or a late arrival) only needs check-in-passengers;
 * stepping back or clearing is an undo and needs undo-check-in, except that people may fix
 * their own mark for a few minutes.
 *
 * Offline (apply()): a phone without signal keeps marks and sends them later with the time they were tapped.
 * Each carries a client id, so a resend counts once. If someone else changed the passenger after the
 * offline tap, their (later) mark stands and the offline one is reported back as a conflict.
 */
class Attendance
{
    /** status => [label, colour, icon] */
    public const STATUSES = [
        'checked_in' => ['Checked in', 'info', 'ri-user-follow-line'],
        'boarded' => ['Boarded', 'success', 'ri-bus-line'],
        'not_arrived' => ['Not arrived', 'warning', 'ri-time-line'],
        'no_show' => ['No-show', 'danger', 'ri-user-unfollow-line'],
    ];

    /** From a status (null = expected) to the marks that are progress rather than an undo. */
    public const FORWARD = [
        '' => ['checked_in', 'boarded', 'not_arrived', 'no_show'],
        'not_arrived' => ['checked_in', 'boarded', 'no_show'],
        'checked_in' => ['boarded'],
    ];

    public const OWN_UNDO_MINUTES = 10;

    /** Within this many minutes of departure, anyone still missing is flagged. */
    public const MISSING_ALERT_MINUTES = 30;

    public static function label(?string $status): string
    {
        return $status ? (self::STATUSES[$status][0] ?? $status) : 'Expected';
    }

    public static function isUndo(?string $from, ?string $to): bool
    {
        return $from !== $to && !in_array($to, self::FORWARD[$from ?? ''] ?? [], true);
    }

    /** Assigned staff, or office staff who can see bookings, with the check-in permission. */
    public static function canMark(User $user, TourDeparture $departure): bool
    {
        return $user->can('check-in-passengers') && ($user->can('list-bookings') || $departure->hasStaff($user));
    }

    /** $at: when the change is being made (the tap time for a mark sent later from offline). */
    public static function canUndo(User $user, BookingPassenger $passenger, ?CarbonInterface $at = null): bool
    {
        return $user->can('undo-check-in')
            || ($passenger->attendance_by === $user->id && $passenger->attendance_at?->gt(($at ?? now())->copy()->subMinutes(self::OWN_UNDO_MINUTES)));
    }

    /**
     * A mark that may have been made offline.
     *
     * @param  string|null  $base  the status the phone showed when the mark was tapped ('' = expected); null = unknown
     * @return array{result: 'applied'|'duplicate'|'unchanged'|'conflict', message?: string}
     */
    public static function apply(BookingPassenger $passenger, ?string $status, User $by, ?string $note = null, ?CarbonInterface $at = null, ?string $clientId = null, ?string $base = null): array
    {
        return DB::transaction(function () use ($passenger, $status, $by, $note, $at, $clientId, $base) {
            if ($clientId && PassengerAttendanceEvent::where('client_id', $clientId)->exists()) {
                return ['result' => 'duplicate'];
            }
            BookingPassenger::whereKey($passenger->id)->lockForUpdate()->first(); // one change per passenger at a time
            $passenger->refresh();
            $at = $at && $at->lt(now()) ? $at : null;
            $current = $passenger->attendance_status;
            if ($base !== null && $base !== ($current ?? '')) {
                if ($current === $status && $note === null) {
                    return ['result' => 'unchanged'];
                }
                $last = $passenger->attendanceEvents()->first();
                $lastAt = $last ? ($last->marked_at ?? $last->created_at) : null;
                if ($lastAt && $lastAt->gt($at ?? now())) {
                    $who = $last->user?->name ?? 'Someone';

                    return ['result' => 'conflict', 'message' => trim("{$passenger->first_name} {$passenger->last_name}").': '.$who.' changed this to “'.self::label($current).'” after your “'.self::label($status).'”. Their mark was kept.'];
                }
            }
            if ($current === $status && $note === null) {
                return ['result' => 'unchanged'];
            }
            self::mark($passenger, $status, $by, $note, $at, $clientId);

            return ['result' => 'applied'];
        });
    }

    public static function mark(BookingPassenger $passenger, ?string $status, User $by, ?string $note = null, ?CarbonInterface $at = null, ?string $clientId = null): void
    {
        $from = $passenger->attendance_status;
        if ($from === $status && $note === null) {
            return;
        }
        if (self::isUndo($from, $status) && !self::canUndo($by, $passenger, $at)) {
            throw ValidationException::withMessages(['attendance' => 'Changing “'.self::label($from).'” back needs the “Undo check-ins” permission (you can fix your own mark for '.self::OWN_UNDO_MINUTES.' minutes).']);
        }
        $passenger->forceFill([
            'attendance_status' => $status,
            // A note on the same mark keeps the original time and person.
            'attendance_at' => $status ? ($from === $status ? $passenger->attendance_at : ($at ?? now())) : null,
            'attendance_by' => $status ? ($from === $status ? $passenger->attendance_by : $by->id) : null,
            'attendance_note' => $status ? ($note ?? ($from === $status ? $passenger->attendance_note : null)) : null,
        ])->saveQuietly(); // the event below is the history
        PassengerAttendanceEvent::create([
            'booking_passenger_id' => $passenger->id,
            'tour_departure_id' => $passenger->booking?->tour_departure_id,
            'status' => $status,
            'previous_status' => $from,
            'note' => $note,
            'user_id' => $by->id,
            'client_id' => $clientId,
            'marked_at' => $at,
        ]);
    }

    /**
     * Counts for a set of passengers: expected = everyone on the list, arrived = checked in or boarded,
     * missing = no mark yet or not arrived; no-shows are counted on their own and never as missing.
     *
     * @param  Collection<int, BookingPassenger>  $passengers
     * @return array{expected: int, arrived: int, boarded: int, missing: int, no_show: int}
     */
    public static function counts(Collection $passengers): array
    {
        $by = $passengers->countBy(fn ($p) => $p->attendance_status ?? 'expected');

        return [
            'expected' => $passengers->count(),
            'arrived' => ($by['checked_in'] ?? 0) + ($by['boarded'] ?? 0),
            'boarded' => $by['boarded'] ?? 0,
            'missing' => ($by['expected'] ?? 0) + ($by['not_arrived'] ?? 0),
            'no_show' => $by['no_show'] ?? 0,
        ];
    }

    public static function isMissing(BookingPassenger $passenger): bool
    {
        return in_array($passenger->attendance_status, [null, 'not_arrived'], true);
    }

    /** True from shortly before departure until the end of that day. */
    public static function alertWindow(TourDeparture $departure): bool
    {
        return now()->between($departure->departs_at->copy()->subMinutes(self::MISSING_ALERT_MINUTES), $departure->departs_at->copy()->endOfDay());
    }
}
