<?php

namespace App\Support;

use App\Http\Controllers\Admin\ActivityLogController;
use App\Models\Booking;
use App\Models\DepartureStop;
use App\Models\DepartureStopChange;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\TourDeparture;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The tour day (CRM §13): the dated plan of a departure, time changes with guest notices, and timed reminders.
 *
 * Reminders (only on dates with "trip alerts" switched on):
 *  - before the trip leaves: Settings trip_departure_reminder_minutes (default 120);
 *  - before the bus leaves each stop: Settings trip_return_reminder_minutes (default 30,15).
 * Each reminder is keyed by the time it is about (dedupe), so when a time changes the old reminder can never go:
 * queued ones are cancelled at once and new ones are worked out from the new time (AT-11). A reminder is only sent
 * in its own 5-minute window — never late — and not within 10 minutes of a time-change notice for the same stop,
 * so guests do not get two messages about the same thing.
 */
class TripDay
{
    public const SEND_WINDOW_MINUTES = 5;

    public const QUIET_AFTER_CHANGE_MINUTES = 10;

    public static function tz(): string
    {
        return ActivityLogController::DISPLAY_TIMEZONE;
    }

    /** @return list<int> */
    public static function minutes(string $key, string $default): array
    {
        return collect(explode(',', (string) setting($key, $default)))->map(fn ($m) => (int) trim($m))->filter(fn ($m) => $m > 0 && $m <= 1440)->unique()->sortDesc()->values()->all();
    }

    /** Who should hear about this date: live bookings with a usable email that are not paused or all no-shows. */
    public static function recipients(TourDeparture $departure): Collection
    {
        return Booking::with(['customer', 'passengers'])->where('tour_departure_id', $departure->id)->where('status', '!=', 'cancelled')->get()
            ->filter(fn (Booking $b) => !Messages::ineligible($b))
            ->reject(fn (Booking $b) => $b->passengers->isNotEmpty() && $b->passengers->every(fn ($p) => $p->attendance_status === 'no_show'))
            ->values();
    }

    /** Build the plan from the tour itinerary (only when the date has none yet). Times are the tour's local times on the trip dates. */
    public static function prepare(TourDeparture $departure, User $by): int
    {
        if ($departure->stops()->exists()) {
            return 0;
        }
        $departure->loadMissing('tour.itineraryDays.items.translations');
        $start = Carbon::parse($departure->departs_at->toDateString(), self::tz()); // the trip's own date (wall clock)
        $at = fn (int $day, ?string $time) => $time ? Carbon::parse($start->copy()->addDays($day - 1)->toDateString().' '.$time, self::tz())->utc() : null;
        $n = 0;
        foreach ($departure->tour?->itineraryDays ?? [] as $day) {
            foreach ($day->items as $item) {
                $arrive = $at($day->day_number, $item->arrival_time);
                $return = $item->departure_time ? $at($day->day_number, $item->departure_time) : ($arrive && $item->duration_minutes ? $arrive->copy()->addMinutes($item->duration_minutes) : null);
                DepartureStop::create([
                    'tour_departure_id' => $departure->id, 'tour_itinerary_item_id' => $item->id, 'day_number' => $day->day_number, 'sort_order' => ++$n,
                    'name' => mb_substr((string) ($item->location_name ?: 'Stop '.$n), 0, 150), 'arrive_at' => $arrive, 'return_at' => $return,
                    'map_url' => $item->map_url, 'updated_by' => $by->id,
                ]);
            }
        }
        Activity::record('day_plan_prepared', $departure, ['stops' => $n]);

        return $n;
    }

