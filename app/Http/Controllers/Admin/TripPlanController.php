<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DepartureStop;
use App\Models\DepartureStopChange;
use App\Models\Message;
use App\Models\Setting;
use App\Models\TourDeparture;
use App\Support\Activity;
use App\Support\Attendance;
use App\Support\Roster;
use App\Support\TripDay;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The day plan of one departure (CRM §13), for the office and the leader on the trip (same page, phone-friendly). */
class TripPlanController extends Controller
{
    private function canView(Request $request, TourDeparture $departure): bool
    {
        return $request->user()->can('list-bookings') || ($request->user()->can('list-assigned-departures') && $departure->hasStaff($request->user()));
    }

    private function canEdit(Request $request, TourDeparture $departure): bool
    {
        return $request->user()->can('edit-trip-times') && ($request->user()->can('list-bookings') || $departure->hasStaff($request->user()));
    }

    private function authorizeEdit(Request $request, TourDeparture $departure): void
    {
        abort_unless($this->canEdit($request, $departure), 403);
    }

    public function show(Request $request, TourDeparture $departure): View
    {
        abort_unless($this->canView($request, $departure), 403);
        abort_unless($departure->tour, 404, 'The tour of this departure no longer exists.');
        $departure->load(['tour.translations', 'stops.changes.user:id,name']);
        $changes = DepartureStopChange::with(['stop:id,name', 'user:id,name'])->whereIn('departure_stop_id', $departure->stops->pluck('id'))->latest('id')->get();
        $sent = Message::where('source', 'like', 'stop_change:%')->whereIn('source', $changes->map(fn ($c) => 'stop_change:'.$c->id))
            ->selectRaw('source, status, count(*) n')->groupBy('source', 'status')->get()->groupBy('source');

        return view('admin.trip-plan.show', [
            'departure' => $departure,
            'next' => TripDay::nextUp($departure),
            'missing' => Attendance::counts(Roster::all($departure)->pluck('passenger'))['missing'],
            'changes' => $changes,
            'sent' => $sent,
            'canEdit' => $this->canEdit($request, $departure),
            'office' => $request->user()->can('list-bookings'),
            'recipients' => TripDay::recipients($departure)->count(),
            'returnMinutes' => TripDay::minutes('trip_return_reminder_minutes', '30,15'),
            'departureMinutes' => TripDay::minutes('trip_departure_reminder_minutes', '120'),
            'tz' => TripDay::tz(),
        ]);
    }

    public function prepare(Request $request, TourDeparture $departure): RedirectResponse
    {
        $this->authorizeEdit($request, $departure);
        $n = TripDay::prepare($departure, $request->user());
        if (!$n) {
            return back()->with('warning', 'This tour has no itinerary stops. Add stops by hand below.');
        }
        // Itinerary times are the tour's usual times; warn when they do not fit this date's departure time.
        $early = $departure->stops()->whereNotNull('arrive_at')->where('arrive_at', '<', \App\Support\TripTime::instant($departure->departs_at))->count();

        return back()->with('message', "Day plan made from the tour itinerary: $n stops.")
            ->with($early ? 'warning' : 'info', $early ? "$early ".str('stop')->plural($early).' start before this date leaves at '.$departure->departs_at->format('g:i A').' — check and change those times.' : 'Check the times before the trip.');
    }

