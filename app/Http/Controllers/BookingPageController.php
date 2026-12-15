<?php

namespace App\Http\Controllers;

use App\Support\RegistrationLinks;
use App\Http\Controllers\Concerns\SharesFrontLayout;
use App\Models\Booking;
use App\Models\LegalDocument;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Support\BookingAttempts;
use App\Support\BookingMail;
use App\Support\BookingMoney;
use App\Support\Leads;
use App\Support\BookingQuote;
use App\Support\CountryCodes;
use App\Support\DepartureCalendar;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The step-by-step tour booking: date in a calendar and travellers → passenger names,
 * pickup points and meals → contact and WhatsApp → extras → deposit, payment proof,
 * policies and waiver → review → confirm. Nothing is saved until the final confirmation.
 */
class BookingPageController extends Controller
{
    use SharesFrontLayout;

    public function create(Request $request, string $slug): View|RedirectResponse
    {
        if ($moved = \App\Models\TourSlugRedirect::redirectFor($slug, 'front.tours.book')) {
            return $moved;
        }
        $tour = $this->tour($slug);

        // A private registration link (CRM §18) opened in this browser: the form is for that one date only,
        // also on private tours. A link that ran out is dropped and the normal booking page shows.
        $link = RegistrationLinks::fromSession($request, $tour->id);
        if ($link && ($problem = RegistrationLinks::problem($link, submitting: true))) {
            $request->session()->forget(RegistrationLinks::SESSION);
            session()->now('warning', $problem);
            $link = null;
        }
        if ($link) {
            $tour->setRelation('departures', $tour->departures->where('id', $link->tour_departure_id)->values());
        }

        if ((!$link && $tour->is_private) || !$tour->departures->contains(fn (TourDeparture $d) => $d->is_bookable)) {
            return redirect()->route('front.tours.show', $slug)->with('message', 'This tour has no open dates right now — ask us and we will tell you when booking opens.');
        }

        $pickupPoints = $tour->departures->flatMap(fn (TourDeparture $d) => $d->availablePickupPoints())->unique('id')->values();
        $requested = $tour->departures->first(fn (TourDeparture $d) => $d->id === $request->integer('departure') && $d->is_bookable);

        return view('front.pages.tour-booking', [
            'tour' => $tour,
            'pickupPoints' => $pickupPoints,
            'countries' => CountryCodes::all(),
            'calendarDepartures' => DepartureCalendar::payload($tour->departures),
            'selectedDepartureId' => $requested?->id ?? $tour->departures->first(fn (TourDeparture $d) => $d->is_bookable)?->id,
            'departuresPayload' => $tour->departures->filter(fn (TourDeparture $d) => $d->is_bookable)->map(fn (TourDeparture $d) => [
                'id' => $d->id,
                'label' => DepartureCalendar::range($d),
                'time' => $d->departs_at->format('g:i A'),
                'currency' => $d->currency,
                'seats' => $d->available_seats,
                'prices' => $d->fares()->map(fn ($p) => ['code' => $p->code, 'label' => $p->label, 'price' => (float) $p->price, 'occupancy' => $p->occupancy])->values(),
                'basePrice' => (float) $d->price,
                'fullOnly' => self::fullPaymentOnly($tour, $d),
                'balanceDays' => self::balanceDueDays($tour),
                'date' => \App\Support\InstalmentPlan::departureDate($d)->toDateString(),
                'buses' => $d->busAvailability(),
                'balanceDue' => \App\Support\TripTime::instant($d->departs_at)->subDays(self::balanceDueDays($tour))->timezone(\App\Support\TripTime::tz())->format('M j, Y'),
                'pickups' => $d->availablePickupPoints()->pluck('id')->map(fn ($id) => (string) $id)->values(),
            ])->values(),
            'agreements' => $this->agreements($tour),
            'registrationLink' => $link ? [
                'until' => ($link->opened_at ?? now())->copy()->addMinutes(RegistrationLinks::graceMinutes())->timezone(\App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE),
                'prefill' => $link->customer ? ['email' => $link->customer->email, 'passengers' => [['first_name' => $link->customer->first_name, 'last_name' => $link->customer->last_name]]] : [],
            ] : null,
        ] + $this->layoutData());
    }

