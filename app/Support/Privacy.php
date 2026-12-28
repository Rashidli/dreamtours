<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\PrivacyRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Personal-data requests (CRM §24, PIPEDA): a copy of what we hold (access) and erasure (deletion).
 * Erasure ANONYMISES: names, contacts, birth dates, notes and message texts are removed, but bookings,
 * payments, refunds, commissions and expenses keep their amounts and references — financial history is
 * never erased (tax records). Consent records are kept as proof (CASL) without the IP address.
 */
class Privacy
{
    /** Keys removed from the activity history of an anonymised person. */
    private const PERSONAL_KEYS = ['first_name', 'last_name', 'preferred_name', 'name', 'full_name', 'email', 'phone', 'whatsapp', 'date_of_birth', 'dob', 'age', 'city', 'address', 'notes', 'note', 'comments', 'internal_notes', 'special_requests', 'roommate_request', 'mobility_information', 'food_allergies', 'emergency_contact_name', 'emergency_contact_phone', 'message', 'body', 'recipient', 'customer', 'guest'];

    /** People records that match a request: by email or phone digits (staff confirm the right one). */
    public static function matches(PrivacyRequest $request)
    {
        $digits = preg_replace('/\D/', '', (string) $request->phone);
        if (!filled($request->email) && strlen($digits) < 7) {
            return collect();
        }

        return Customer::withTrashed()->whereNull('anonymized_at')->where(function ($q) use ($request, $digits) {
            if (filled($request->email)) {
                $q->orWhere('email', $request->email);
            }
            if (strlen($digits) >= 7) {
                $q->orWhere('phone_digits', 'like', '%'.substr($digits, -10));
            }
        })->limit(10)->get();
    }

    /** Everything held about the customer, for a data-access answer (JSON). */
    public static function export(Customer $customer): array
    {
        $bookingIds = Booking::where('customer_id', $customer->id)->pluck('id');
        $rows = fn ($table, $column, $ids, array $hide = []) => DB::table($table)->whereIn($column, (array) $ids)->get()->map(fn ($r) => collect((array) $r)->except($hide)->all())->all();

        return [
            'generated_at' => now()->toIso8601String(),
            'organisation' => setting('site_name', 'DreamTour'),
            'customer' => collect($customer->getAttributes())->except(['phone_digits', 'merged_into_id', 'assigned_user_id', 'customer_status_id'])->all(),
            'bookings' => $rows('bookings', 'id', $bookingIds->all(), ['submission_token', 'internal_notes', 'updated_by', 'trip_link_version', 'registration_link_id']),
            'passengers' => $rows('booking_passengers', 'booking_id', $bookingIds->all(), ['attendance_by']),
            'payments' => $rows('booking_payments', 'booking_id', $bookingIds->all(), ['recorded_by', 'confirmed_by', 'proof_path']),
            'invoices' => $rows('invoices', 'booking_id', $bookingIds->all(), ['created_by']),
            'enquiries' => $rows('leads', 'customer_id', [$customer->id], ['assigned_user_id', 'lead_stage_id', 'partner_id']),
            'visa_enquiries' => $rows('visa_enquiries', 'customer_id', [$customer->id], ['internal_notes']),
            'waitlist' => $rows('waitlist_entries', 'customer_id', [$customer->id], ['created_by', 'offered_by']),
            'messages_sent_to_you' => DB::table('messages')->where('customer_id', $customer->id)->orWhereIn('booking_id', $bookingIds)->get(['channel', 'recipient', 'subject', 'body', 'status', 'sent_at', 'created_at'])->all(),
            'marketing_consent' => $rows('marketing_consents', 'customer_id', [$customer->id], ['user_id']),
        ];
    }

    /** Why the person cannot be erased yet (a trip still to come, or money still open). */
    public static function blockers(Customer $customer): array
    {
        $out = [];
        $live = Booking::with('departure')->where('customer_id', $customer->id)->where('status', '!=', 'cancelled')->get();
        foreach ($live as $b) {
            if ($b->departure?->departs_at?->isFuture()) {
                $out[] = "Booking {$b->reference} is for a trip that has not happened yet — cancel or finish it first.";
            }
            if (Money::cmp($b->outstanding_amount ?? 0, 0) > 0) {
                $out[] = "Booking {$b->reference} still has ".money($b->outstanding_amount, $b->currency).' to pay.';
            }
        }
        if (DB::table('booking_payments')->whereIn('booking_id', Booking::where('customer_id', $customer->id)->select('id'))->where('status', 'pending')->exists()) {
            $out[] = 'A payment is waiting to be confirmed.';
        }

        return array_values(array_unique($out));
    }

