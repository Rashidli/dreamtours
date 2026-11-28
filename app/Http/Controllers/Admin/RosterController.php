<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\TourDeparture;
use App\Support\Attendance;
use App\Support\Roster;
use App\Support\RosterExport;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** The office passenger list of one departure, its exports, and check-in marks from any trip page. */
class RosterController extends Controller
{
    public function index(Request $request, TourDeparture $departure): Response|\Illuminate\View\View
    {
        abort_unless($request->user()->can('list-bookings'), 403);
        $f = $this->filters($request);
        $all = Roster::all($departure);
        abort_unless($departure->tour, 404, 'The tour of this departure no longer exists.');
        $stops = Roster::stops($departure, $all);
        $rows = Roster::filter($all, $f, $stops, $request->user());
        if ($format = $request->query('export')) {
            abort_unless(in_array($format, RosterExport::FORMATS, true), 404);

            return RosterExport::download($departure, $rows, Roster::columns($request->user(), office: true), $format);
        }

        return view('admin.tours.passengers', [
            'departure' => $departure, 'all' => $all, 'rows' => $rows, 'stops' => $stops, 'f' => $f,
            'meals' => $all->pluck('passenger.meal_selection')->filter()->unique()->sort()->values(),
            'cancelled' => $departure->bookings->where('status', 'cancelled'),
            'canMark' => Attendance::canMark($request->user(), $departure),
        ]);
    }

    /**
     * One check-in mark. The page script sends it with fetch (Accept: application/json) and gets the new state back;
     * marks made without signal arrive later with client_id (resends count once), client_at (the tap time)
     * and base (the status the phone showed), see Attendance::apply().
     */
    public function attendance(Request $request, TourDeparture $departure, BookingPassenger $passenger): RedirectResponse|JsonResponse
    {
        $passenger->loadMissing('booking');
        abort_unless($passenger->booking?->tour_departure_id === $departure->id && $passenger->booking->status !== 'cancelled', 404);
        abort_unless(Attendance::canMark($request->user(), $departure), 403);
        $states = array_merge(array_keys(Attendance::STATUSES), ['expected']);
        $data = $request->validate([
            'status' => ['required', Rule::in($states)],
            'note' => ['nullable', 'string', 'max:255'],
            'client_id' => ['nullable', 'uuid'],
            'client_at' => ['nullable', 'date'],
            'base' => ['nullable', Rule::in($states)],
            'size' => ['nullable', Rule::in(['', 'btn-sm'])],
        ]);
        $status = $data['status'] === 'expected' ? null : $data['status'];
        // A tap time is trusted for up to three days back (a trip without signal), never in the future.
        $at = filled($data['client_at'] ?? null) ? Carbon::parse($data['client_at']) : null;
        $at = $at && $at->between(now()->subDays(3), now()) ? $at : null;
        $base = isset($data['base']) ? ($data['base'] === 'expected' ? '' : $data['base']) : null;
        try {
            $out = Attendance::apply($passenger, $status, $request->user(), filled($data['note'] ?? null) ? $data['note'] : null, $at, $data['client_id'] ?? null, $base);
        } catch (UniqueConstraintViolationException) {
            $out = ['result' => 'duplicate']; // the same offline mark arrived twice at once
        }
        $passenger->refresh()->load('attendanceBy');
        $name = trim("{$passenger->first_name} {$passenger->last_name}");
        $message = $out['message'] ?? "$name: ".Attendance::label($passenger->attendance_status).'.';

        if ($request->expectsJson()) {
            return response()->json([
                'result' => $out['result'],
                'message' => $message,
                'status' => $passenger->attendance_status ?? 'expected',
                'html' => view('admin.roster._mark', ['p' => $passenger, 'departure' => $departure, 'canMark' => true, 'size' => $data['size'] ?? 'btn-sm'])->render(),
            ]);
        }

        return redirect()->to(url()->previous().'#p-'.$passenger->id)->with($out['result'] === 'conflict' ? 'warning' : 'message', $message);
    }

    /** @return array<string, mixed> */
    public static function filters(Request $request): array
    {
        return $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'pickup' => ['nullable', 'integer'],
            'vehicle' => ['nullable', 'integer'],
            'attendance' => ['nullable', Rule::in(array_keys(Roster::ATTENDANCE_FILTERS))],
            'meal' => ['nullable', 'string', 'max:100'],
            'booking_status' => ['nullable', Rule::in(array_keys(Booking::STATUSES))],
            'sort' => ['nullable', Rule::in(array_keys(Roster::SORTS))],
        ]);
    }
}