    /**
     * Sprint notes 13/17: the form reports the contact details once the customer gets past the Contact step,
     * so a registration that stops later is not lost (see BookingAttempts).
     */
    /** Full waiver for one tour on its own page: the central Waiver plus the tour's own waiver, if any. */
    public function waiver(string $slug): View|RedirectResponse
    {
        if ($moved = \App\Models\TourSlugRedirect::redirectFor($slug, 'front.tours.waiver')) {
            return $moved;
        }
        $tour = $this->tour($slug);
        $central = LegalDocument::publishedByKey()->get('waiver');
        abort_unless($central || $tour->hasWaiver(), 404);

        return view('front.pages.tour-waiver', array_merge(app(FrontPageController::class)->globals(), ['frontendData' => [], 'tour' => $tour, 'central' => $central]));
    }

    public function progress(Request $request, string $slug): \Illuminate\Http\Response
    {
        $request->validate(['submission_token' => ['required', 'string', 'max:64'], 'stage' => ['required', 'string', 'max:60'], 'email' => ['nullable', 'string', 'max:255'], 'phone' => ['nullable', 'string', 'max:50'], 'tour_departure_id' => ['nullable', 'integer'], 'guests' => ['nullable', 'integer', 'min:1', 'max:100']]);
        if (!Booking::where('submission_token', $request->input('submission_token'))->exists()) {
            BookingAttempts::touch($request, $this->tour($slug), (string) $request->input('stage'));
        }

        return response()->noContent();
    }

    public function store(Request $request, string $slug): RedirectResponse
    {
        BookingAttempts::touch($request, $this->tour($slug), 'Pressed Confirm and Submit');
        try {
            $response = $this->submit($request, $slug);
        } catch (ValidationException $e) {
            BookingAttempts::failed($request, $e);
            throw $e;
        }
        if ($booking = Booking::where('submission_token', (string) $request->input('submission_token'))->first()) {
            BookingAttempts::completed($booking);
        }

        return $response;
    }

    private function submit(Request $request, string $slug): RedirectResponse
    {
        $tour = $this->tour($slug);

        // A second click or a resent form must not create a second booking.
        if ($request->filled('submission_token') && ($existing = Booking::where('submission_token', $request->input('submission_token'))->first())) {
            return $this->thankYouRedirect($existing);
        }

        // Registration link (CRM §18): checked again now — the date must be the link's, and one live booking per email.
        $link = RegistrationLinks::fromSession($request, $tour->id);
        if ($link) {
            if ($problem = RegistrationLinks::problem($link, submitting: true)) {
                $request->session()->forget(RegistrationLinks::SESSION);
                throw ValidationException::withMessages(['registration_link' => $problem]);
            }
            if ($request->integer('tour_departure_id') !== $link->tour_departure_id) {
                throw ValidationException::withMessages(['tour_departure_id' => 'This registration link is for another date.']);
            }
            if ($request->filled('email') && RegistrationLinks::duplicate($link->departure, (string) $request->input('email'))) {
                throw ValidationException::withMessages(['email' => 'A booking with this email already exists for this date. Please contact us if you need to change it.']);
            }
        } elseif ($tour->is_private) {
            abort(404);
        }

        $departure = $tour->departures->firstWhere('id', $request->integer('tour_departure_id'));
        $pickupIds = $departure ? $departure->availablePickupPoints()->pluck('id')->all() : [];
        $meals = $tour->mealChoices();
        $agreements = $this->agreements($tour);

        $data = $request->validate([
            'submission_token' => ['required', 'string', 'max:64'],
            'tour_departure_id' => ['required', 'integer'],
            'selections' => ['required', 'array'],
            'selections.*' => ['nullable', 'integer', 'min:0', 'max:50'],
            'passengers' => ['required', 'array', 'min:1', 'max:100'],
            'passengers.*.first_name' => ['required', 'string', 'max:100'],
            'passengers.*.last_name' => ['required', 'string', 'max:100'],
            'passengers.*.date_of_birth' => ['nullable', 'date', 'before:today'],
            'passengers.0.date_of_birth' => ['required', 'date', 'before:today'],
            'passengers.*.is_child' => ['nullable', 'boolean'],
            'passengers.*.pickup_point_id' => ['required', 'integer', Rule::in($pickupIds ?: [0])],
            // Infants do not choose a meal.
            'passengers.*.meal_selection' => $meals ? ['required_unless:passengers.*.price_code,infant', 'nullable', 'string', Rule::in($meals)] : ['nullable', 'string', 'max:100'],
            'passengers.*.price_code' => ['nullable', 'string', 'max:20'],
            'passengers.*.phone' => ['nullable', 'string', 'max:30'],
            'payment_choice' => ['nullable', Rule::in(['deposit', 'full', 'instalment'])],
            'payment_plan_seen' => ['nullable', 'string', 'max:5000'],
            'roommate_request' => ['nullable', 'string', 'max:1000'],
            'phone' => ['required', 'string', 'max:30'],
            'whatsapp_country' => ['required', 'string', 'size:2'],
            'whatsapp' => ['required', 'string', 'max:30'],
            'email' => ['required', 'email', 'max:255'],
            'emergency_contact_name' => ['required', 'string', 'max:150'],
            'emergency_contact_phone' => ['required', 'string', 'max:30'],
            'meal_selection' => ['nullable', 'string', 'max:100'],
            'special_requests' => ['nullable', 'string', 'max:2000'],
            'food_allergies' => ['nullable', 'string', 'max:1000'],
            'promo_code' => ['nullable', 'string', 'max:50'],
            'payment_proof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,heic,pdf', 'max:10240'],
            'accept_terms' => $agreements['terms'] ? ['accepted'] : ['nullable'],
            'accept_privacy' => $agreements['privacy'] ? ['accepted'] : ['nullable'],
            'accept_waiver' => $agreements['waiver'] ? ['accepted'] : ['nullable'],
            'legal_versions' => ['nullable', 'array'],
            'marketing_consent' => ['nullable', 'boolean'],
        ], [
            'passengers.0.date_of_birth.required' => 'Please enter the date of birth of the main passenger.',
            'passengers.*.pickup_point_id.required' => 'Please choose a pickup point for every passenger.',
            'passengers.*.pickup_point_id.in' => 'Please choose one of the pickup points for this date.',
            'passengers.*.meal_selection.required' => 'Please choose a meal for every passenger.',
            'whatsapp.required' => 'Please enter your WhatsApp number.',
            'payment_proof.required' => 'Please upload a screenshot of your deposit payment.',
            'accept_terms.accepted' => 'Please accept the Terms and Conditions of Booking.',
            'accept_privacy.accepted' => 'Please confirm you have read the Privacy Policy.',
            'accept_waiver.accepted' => 'Please read and accept the waiver for this trip.',
        ]);