    /** Add a stop, or edit its details (name, place, notes) — times are changed with changeTime so guests can be told. */
    public function saveStop(Request $request, TourDeparture $departure, ?DepartureStop $stop = null): RedirectResponse
    {
        $this->authorizeEdit($request, $departure);
        abort_if($stop && $stop->tour_departure_id !== $departure->id, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'meeting_place' => ['nullable', 'string', 'max:200'],
            'instructions' => ['nullable', 'string', 'max:2000'],
            'leader_notes' => ['nullable', 'string', 'max:2000'],
            'map_url' => ['nullable', 'url', 'max:500'],
            'day_number' => ['nullable', 'integer', 'min:1', 'max:60'],
            'arrive' => [$stop ? 'prohibited' : 'nullable', 'date_format:Y-m-d\TH:i'],
            'return' => [$stop ? 'prohibited' : 'nullable', 'date_format:Y-m-d\TH:i', 'after_or_equal:arrive'],
        ]);
        $fields = collect($data)->only(['name', 'meeting_place', 'instructions', 'leader_notes', 'map_url'])->all() + ['updated_by' => $request->user()->id];
        if ($stop) {
            $stop->update($fields);
            if ($stop->wasChanged(['name', 'meeting_place', 'instructions', 'map_url'])) {
                TripDay::tellTeam($departure, $stop->name.': '.implode(', ', array_map(fn ($f) => str_replace('_', ' ', $f), array_keys(array_intersect_key($stop->getChanges(), array_flip(['name', 'meeting_place', 'instructions', 'map_url']))))).' updated', $request->user());
            }
        } else {
            DepartureStop::create($fields + [
                'tour_departure_id' => $departure->id,
                'day_number' => $data['day_number'] ?? 1,
                'sort_order' => (int) $departure->stops()->max('sort_order') + 1,
                'arrive_at' => isset($data['arrive']) ? Carbon::parse($data['arrive'], TripDay::tz())->utc() : null,
                'return_at' => isset($data['return']) ? Carbon::parse($data['return'], TripDay::tz())->utc() : null,
            ]);
            TripDay::tellTeam($departure, 'New stop added: '.$data['name'], $request->user());
        }

        return back()->with('message', $stop ? 'Stop saved.' : 'Stop added.');
    }

    public function changeTime(Request $request, TourDeparture $departure, DepartureStop $stop): RedirectResponse
    {
        $this->authorizeEdit($request, $departure);
        abort_if($stop->tour_departure_id !== $departure->id || $stop->is_cancelled, 404);
        $data = $request->validate([
            'field' => ['required', Rule::in(['arrive_at', 'return_at'])],
            'time' => ['required', 'date_format:Y-m-d\TH:i'],
            'reason' => ['nullable', 'string', 'max:255'],
            'notify' => ['nullable', 'boolean'],
        ]);
        $new = Carbon::parse($data['time'], TripDay::tz())->utc();
        if ($stop->{$data['field']} && $stop->{$data['field']}->equalTo($new)) {
            return back()->with('warning', 'That is the same time — nothing changed.');
        }
        $change = TripDay::changeTime($stop, $data['field'], $new, $request->user(), $data['reason'] ?? null, $request->boolean('notify'));

        return back()->with('message', $stop->name.': '.strtolower(DepartureStopChange::FIELDS[$data['field']]).' now '.TripDay::fmt($new).'.'.($change->notified ? ' '.$change->recipients.($change->recipients === 1 ? ' guest is' : ' guests are').' being told.' : ' Guests were not messaged — tell them on the bus.'));
    }

    public function cancelStop(Request $request, TourDeparture $departure, DepartureStop $stop): RedirectResponse
    {
        $this->authorizeEdit($request, $departure);
        abort_if($stop->tour_departure_id !== $departure->id, 404);
        TripDay::cancelStop($stop, $request->user(), $request->input('reason'));

        return back()->with('message', $stop->name.' is cancelled; its reminders will not go out.');
    }

    public function alerts(Request $request, TourDeparture $departure): RedirectResponse
    {
        abort_unless($request->user()->can('list-bookings') && $this->canEdit($request, $departure), 403);
        $departure->forceFill(['trip_alerts_on' => !$departure->trip_alerts_on])->save();
        Activity::record($departure->trip_alerts_on ? 'trip_alerts_on' : 'trip_alerts_off', $departure);

        return back()->with('message', $departure->trip_alerts_on ? 'Trip alerts are on for this date.' : 'Trip alerts are off for this date.');
    }

    public function settings(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('edit-settings'), 403);
        $data = $request->validate(['return' => ['required', 'string', 'max:40', 'regex:/^\s*\d{1,4}(\s*,\s*\d{1,4})*\s*$/'], 'departure' => ['required', 'string', 'max:40', 'regex:/^\s*\d{1,4}(\s*,\s*\d{1,4})*\s*$/']], ['regex' => 'Write minutes as numbers separated by commas, e.g. 30, 15.']);
        Setting::set('trip_return_reminder_minutes', preg_replace('/\s+/', '', $data['return']));
        Setting::set('trip_departure_reminder_minutes', preg_replace('/\s+/', '', $data['departure']));

        return back()->with('message', 'Reminder times saved.');
    }
}