    /**
     * Change a stop time on the day. Logs old/new/who/why, cancels reminders that were about the old time,
     * and (if $notify) tells every guest at once. Returns the change.
     */
    public static function changeTime(DepartureStop $stop, string $field, ?Carbon $new, User $by, ?string $reason, bool $notify): DepartureStopChange
    {
        return DB::transaction(function () use ($stop, $field, $new, $by, $reason, $notify) {
            $old = $stop->{$field};
            $stop->forceFill([$field => $new, 'updated_by' => $by->id])->save();
            $change = DepartureStopChange::create(['departure_stop_id' => $stop->id, 'field' => $field, 'old_value' => $old, 'new_value' => $new, 'reason' => $reason, 'changed_by' => $by->id]);
            self::cancelQueuedReminders($stop, 'The time changed before this reminder went out.');
            Activity::record('stop_time_changed', $stop->departure, ['stop' => $stop->name, DepartureStopChange::FIELDS[$field] => [self::fmt($old), self::fmt($new)], 'reason' => $reason]);
            if ($notify && $new) {
                $change->forceFill(['notified' => true, 'recipients' => self::notifyChange($stop, $change)])->save();
            }
            self::tellTeam($stop->departure, $stop->name.': '.strtolower(DepartureStopChange::FIELDS[$field]).' '.(self::fmt($old) ?: 'not set').' → '.(self::fmt($new) ?: 'not set').($reason ? " ({$reason})" : ''), $by);

            return $change;
        });
    }

    public static function cancelStop(DepartureStop $stop, User $by, ?string $reason): DepartureStopChange
    {
        $stop->forceFill(['is_cancelled' => true, 'updated_by' => $by->id])->save();
        self::cancelQueuedReminders($stop, 'The stop was cancelled.');
        Activity::record('stop_cancelled', $stop->departure, ['stop' => $stop->name, 'reason' => $reason]);
        self::tellTeam($stop->departure, $stop->name.' was cancelled'.($reason ? " ({$reason})" : ''), $by);

        return DepartureStopChange::create(['departure_stop_id' => $stop->id, 'field' => 'cancelled', 'old_value' => $stop->arrive_at, 'reason' => $reason, 'changed_by' => $by->id]);
    }

    /**
     * Sprint note 34: any change to the day plan is told to the tour leader(s) of the date and to the super
     * admins (not to whoever made it). Only for dates that have not ended. Returns how many people were emailed.
     */
    public static function tellTeam(TourDeparture $departure, string $what, User $by, string $title = 'Day plan changed'): int
    {
        $departure->loadMissing('tour.translations');
        if (TripTime::instant($departure->returns_at ?? $departure->departs_at)->endOfDay()->isPast()) {
            return 0;
        }
        $leaders = User::whereIn('id', $departure->staff()->where('role', 'leader')->pluck('user_id'))->get();
        try {
            $admins = User::role('superadmin')->get();
        } catch (\Spatie\Permission\Exceptions\RoleDoesNotExist) {
            $admins = collect();
        }
        $people = $leaders->merge($admins)->unique('id')->reject(fn (User $u) => $u->id === $by->id || blank($u->email));
        $trip = trim(($departure->tour?->name ?? 'Trip').' — '.$departure->departs_at->format('D, M j, Y'));
        $key = 'plan-change:'.$departure->id.':'.md5($what.microtime());
        Alerts::raise('trip_plan_changed', $key, $title.': '.$trip, mb_substr($what, 0, 200).' · by '.$by->name, route('trip-plan.show', $departure), $departure);
        $site = (string) setting('site_name', 'DreamTour');
        foreach ($people as $u) {
            $body = "Hello {$u->name},\n\nA trip you lead or oversee has changed.\n\nTrip: {$trip}\nChange: {$what}\nChanged by: {$by->name}\n\n"
                ."Open the day plan: ".route('trip-plan.show', $departure)."\n\nThank you,\n{$site}";
            Messages::queueTo($u->email, $u->name, $title.' — '.$trip, $body, 'trip_plan_team', $by, null, $key.':'.$u->id);
        }

        return $people->count();
    }

    private static function cancelQueuedReminders(DepartureStop $stop, string $why): void
    {
        Message::where('source', 'like', 'reminder:stop:'.$stop->id.':%')->where('status', 'queued')->update(['status' => 'cancelled', 'failure_reason' => $why]);
    }

    private static function notifyChange(DepartureStop $stop, DepartureStopChange $change): int
    {
        $template = MessageTemplate::where('key', 'stop_timing')->where('is_active', true)->first();
        if (!$template) {
            return 0;
        }
        $extra = self::stopVars($stop) + [
            'Old Time' => self::fmt($change->old_value) ?: 'not set',
            'New Time' => self::fmt($change->new_value),
            'Time Label' => $change->field === 'arrive_at' ? 'arrival' : 'the bus leaves',
        ];
        $n = 0;
        foreach (self::recipients($stop->departure) as $booking) {
            if (Messages::queue($booking, $template, 'stop_change:'.$change->id, extra: $extra, dedupeKey: 'stop_change:'.$change->id.':'.$booking->id)) {
                $n++;
            }
        }

        return $n;
    }