        // A document edited while the form was open must be read again before it is accepted.
        foreach ($agreements['documents'] as $doc) {
            $seen = (int) ($data['legal_versions'][$doc->key] ?? 0);
            if ($seen !== $doc->currentVersion->id) {
                throw ValidationException::withMessages(['legal_versions' => "DreamTour has just updated its {$doc->title}. Please review it on the Payment step and accept it again."]);
            }
        }

        $phone = canadian_phone($data['phone']);
        $whatsapp = international_phone(CountryCodes::dial($data['whatsapp_country']), $data['whatsapp']);
        $emergencyPhone = canadian_phone($data['emergency_contact_phone']) ?? $data['emergency_contact_phone'];
        if (!$phone) {
            throw ValidationException::withMessages(['phone' => 'Please enter a valid Canadian phone number, e.g. 416-555-0100.']);
        }
        if (!$whatsapp) {
            throw ValidationException::withMessages(['whatsapp' => 'Please enter a complete WhatsApp number for the selected country.']);
        }
        // Sprint note 14: the emergency contact must be someone else — compared on the digits, so spacing, dashes
        // or a +1 country code do not hide the customer's own number.
        $digits = fn ($v) => substr(preg_replace('/\D+/', '', (string) $v), -10);
        $emergencyDigits = $digits($data['emergency_contact_phone']);
        if (strlen($emergencyDigits) >= 7 && in_array($emergencyDigits, [$digits($data['phone']), $digits($whatsapp)], true)) {
            throw ValidationException::withMessages(['emergency_contact_phone' => 'The emergency contact must be a different person — please enter their phone number, not yours.']);
        }

