<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Invoices for bookings: numbered INV-YYYY-00001, amounts from the ledger (BookingMoney), wording from the
 * "Invoice" group of the global settings. All of it is copied onto the invoice when it is issued.
 */
class Invoices
{
    /** @param array{bill_to: string, bill_address?: ?string, issued_on: string, due_on?: ?string, note?: ?string} $data */
    public static function issue(Booking $booking, array $data, User $by): Invoice
    {
        return DB::transaction(function () use ($booking, $data, $by) {
            $booking = Booking::lockForUpdate()->findOrFail($booking->id);
            $money = BookingMoney::summary($booking);

            return Invoice::create([
                'number' => self::nextNumber(),
                'booking_id' => $booking->id,
                'issued_on' => $data['issued_on'],
                'due_on' => $data['due_on'] ?? null,
                'currency' => $booking->currency ?: 'CAD',
                'total' => $money['due'],
                'balance' => $money['outstanding'],
                'snapshot' => self::snapshot($booking, $money, $data),
                'created_by' => $by->id,
            ]);
        });
    }

    public static function html(Invoice $invoice, bool $forPdf): string
    {
        return view('admin.receipts.invoice', ['invoice' => $invoice, 's' => $invoice->snapshot, 'forPdf' => $forPdf])->render();
    }

    public static function pdf(Invoice $invoice): string
    {
        return PdfDocument::fromHtml(self::html($invoice, true));
    }

    /** Email the PDF to the booking's address, through the message log. */
    public static function email(Invoice $invoice, User $by): ?Message
    {
        $booking = $invoice->booking;
        $s = $invoice->snapshot;
        $body = "Hello {$booking->first_name},\n\nPlease find attached invoice {$invoice->number} for {$s['trip']['name']}.\n\n"
            ."Invoice: {$invoice->number}\nBooking: {$booking->reference}\nTotal: ".money($invoice->total, $invoice->currency)."\nBalance to pay: ".money($invoice->balance, $invoice->currency)
            .($invoice->due_on && Money::cmp($invoice->balance, 0) > 0 ? "\nDue by: ".$invoice->due_on->format('F j, Y') : '')
            ."\n\nThank you,\n".$s['business']['name'];
        $message = Messages::queueTo($booking->email, trim($booking->first_name.' '.$booking->last_name), "Invoice {$invoice->number} — {$s['trip']['name']}", $body, 'invoice:'.$invoice->id, $by, $booking->customer);
        $message?->forceFill(['booking_id' => $booking->id, 'tour_departure_id' => $booking->tour_departure_id])->save();

        return $message;
    }

    /** The invoice a logged message carries (also when that message is sent again). */
    public static function forMessage(Message $message): ?Invoice
    {
        while ($message->source === 'resend' && $message->resend_of && $original = Message::find($message->resend_of)) {
            $message = $original;
        }

        return str_starts_with((string) $message->source, 'invoice:') ? Invoice::find((int) substr($message->source, 8)) : null;
    }

    private static function snapshot(Booking $booking, array $money, array $data): array
    {
        $booking->loadMissing(['tour.translations', 'departure', 'passengers', 'adjustments', 'payments']);

        return [
            'title' => (string) (setting('invoice_title') ?: 'INVOICE'),
            'business' => [
                'name' => (string) (setting('invoice_business_name') ?: setting('site_name', 'DreamTour')),
                'address' => (string) (setting('invoice_address') ?: setting('address')),
                'tax_number' => (string) setting('invoice_tax_number'),
                'phone' => (string) setting('phone'),
                'email' => (string) setting('email'),
            ],
            'customer' => ['name' => $data['bill_to'], 'address' => (string) ($data['bill_address'] ?? ''), 'email' => (string) $booking->email, 'phone' => (string) $booking->phone],
            'trip' => [
                'name' => (string) ($booking->tour?->name ?? 'Trip'),
                'dates' => $booking->departure ? DepartureCalendar::range($booking->departure) : '',
                'reference' => $booking->reference,
                'guests' => (int) $booking->participant_count,
            ],
            'passengers' => setting('invoice_show_passengers', '1') !== '0'
                ? $booking->passengers->map(fn ($p) => trim($p->first_name.' '.$p->last_name))->filter()->values()->all() : [],
            'lines' => self::lines($booking, $money['price']),
            'money' => collect($money)->only(['price', 'discounts', 'due', 'paid', 'refunds', 'outstanding', 'credit', 'pending'])->all(),
            'payments' => setting('invoice_show_payments', '1') !== '0'
                ? $booking->payments->where('status', 'confirmed')->map(fn ($p) => ['date' => $p->paid_on->format('M j, Y'), 'number' => $p->receipt_number, 'refund' => $p->isRefund(), 'method' => \App\Models\BookingPayment::METHODS[$p->method] ?? $p->method, 'amount' => (string) $p->amount])->values()->all() : [],
            'tax_included' => (bool) $booking->tax_included,
            'intro' => (string) setting('invoice_intro'),
            'note' => (string) ($data['note'] ?? ''),
            'instructions' => (string) (setting('invoice_payment_instructions') ?: setting('payment_instructions')),
            'footer' => (string) setting('invoice_footer'),
        ];
    }

    /** One line per fare and price. When the fares do not add up to the booking's price, one line with that price. */
    private static function lines(Booking $booking, string $price): array
    {
        $lines = $booking->passengers->groupBy(fn ($p) => $p->category.'|'.Money::of($p->price ?? 0))->map(function ($group) use ($booking) {
            $p = $group->first();
            $known = $booking->tour && in_array($p->category, ['adult', 'child', 'infant'], true);

            return ['label' => $known ? $booking->tour->priceLabel($p->category) : (ucfirst(str_replace('_', ' ', (string) $p->category)) ?: 'Guest'), 'qty' => $group->count(), 'price' => Money::of($p->price ?? 0), 'amount' => Money::mul($p->price ?? 0, $group->count())];
        })->values()->all();

        return $lines && Money::cmp(Money::add(...array_column($lines, 'amount')), $price) === 0
            ? $lines
            : [['label' => 'Trip price', 'qty' => 1, 'price' => $price, 'amount' => $price]];
    }

    /** Call inside a transaction. */
    private static function nextNumber(): string
    {
        $base = 'INV-'.now(TripTime::tz())->year.'-';
        $last = Invoice::where('number', 'like', $base.'%')->lockForUpdate()->orderByDesc('number')->value('number');

        return $base.str_pad((string) ((int) substr((string) $last, strlen($base)) + 1), 5, '0', STR_PAD_LEFT);
    }
}