    /** @return array<string, string> */
    private static function stopVars(DepartureStop $stop): array
    {
        return [
            'Stop Name' => $stop->name,
            'Meeting Place' => $stop->meeting_place ?: 'the bus',
            'Return Time' => self::fmt($stop->return_at),
            'Stop Instructions' => (string) $stop->instructions,
        ];
    }

    public static function fmt(?Carbon $at): string
    {
        return $at ? $at->copy()->timezone(self::tz())->format('g:i A') : '';
    }

    /**
     * Queue the reminders whose moment is now (run every minute by the scheduler). Returns how many were queued.
     */
    public static function sendDue(?Carbon $now = null): int
    {
        $now = ($now ?? now())->copy();
        $queued = 0;
        $departures = TourDeparture::with(['stops'])->where('trip_alerts_on', true)
            ->whereBetween('departs_at', [$now->copy()->subDays(14), $now->copy()->addDay()])->get();
        $due = fn (?Carbon $time, int $minutes) => $time && $now->betweenIncluded($time->copy()->subMinutes($minutes), $time->copy()->subMinutes($minutes)->addMinutes(self::SEND_WINDOW_MINUTES));

        foreach ($departures as $departure) {
            $recipients = null;
            $who = function () use (&$recipients, $departure) { return $recipients ??= self::recipients($departure); };

            if ($template = MessageTemplate::where(['key' => 'departure_reminder', 'is_active' => true])->first()) {
                foreach (self::minutes('trip_departure_reminder_minutes', '120') as $m) {
                    if ($due(TripTime::instant($departure->departs_at), $m)) {
                        foreach ($who() as $b) {
                            $queued += (int) (bool) Messages::queue($b, $template, 'reminder:departure:'.$departure->id.':'.$m, dedupeKey: 'trip:dep:'.$departure->id.':'.$m.':'.TripTime::instant($departure->departs_at)->timestamp.':'.$b->id);
                        }
                    }
                }
            }
            if ($template = MessageTemplate::where(['key' => 'return_reminder', 'is_active' => true])->first()) {
                foreach ($departure->stops->where('is_cancelled', false)->whereNotNull('return_at') as $stop) {
                    $recentChange = DepartureStopChange::where('departure_stop_id', $stop->id)->where('notified', true)->where('created_at', '>=', $now->copy()->subMinutes(self::QUIET_AFTER_CHANGE_MINUTES))->exists();
                    foreach (self::minutes('trip_return_reminder_minutes', '30,15') as $m) {
                        if ($recentChange || !$due($stop->return_at, $m)) {
                            continue;
                        }
                        foreach ($who() as $b) {
                            $queued += (int) (bool) Messages::queue($b, $template, 'reminder:stop:'.$stop->id.':'.$m, extra: self::stopVars($stop), dedupeKey: 'trip:ret:'.$stop->id.':'.$m.':'.$stop->return_at->timestamp.':'.$b->id);
                        }
                    }
                }
            }
        }

        return $queued;
    }

    /** For the leader's phone: the stop now or next, the next time the bus leaves, and who is still missing. */
    public static function nextUp(TourDeparture $departure, ?Carbon $now = null): array
    {
        $now ??= now();
        $stops = $departure->stops->where('is_cancelled', false);
        $current = $stops->first(fn ($s) => $s->arrive_at && $s->arrive_at->lte($now) && $s->return_at && $s->return_at->gt($now));
        $next = $stops->first(fn ($s) => $s->arrive_at && $s->arrive_at->gt($now));
        $leaves = TripTime::instant($departure->departs_at);
        $bus = $leaves->gt($now) ? ['label' => 'Trip leaves', 'at' => $leaves]
            : (($s = $stops->filter(fn ($s) => $s->return_at && $s->return_at->gt($now))->sortBy('return_at')->first()) ? ['label' => 'Bus leaves '.$s->name, 'at' => $s->return_at] : null);

        return ['current' => $current, 'next' => $next, 'bus' => $bus];
    }
}