        $booking = DB::transaction(function () use ($request, $tour, $data, $phone, $whatsapp, $emergencyPhone, $agreements, $link) {
            // Lock the date so two people booking the last seats at once cannot both get them.
            $departure = $tour->departures()->open()->with(['prices', 'pickupPoints', 'tour.pickupPoints'])->lockForUpdate()->find($data['tour_departure_id']);
            if (!$departure || !$departure->is_bookable) {
                throw ValidationException::withMessages(['tour_departure_id' => 'This date is no longer available. Please choose another date.']);
            }

            $quote = BookingQuote::make($tour, $departure, $data['selections'], $data['passengers']);
            if (count($data['passengers']) !== $quote->passengerCount()) {
                throw ValidationException::withMessages(['passengers' => "Please enter the names of all {$quote->passengerCount()} passengers."]);
            }
            if (collect($quote->slots)->every(fn ($slot) => $slot['code'] === 'infant')) {
                throw ValidationException::withMessages(['selections' => 'An infant must travel with an adult — please add at least one adult.']);
            }
            // Sprint note 10: children and infants travel with at least one adult (or senior) passenger.
            $grownUps = collect($quote->slots)->filter(fn ($slot, $i) => !in_array($slot['code'], ['child', 'infant'], true) && empty($data['passengers'][$i]['is_child']));
            if ($grownUps->isEmpty()) {
                throw ValidationException::withMessages(['selections' => 'A child must travel with an adult — please add at least one adult passenger.']);
            }
            // Sprint notes 8/15: deposit or full payment; within the balance deadline only full payment.
            $fullOnly = self::fullPaymentOnly($tour, $departure);
            $choice = $fullOnly ? 'full' : ($data['payment_choice'] ?? 'deposit');
            $dueNow = $choice === 'full' ? $quote->total : $quote->deposit;
            // Monthly instalments (tour settings brief §6): recalculated here from the tour's saved rules; the customer
            // must have seen exactly this plan (a date, traveller or overnight change shows the new plan first).
            $plan = null;
            if ($choice === 'instalment') {
                $plan = \App\Support\InstalmentPlan::make($tour, $departure, $quote->total, $quote->deposit);
                if (!$plan) {
                    throw ValidationException::withMessages(['payment_choice' => 'Monthly instalments are not available for this date. Please choose the deposit or full payment.']);
                }
                $signature = collect($plan['items'])->map(fn ($item) => $item['due_date'].':'.$item['amount'])->implode('|');
                if (($data['payment_plan_seen'] ?? '') !== $signature) {
                    throw ValidationException::withMessages(['payment_choice' => 'Your payment plan has been updated. Please check the new plan on the Payment step and submit again.']);
                }
            }
            if ($departure->available_seats < $quote->seatCount()) {
                throw ValidationException::withMessages(['selections' => "Only {$departure->available_seats} seats are left on this date."]);
            }
            // A child or infant fare must match the passenger's age on the travel date.
            foreach ($quote->slots as $i => $slot) {
                $birth = $data['passengers'][$i]['date_of_birth'] ?? null;
                if ($birth && in_array($slot['code'], ['infant', 'child'], true) && $tour->ageBand(Carbon::parse($birth), $departure->departs_at) !== $slot['code']) {
                    throw ValidationException::withMessages(["passengers.$i.date_of_birth" => 'Passenger '.($i + 1).' is booked as '.$tour->priceLabel($slot['code']).', but the date of birth does not match that age on the travel date.']);
                }
            }

            $lead = $data['passengers'][0];
            $now = now();
            $booking = Booking::create([
                'submission_token' => $data['submission_token'],
                'tour_id' => $tour->id,
                'tour_departure_id' => $departure->id,
                'pickup_point_id' => $lead['pickup_point_id'],
                'type' => $tour->is_cruise ? 'cruise' : 'tour',
                'status' => 'new',
                'first_name' => $lead['first_name'],
                'last_name' => $lead['last_name'],
                'date_of_birth' => $lead['date_of_birth'],
                'phone' => $phone,
                'whatsapp' => $whatsapp,
                'email' => $data['email'],
                'emergency_contact_name' => $data['emergency_contact_name'],
                'emergency_contact_phone' => $emergencyPhone,
                'participant_count' => $quote->passengerCount(),
                'seat_count' => $quote->seatCount(),
                'roommate_request' => $data['roommate_request'] ?? null,
                'meal_selection' => $data['meal_selection'] ?? null,
                'special_requests' => $data['special_requests'] ?? null,
                'food_allergies' => $data['food_allergies'] ?? null,
                'promo_code' => $data['promo_code'] ?? null,
                'currency' => $departure->currency,
                // Keep the tour's tax choice with the booking so its emails and pages stay consistent.
                'tax_included' => (bool) $tour->tax_included,
                'total_amount' => $quote->total,
                'deposit_amount' => $quote->deposit,
                'payment_choice' => $choice,
                'payment_plan' => $plan,
                'payment_status' => 'proof_submitted',
                'payment_proof' => $request->file('payment_proof')->store('payment-proofs', 'local'),
                'policies_accepted_at' => $now,
                'terms_accepted_at' => $agreements['terms'] ? $now : null,
                'privacy_accepted_at' => $agreements['privacy'] ? $now : null,
                'marketing_consent' => $request->boolean('marketing_consent'),
                // Keep the exact waiver wording the customer agreed to.
                'waiver_accepted_at' => $agreements['waiver'] ? $now : null,
                'waiver_text' => $tour->hasWaiver() ? trim(($tour->waiver_title ? $tour->waiver_title."\n\n" : '').$tour->waiver) : null,
            ]);

            if ($link) {
                RegistrationLinks::claim($link->id, $booking); // locks and re-checks the link; a refusal undoes the booking
            }

            // The deposit screenshot is a claim, not money received (§7): staff verify it in the payment ledger.
            BookingMoney::record($booking, ['amount' => $dueNow, 'method' => 'etransfer', 'proof_path' => $booking->payment_proof, 'note' => ($choice === 'full' ? 'Full payment' : 'Deposit').' screenshot uploaded by the customer with the booking.'], null, confirmed: false);

            // The exact central document versions accepted; later edits never change these.
            $booking->legalAcceptances()->attach(
                $agreements['documents']->map(fn (LegalDocument $doc) => $doc->currentVersion->id)->all(),
                ['accepted_at' => $now],
            );

            foreach ($quote->slots as $i => $slot) {
                $passenger = $data['passengers'][$i];
                $booking->passengers()->create([
                    'first_name' => $passenger['first_name'],
                    'last_name' => $passenger['last_name'],
                    'date_of_birth' => $passenger['date_of_birth'] ?? null,
                    'category' => in_array($slot['code'], ['child', 'infant', 'senior'], true) ? $slot['code'] : 'adult',
                    'price_code' => $slot['code'],
                    'price' => $slot['price'],
                    'room_number' => $slot['room'],
                    'pickup_point_id' => $passenger['pickup_point_id'],
                    'meal_selection' => $passenger['meal_selection'] ?? null,
                    'phone' => filled($passenger['phone'] ?? null) ? (canadian_phone($passenger['phone']) ?? trim($passenger['phone'])) : null,
                ]);
            }

            return $booking;
        });

