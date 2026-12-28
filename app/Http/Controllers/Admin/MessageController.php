<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\TourDeparture;
use App\Support\Activity;
use App\Support\Messages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Message centre (CRM §14): the log of every message, sending to one or many bookings, resend and pause. */
class MessageController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:list-messages');
        $this->middleware('permission:send-messages')->except('index');
    }

    public function index(Request $request): View
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(Message::STATUSES))],
            'source' => ['nullable', Rule::in(['manual', 'rule', 'system', 'resend', 'campaign', 'stop_change', 'reminder', 'invoice'])],
            'booking' => ['nullable', 'integer'],
            'departure' => ['nullable', 'integer'],
        ]);
        $query = Message::query()->with(['booking:id,reference,tour_departure_id', 'creator:id,name', 'departure.tour.translations'])
            ->when($f['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w->where('recipient', 'like', "%$term%")->orWhere('recipient_name', 'like', "%$term%")->orWhere('subject', 'like', "%$term%")->orWhereHas('booking', fn ($b) => $b->where('reference', 'like', "%$term%"))))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($f['source'] ?? null, fn ($q, $s) => $q->where('source', 'like', $s.'%'))
            ->when($f['booking'] ?? null, fn ($q, $id) => $q->where('booking_id', $id))
            ->when($f['departure'] ?? null, fn ($q, $id) => $q->where('tour_departure_id', $id));
        $counts = Message::query()->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');

        return view('admin.messages.index', [
            'messages' => $query->latest('id')->paginate(30)->withQueryString(),
            'f' => $f,
            'counts' => $counts,
            'logOnly' => config('mail.default') === 'log',
        ]);
    }

    /** Pick bookings (one departure, or ids from a list) and a template, then send. */
    public function compose(Request $request): View
    {
        $data = $request->validate(['departure' => ['nullable', 'integer'], 'bookings' => ['nullable', 'array'], 'bookings.*' => ['integer'], 'template' => ['nullable', 'string']]);
        $departure = isset($data['departure']) ? TourDeparture::with('tour.translations')->findOrFail($data['departure']) : null;
        $bookings = Booking::query()->with(['customer', 'tour.translations', 'departure'])
            ->when($departure, fn ($q) => $q->where('tour_departure_id', $departure->id))
            ->when(!$departure, fn ($q) => $q->whereIn('id', $data['bookings'] ?? [0]))
            ->orderBy('last_name')->orderBy('first_name')->get();
        // Trip-day templates need a stop; they are sent from the day plan, not from here.
        $templates = MessageTemplate::where('is_active', true)->where('channel', 'email')->whereNotIn('key', Messages::STOP_TEMPLATES)->orderBy('name')->get();
        $template = $templates->firstWhere('key', $data['template'] ?? 'general') ?? $templates->first();

        return view('admin.messages.compose', compact('departure', 'bookings', 'templates', 'template'));
    }

    /** The message as the first chosen booking would receive it, and who would be left out. */
    public function preview(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $template = MessageTemplate::findOrFail($data['template_id']);
        $bookings = Booking::with('customer')->whereIn('id', $data['bookings'])->get();
        $first = $bookings->first(fn ($b) => !Messages::ineligible($b, $template));
        $vars = $first ? Messages::variables($first) : null;

        return response()->json([
            'to' => $first ? trim($first->first_name.' '.$first->last_name).' <'.$first->email.'>' : null,
            'subject' => $vars ? Messages::render($data['subject'], $vars) : null,
            'body' => $vars ? Messages::render($data['body'], $vars) : null,
            'unknown' => Messages::unknownVariables($data['subject'].' '.$data['body']),
            'skipped' => $bookings->mapWithKeys(fn ($b) => [$b->id => Messages::ineligible($b, $template)])->filter(),
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $template = MessageTemplate::findOrFail($data['template_id']);
        if ($unknown = Messages::unknownVariables($data['subject'].' '.$data['body'])) {
            return back()->withInput()->withErrors(['body' => 'Unknown variable: {'.implode('}, {', $unknown).'}. Pick one from the list.']);
        }
        $queued = 0;
        $skipped = [];
        foreach (Booking::with('customer')->whereIn('id', $data['bookings'])->get() as $booking) {
            if ($why = Messages::ineligible($booking, $template)) {
                $skipped[] = $booking->reference.' ('.$why.')';

                continue;
            }
            Messages::queue($booking, $template, 'manual', $request->user(), $data['subject'], $data['body']);
            Activity::record('message_queued', $booking, ['template' => $template->name]);
            $queued++;
        }
        $redirect = redirect()->route('messages.index', isset($data['departure']) ? ['departure' => $data['departure']] : [])
            ->with('message', $queued.' '.str('message')->plural($queued).' queued.');

        return $skipped ? $redirect->with('warning', 'Not sent to '.implode(', ', $skipped).'.') : $redirect;
    }

    public function resend(Request $request, Message $message): RedirectResponse
    {
        abort_unless($message->booking_id || filter_var($message->recipient, FILTER_VALIDATE_EMAIL), 404);
        abort_if(in_array($message->status, ['queued', 'cancelled'], true), 422, 'This message is still waiting to be sent.');
        Messages::resend($message, $request->user());

        return back()->with('message', 'Sent again to '.$message->recipient.'.');
    }

    /** Stop (or allow again) all automatic and manual messages for one booking. */
    public function pause(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->can('edit-bookings'), 403);
        $paused = !$booking->messages_paused_at;
        $booking->forceFill(['messages_paused_at' => $paused ? now() : null])->saveQuietly();
        Activity::record($paused ? 'messages_paused' : 'messages_resumed', $booking);

        return back()->with('message', $paused ? 'Messages paused for '.$booking->reference.': no reminders or messages will be sent.' : 'Messages allowed again for '.$booking->reference.'.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'template_id' => ['required', 'integer', 'exists:message_templates,id'],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:10000'],
            'bookings' => ['required', 'array', 'min:1', 'max:500'],
            'bookings.*' => ['integer'],
            'departure' => ['nullable', 'integer'],
        ], ['bookings.required' => 'Choose at least one booking.']);
    }
}