    /** Erase the person's details; keep the financial records. Returns a short summary of what changed. */
    public static function anonymize(Customer $customer, User $by, ?PrivacyRequest $request = null): array
    {
        abort_if($customer->anonymized_at !== null, 422, 'This customer is already anonymised.');
        abort_if(self::blockers($customer) !== [], 422, 'This customer cannot be erased yet.');
        $label = 'Deleted customer #'.$customer->id;
        $removed = '[removed]';

        return DB::transaction(function () use ($customer, $by, $request, $label, $removed) {
            $bookingIds = DB::table('bookings')->where('customer_id', $customer->id)->pluck('id')->all();
            $passengerIds = DB::table('booking_passengers')->whereIn('booking_id', $bookingIds)->pluck('id')->all();
            $leadIds = DB::table('leads')->where('customer_id', $customer->id)->orWhereIn('booking_id', $bookingIds)->pluck('id')->all();
            $visaIds = DB::table('visa_enquiries')->where('customer_id', $customer->id)->pluck('id')->all();
            $now = now();

            // Query builder, not models: no activity rows that would copy the old values again.
            DB::table('customers')->where('id', $customer->id)->update([
                'first_name' => 'Deleted', 'last_name' => 'customer #'.$customer->id, 'preferred_name' => null,
                'email' => null, 'phone' => null, 'phone_digits' => null, 'whatsapp' => null, 'date_of_birth' => null, 'city' => null, 'notes' => null,
                'marketing_opt_in' => false, 'sms_opt_in' => false, 'whatsapp_opt_in' => false, 'messages_paused_at' => $now,
                'anonymized_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('bookings')->whereIn('id', $bookingIds)->update([
                'first_name' => 'Deleted', 'last_name' => 'customer #'.$customer->id, 'email' => '', 'phone' => '', 'whatsapp' => null,
                'date_of_birth' => null, 'age' => null, 'address' => null, 'emergency_contact_name' => null, 'emergency_contact_phone' => null,
                'comments' => null, 'internal_notes' => null, 'special_requests' => null, 'roommate_request' => null, 'mobility_information' => null,
                'food_allergies' => null, 'meal_selection' => null, 'messages_paused_at' => $now, 'updated_at' => $now,
            ]);
            foreach ($passengerIds as $i => $id) {
                DB::table('booking_passengers')->where('id', $id)->update(['first_name' => 'Passenger', 'last_name' => (string) ($i + 1), 'age' => null, 'date_of_birth' => null, 'phone' => null, 'email' => null, 'meal_selection' => null, 'notes' => null, 'attendance_note' => null, 'updated_at' => $now]);
            }
            // Invoices keep their numbers and amounts; who they were made out to goes.
            foreach (DB::table('invoices')->whereIn('booking_id', $bookingIds)->get(['id', 'snapshot']) as $invoice) {
                $s = ['customer' => ['name' => $label, 'address' => '', 'email' => '', 'phone' => ''], 'passengers' => [], 'note' => ''] + json_decode($invoice->snapshot, true);
                DB::table('invoices')->where('id', $invoice->id)->update(['snapshot' => json_encode($s), 'updated_at' => $now]);
            }
            DB::table('passenger_attendance_events')->whereIn('booking_passenger_id', $passengerIds)->update(['note' => null]);
            DB::table('leads')->whereIn('id', $leadIds)->update(['first_name' => 'Deleted', 'last_name' => null, 'email' => null, 'phone' => null, 'whatsapp' => null, 'message' => null, 'follow_up_note' => null, 'updated_at' => $now]);
            DB::table('lead_notes')->whereIn('lead_id', $leadIds)->update(['body' => $removed]);
            DB::table('visa_enquiries')->whereIn('id', $visaIds)->update(['full_name' => $label, 'email' => '', 'phone' => '', 'message' => null, 'internal_notes' => null, 'updated_at' => $now]);
            DB::table('waitlist_entries')->where('customer_id', $customer->id)->update(['first_name' => 'Deleted', 'last_name' => 'customer', 'email' => null, 'phone' => null, 'note' => null, 'updated_at' => $now]);
            $messages = DB::table('messages')->where(fn ($q) => $q->where('customer_id', $customer->id)->orWhereIn('booking_id', $bookingIds))->update(['recipient' => $removed, 'recipient_name' => null, 'subject' => $removed, 'body' => $removed, 'updated_at' => $now]);
            DB::table('marketing_consents')->where('customer_id', $customer->id)->update(['ip' => null]);
            DB::table('registration_links')->where('customer_id', $customer->id)->update(['note' => null]);

            // Activity history: keep who did what and when, drop the personal values.
            $subjects = [Customer::class => [$customer->id], Booking::class => $bookingIds, \App\Models\BookingPassenger::class => $passengerIds, \App\Models\Lead::class => $leadIds, \App\Models\VisaEnquiry::class => $visaIds];
            foreach ($subjects as $type => $ids) {
                DB::table('activity_logs')->where('subject_type', $type)->whereIn('subject_id', $ids)->orderBy('id')->chunkById(500, function ($rows) use ($removed, $label) {
                    foreach ($rows as $row) {
                        $changes = json_decode((string) $row->changes, true);
                        if (is_array($changes)) {
                            foreach (array_keys($changes) as $key) {
                                if (in_array(strtolower((string) $key), self::PERSONAL_KEYS, true)) {
                                    $changes[$key] = $removed;
                                }
                            }
                        }
                        DB::table('activity_logs')->where('id', $row->id)->update(['changes' => is_array($changes) ? json_encode($changes) : $row->changes, 'subject_label' => str_contains((string) $row->subject_type, 'Customer') ? $label : class_basename((string) $row->subject_type).' #'.$row->subject_id, 'reason' => null]);
                    }
                });
            }

            $summary = ['bookings' => count($bookingIds), 'passengers' => count($passengerIds), 'enquiries' => count($leadIds) + count($visaIds), 'messages' => $messages];
            Activity::record('customer_anonymized', Customer::withTrashed()->find($customer->id), $summary + ['request' => $request?->reference], label: $label);

            return $summary;
        });
    }
}