        if ($link) {
            $request->session()->forget(RegistrationLinks::SESSION);
        }
        BookingMail::submitted($booking);
        Leads::fromWebsiteBooking($booking);

        return $this->thankYouRedirect($booking);
    }

    /** Days before departure when the balance is due; inside that window the customer pays in full (sprint note 8). */
    public static function balanceDueDays(Tour $tour): int
    {
        return (int) ($tour->balance_due_days ?? setting('balance_due_days', 7));
    }

    public static function fullPaymentOnly(Tour $tour, TourDeparture $departure): bool
    {
        return \App\Support\TripTime::instant($departure->departs_at)->lte(now()->addDays(self::balanceDueDays($tour)));
    }

    public function thankYou(string $booking): View
    {
        $booking = Booking::where('reference', $booking)->with(['tour.translations', 'departure', 'pickupPoint.translations', 'passengers.pickupPoint.translations'])->firstOrFail();

        return view('front.pages.booking-thank-you', ['booking' => $booking] + $this->layoutData());
    }

    private function thankYouRedirect(Booking $booking): RedirectResponse
    {
        return redirect()->to(URL::temporarySignedRoute('front.bookings.thank-you', now()->addDays(30), ['booking' => $booking->reference]));
    }

    /**
     * What this tour's booking form asks the customer to accept: the central documents
     * marked "must accept" in Legal documents, plus the tour's own waiver if it has one.
     * The Terms checkbox also covers the Refund & Cancellation Policy.
     */
    private function agreements(Tour $tour): array
    {
        $documents = LegalDocument::publishedByKey()->where('require_acceptance', true);

        return [
            'documents' => $documents,
            'terms' => $documents->has('terms') || $documents->has('refund'),
            'privacy' => $documents->has('privacy'),
            'waiver' => $documents->has('waiver') || $tour->hasWaiver(),
        ];
    }

    private function tour(string $slug): Tour
    {
        return Tour::query()
            ->where('status', 'published')
            ->whereTranslation('slug', $slug)
            ->with([
                'translations', 'destination.translations', 'pickupPoints.translations',
                'departures' => fn ($q) => $q->visible()->with(['prices', 'pickupPoints.translations'])->orderBy('departs_at'),
            ])
            ->firstOrFail();
    }

    /** One token per opened booking form, so a resubmission is recognised. */
    public static function newSubmissionToken(): string
    {
        return (string) Str::uuid();
    }
}
