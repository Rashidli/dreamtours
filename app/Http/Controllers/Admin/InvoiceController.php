<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Invoice;
use App\Support\Activity;
use App\Support\Invoices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Invoices of a booking: issue, view / download, email to the customer, void. */
class InvoiceController extends Controller
{
    public function __construct()
    {
        $this->middleware(['permission:list-bookings', 'permission:view-financial-info']);
        $this->middleware('permission:record-payments')->except('show');
    }

    public function store(Request $r, Booking $booking): RedirectResponse
    {
        abort_unless($booking->tour_departure_id, 404);
        if ($booking->status === 'cancelled') {
            return back()->withErrors(['invoice' => 'This booking is cancelled, so it cannot be invoiced.']);
        }
        $data = $r->validateWithBag('default', [
            'bill_to' => ['required', 'string', 'max:160'],
            'bill_address' => ['nullable', 'string', 'max:500'],
            'issued_on' => ['required', 'date'],
            'due_on' => ['nullable', 'date', 'after_or_equal:issued_on'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], attributes: ['bill_to' => 'bill to', 'issued_on' => 'invoice date', 'due_on' => 'due date']);
        $invoice = Invoices::issue($booking, $data, $r->user());

        return $r->boolean('send') ? $this->email($r, $booking, $invoice) : back()->with('message', "Invoice {$invoice->number} created.");
    }

    public function show(Request $r, Booking $booking, Invoice $invoice): Response
    {
        $this->check($booking, $invoice);
        if (!$r->boolean('pdf')) {
            return response(Invoices::html($invoice, false));
        }
        Activity::record('pdf_downloaded', $booking, ['document' => $invoice->number]);

        return response(Invoices::pdf($invoice), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$invoice->number.'.pdf"']);
    }

    public function email(Request $r, Booking $booking, Invoice $invoice): RedirectResponse
    {
        $this->check($booking, $invoice);
        abort_if($invoice->isVoided(), 422, 'A voided invoice cannot be sent.');
        if (!filter_var($booking->email, FILTER_VALIDATE_EMAIL)) {
            return back()->withErrors(['invoice' => "Invoice {$invoice->number} was not emailed: the booking has no valid email address."]);
        }
        Invoices::email($invoice, $r->user());

        return back()->with('message', "Invoice {$invoice->number} is being emailed to {$booking->email}.");
    }

    public function void(Request $r, Booking $booking, Invoice $invoice): RedirectResponse
    {
        $this->check($booking, $invoice);
        $reason = $r->validate(['reason' => ['required', 'string', 'max:255']])['reason'];
        abort_if($invoice->isVoided(), 422, 'This invoice is already void.');
        $invoice->update(['status' => 'voided', 'void_reason' => $reason]);

        return back()->with('message', "Invoice {$invoice->number} voided.");
    }

    private function check(Booking $booking, Invoice $invoice): void
    {
        abort_unless($invoice->booking_id === $booking->id, 404);
    }
}
