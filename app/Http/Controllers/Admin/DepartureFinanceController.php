<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BookingPayment;
use App\Models\Expense;
use App\Models\ExpenseAllocation;
use App\Models\PartnerCommission;
use App\Models\TourDeparture;
use App\Support\Finance;
use Illuminate\View\View;

/** One trip date's money (CRM §21): booked vs collected vs profit, and every transaction behind each number. */
class DepartureFinanceController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:view-finance-dashboard');
    }

    public function show(TourDeparture $departure): View
    {
        $departure->load('tour.translations');

        return view('admin.finance.departure', [
            'departure' => $departure,
            'f' => Finance::forDepartures([$departure->id])[$departure->id],
            'payments' => BookingPayment::with('booking:id,reference,first_name,last_name,status')->whereHas('booking', fn ($q) => $q->where('tour_departure_id', $departure->id))->where('status', 'confirmed')->orderBy('paid_on')->get(),
            'expenses' => Expense::with('category')->where('tour_departure_id', $departure->id)->where('scope', 'departure')->orderBy('spent_on')->get(),
            'allocations' => ExpenseAllocation::with('expense.category')->where('tour_departure_id', $departure->id)->get(),
            'commissions' => PartnerCommission::with(['partner:id,name', 'booking:id,reference'])->where(fn ($w) => $w->whereHas('booking', fn ($q) => $q->where('tour_departure_id', $departure->id))
                ->orWhere(fn ($q) => $q->whereNull('booking_id')->where('tour_departure_id', $departure->id)))->where('status', '!=', 'reversed')->get(),
            'departed' => \App\Support\TripTime::instant($departure->departs_at)->isPast(),
        ]);
    }
}
