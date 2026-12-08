<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Partner;
use App\Models\PartnerCommission;
use App\Models\PartnerCommissionRule;
use App\Models\Tour;
use App\Models\User;
use App\Support\Activity;
use App\Support\Commissions;
use App\Support\Money;
use App\Support\Partners;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Referral partners, commission rules, the commission ledger and payouts (CRM §17). */
class PartnerController extends Controller
{
    public const METHODS = ['etransfer' => 'Interac e-Transfer', 'bank' => 'Bank transfer', 'cash' => 'Cash', 'cheque' => 'Cheque', 'other' => 'Other'];

    public function __construct()
    {
        $this->middleware('permission:list-partners')->only(['index', 'show', 'commissions', 'evidence']);
        $this->middleware('permission:edit-partners')->only(['store', 'update', 'storeRule', 'toggleRule', 'copyRule', 'destroyRule', 'storePromo', 'togglePromo', 'portalUser']);
        $this->middleware('permission:approve-commissions')->only('approve');
        $this->middleware('permission:pay-commissions')->only('pay');
        $this->middleware('permission:assign-partners')->only('assign');
    }

    public function index(Request $request): View
    {
        $f = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', Rule::in(array_keys(Partner::STATUSES))]]);
        $partners = Partner::query()
            ->when($f['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', "%$t%")->orWhere('company', 'like', "%$t%")->orWhere('code', 'like', "%$t%")->orWhere('email', 'like', "%$t%")))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->withCount(['bookings' => fn ($q) => $q->where('status', '!=', 'cancelled'), 'customers'])
            ->withSum(['commissions as owed' => fn ($q) => $q->whereIn('status', ['eligible', 'approved'])], 'amount')
            ->withSum(['commissions as paid_total' => fn ($q) => $q->where('status', 'paid')], 'amount')
            ->orderBy('name')->paginate(30)->withQueryString();

        return view('admin.partners.index', [
            'partners' => $partners,
            'f' => $f,
            'dates' => self::dateOptions(),
            'allPartners' => Partner::orderBy('name')->get(['id', 'name']),
            'defaults' => PartnerCommissionRule::with(['tour.translations', 'departure.tour.translations'])->whereNull('partner_id')->orderByDesc('is_active')->orderBy('id')->get(),
            'tours' => Tour::with('translations')->orderByDesc('status')->get()->sortBy('name'),
            'toApprove' => PartnerCommission::where('status', 'eligible')->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $partner = Partner::create($data + ['code' => Partners::newCode($data['name']), 'created_by' => $request->user()->id]);

        return redirect()->route('partners.show', $partner)->with('message', $partner->name.' added. Their referral link is ready to copy.');
    }

    public function show(Request $request, Partner $partner): View
    {
        $tab = $request->validate(['tab' => ['nullable', Rule::in(['commissions', 'bookings', 'rules', 'payouts'])]])['tab'] ?? 'commissions';

        return view('admin.partners.show', [
            'partner' => $partner->load(['users:id,name,email,partner_id', 'rules.tour.translations', 'rules.departure.tour.translations', 'promoCodes.tour.translations', 'promoCodes.departure.tour.translations']),
            'dates' => self::dateOptions(),
            'allPartners' => Partner::orderBy('name')->get(['id', 'name']),
            'tab' => $tab,
            'totals' => Commissions::totals($partner),
            'commissions' => PartnerCommission::with(['booking:id,reference,first_name,last_name,tour_id,tour_departure_id,status', 'booking.tour.translations', 'booking.departure', 'payout:id,paid_on'])->where('partner_id', $partner->id)->latest('id')->paginate(50, ['*'], 'cpage')->withQueryString(),
            'bookings' => Booking::with(['tour.translations', 'departure'])->where('partner_id', $partner->id)->latest('id')->paginate(30, ['*'], 'bpage')->withQueryString(),
            'payouts' => $partner->payouts()->withCount('commissions')->with('creator:id,name')->get(),
            'payable' => PartnerCommission::with('booking:id,reference')->where(['partner_id' => $partner->id, 'status' => 'approved'])->whereNull('payout_id')->orderBy('id')->get(),
            'tours' => Tour::with('translations')->get()->sortBy('name'),
            'methods' => self::METHODS,
        ]);
    }

    public function update(Request $request, Partner $partner): RedirectResponse
    {
        $partner->update($this->validated($request, $partner));

        return back()->with('message', 'Partner details saved.');
    }

    /** A commission rule for this partner, or (no partner) a default for everyone. */
    public function storeRule(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['nullable', Rule::in(['rate', 'booster'])],
            'partner_id' => ['nullable', 'integer', 'exists:partners,id'],
            'scope' => ['required', Rule::in(['any', 'tour', 'band', 'date'])],
            'tour_id' => ['nullable', 'required_if:scope,tour', 'integer', 'exists:tours,id'],
            'tour_departure_id' => ['nullable', 'required_if:scope,date', 'integer', 'exists:tour_departures,id'],
            'min_price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'max_price' => ['nullable', 'numeric', 'min:0', 'max:100000', 'gte:min_price'],
            'min_passengers' => ['nullable', 'required_if:kind,booster', 'integer', 'min:1', 'max:1000'],
            'amount_per_passenger' => ['required', 'numeric', 'min:0', 'max:10000'],
        ], ['tour_id.required_if' => 'Choose the tour this rate is for.', 'tour_departure_id.required_if' => 'Choose the trip date this rate is for.', 'min_passengers.required_if' => 'From how many passengers sold on one date does the booster start?']);
        $kind = $data['kind'] ?? 'rate';
        if ($data['scope'] === 'band' && !isset($data['min_price']) && !isset($data['max_price'])) {
            return back()->withInput()->withErrors(['min_price' => 'Give the lowest and/or highest trip price for this band.']);
        }
        $date = $data['scope'] === 'date' ? \App\Models\TourDeparture::find($data['tour_departure_id']) : null;
        $rule = PartnerCommissionRule::create([
            'kind' => $kind,
            'partner_id' => $data['partner_id'] ?? null,
            'tour_id' => $data['scope'] === 'tour' ? $data['tour_id'] : $date?->tour_id,
            'tour_departure_id' => $date?->id,
            'min_price' => $data['scope'] === 'band' ? ($data['min_price'] ?? null) : null,
            'max_price' => $data['scope'] === 'band' ? ($data['max_price'] ?? null) : null,
            'min_passengers' => $kind === 'booster' ? $data['min_passengers'] : null,
            'amount_per_passenger' => Money::of($data['amount_per_passenger']),
            'updated_by' => $request->user()->id,
        ]);
        if ($kind === 'booster') {
            return back()->with('message', 'Booster saved: from '.$rule->min_passengers.' passengers on one date, +'.money($rule->amount_per_passenger).' per passenger ('.strtolower($rule->scopeLabel()).').');
        }

        return back()->with('message', money($rule->amount_per_passenger).' per passenger for '.strtolower($rule->scopeLabel()).' saved. It applies to bookings that get their first commission from now on.');
    }

    /** Sprint note 35: copy a rule to another partner (or to all partners), switched on. */
    public function copyRule(Request $request, PartnerCommissionRule $rule): RedirectResponse
    {
        $data = $request->validate(['to_partner' => ['nullable', 'integer', 'exists:partners,id']]);
        $copy = $rule->replicate(['created_at', 'updated_at']);
        $copy->fill(['partner_id' => $data['to_partner'] ?? null, 'is_active' => true, 'updated_by' => $request->user()->id])->save();
        $to = $copy->partner?->name ?? 'all partners';

        return back()->with('message', 'Rule copied to '.$to.'.');
    }

    /** Remove a rule. Commissions already earned keep the rate they were given (rule_snapshot). */
    public function destroyRule(Request $request, PartnerCommissionRule $rule): RedirectResponse
    {
        Activity::record('commission_rule_removed', $rule->partner, ['rule' => $rule->scopeLabel(), 'amount' => $rule->amount_per_passenger, 'kind' => $rule->kind]);
        $rule->delete();

        return back()->with('message', 'Rule removed. Commissions already recorded keep their rate.');
    }

    public function storePromo(Request $request, Partner $partner): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('partner_promo_codes', 'code')],
            'scope' => ['required', Rule::in(['any', 'tour', 'date'])],
            'tour_id' => ['nullable', 'required_if:scope,tour', 'integer', 'exists:tours,id'],
            'tour_departure_id' => ['nullable', 'required_if:scope,date', 'integer', 'exists:tour_departures,id'],
        ], ['code.regex' => 'Use letters, numbers, - and _ only.', 'code.unique' => 'This code is already used.']);
        $date = $data['scope'] === 'date' ? \App\Models\TourDeparture::find($data['tour_departure_id']) : null;
        $promo = $partner->promoCodes()->create([
            'code' => strtoupper($data['code']),
            'tour_id' => $data['scope'] === 'tour' ? $data['tour_id'] : $date?->tour_id,
            'tour_departure_id' => $date?->id,
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('partners.show', [$partner, 'tab' => 'rules'])->with('message', 'Promo code '.$promo->code.' added for '.strtolower($promo->scopeLabel()).'. Bookings made with it count as '.$partner->name."'s sales.");
    }

    public function togglePromo(Request $request, Partner $partner, \App\Models\PartnerPromoCode $promo): RedirectResponse
    {
        abort_unless($promo->partner_id === $partner->id, 404);
        $promo->update(['is_active' => !$promo->is_active]);

        return back()->with('message', 'Promo code '.$promo->code.' '.($promo->is_active ? 'switched on' : 'switched off').'.');
    }

    /** Upcoming trip dates for rate / promo pickers. */
    private static function dateOptions()
    {
        return \App\Models\TourDeparture::with('tour.translations')->where('departs_at', '>=', \App\Support\TripTime::today())->orderBy('departs_at')->limit(300)->get();
    }

    public function toggleRule(Request $request, PartnerCommissionRule $rule): RedirectResponse
    {
        $rule->update(['is_active' => !$rule->is_active, 'updated_by' => $request->user()->id]);

        return back()->with('message', 'Rule '.($rule->is_active ? 'switched on' : 'switched off').'.');
    }

    public function commissions(Request $request): View|\Symfony\Component\HttpFoundation\Response
    {
        $f = $request->validate(['status' => ['nullable', Rule::in([...array_keys(PartnerCommission::STATUSES), 'all'])], 'partner' => ['nullable', 'integer'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        if ($format = $request->query('export')) {
            abort_unless(in_array($format, \App\Support\TableExport::FORMATS, true), 404);

            return $this->exportCommissions($request, $f, $format);
        }
        $status = ($f['status'] ?? 'eligible') === 'all' ? 'eligible' : ($f['status'] ?? 'eligible');

        return view('admin.partners.commissions', [
            'rows' => PartnerCommission::with(['partner:id,name,code', 'booking:id,reference,first_name,last_name,tour_id,tour_departure_id', 'booking.tour.translations', 'booking.departure'])
                ->where('status', $status)->when($f['partner'] ?? null, fn ($q, $id) => $q->where('partner_id', $id))
                ->latest('id')->paginate(50)->withQueryString(),
            'status' => $status,
            'counts' => PartnerCommission::selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status'),
            'partners' => Partner::orderBy('name')->get(['id', 'name']),
            'f' => $f,
        ]);
    }

    /** Commissions for the accountant (CRM §25): this status tab (or ?status=all), optional partner and date range. */
    private function exportCommissions(Request $request, array $f, string $format): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $tz = \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;
        $all = $request->query('status') === 'all';
        $rows = PartnerCommission::with(['partner:id,name,code', 'booking:id,reference,first_name,last_name,tour_id,tour_departure_id,status,payment_status', 'booking.tour.translations', 'booking.departure', 'payout'])
            ->when(!$all, fn ($q) => $q->where('status', $f['status'] ?? 'eligible'))
            ->when($f['partner'] ?? null, fn ($q, $id) => $q->where('partner_id', $id))
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', \Illuminate\Support\Carbon::parse($d, $tz)->startOfDay()->utc()))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', \Illuminate\Support\Carbon::parse($d, $tz)->endOfDay()->utc()))
            ->orderBy('partner_id')->orderBy('id')->get();
        \App\Support\Activity::record('commissions_exported', null, ['rows' => $rows->count(), 'format' => strtoupper($format)], label: 'Partner commissions');

        return \App\Support\TableExport::download('dreamtour-commissions-'.now($tz)->format('Y-m-d'), $rows, [
            'Partner' => fn ($c) => $c->partner?->name,
            'Partner code' => fn ($c) => $c->partner?->code,
            'Booking' => fn ($c) => $c->booking?->reference,
            'Customer' => fn ($c) => trim($c->booking?->first_name.' '.$c->booking?->last_name),
            'Tour' => fn ($c) => $c->booking?->tour?->name,
            'Trip date' => fn ($c) => $c->booking?->departure?->departs_at?->format('Y-m-d'),
            'Kind' => fn ($c) => $c->kind,
            'Rate' => fn ($c) => (string) $c->rate,
            'Quantity' => fn ($c) => $c->quantity,
            'Amount (CAD)' => fn ($c) => (string) $c->amount,
            'Status' => fn ($c) => PartnerCommission::STATUSES[$c->status][0] ?? $c->status,
            'Created' => fn ($c) => $c->created_at?->timezone($tz)->format('Y-m-d'),
            'Eligible' => fn ($c) => $c->eligible_at?->timezone($tz)->format('Y-m-d'),
            'Approved' => fn ($c) => $c->approved_at?->timezone($tz)->format('Y-m-d'),
            'Paid' => fn ($c) => $c->paid_at?->timezone($tz)->format('Y-m-d'),
            'Payout reference' => fn ($c) => $c->payout?->reference,
            'Reversed reason' => fn ($c) => $c->reversed_reason,
            'Note' => fn ($c) => $c->note,
        ], $format);
    }

    public function approve(Request $request): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer']], ['ids.required' => 'Tick the commissions to approve.'])['ids'];
        $n = Commissions::approve(PartnerCommission::whereIn('id', $ids)->get(), $request->user());

        return back()->with('message', $n.' '.str('commission')->plural($n).' approved.');
    }

    public function pay(Request $request, Partner $partner): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', Rule::in(array_keys(self::METHODS))],
            'reference' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
            'evidence' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,heic,pdf', 'max:10240'],
        ], ['ids.required' => 'Tick the commissions in this payout.']);
        $data['evidence_path'] = $request->hasFile('evidence') ? $request->file('evidence')->store('payout-evidence', 'local') : null;
        $payout = Commissions::pay($partner, $data['ids'], $data, $request->user());

        return redirect()->route('partners.show', [$partner, 'tab' => 'payouts'])->with('message', 'Payout of '.money($payout->amount, $payout->currency).' recorded.');
    }

    public function evidence(\App\Models\PartnerPayout $payout): StreamedResponse
    {
        abort_unless($payout->evidence_path && Storage::disk('local')->exists($payout->evidence_path), 404);

        return Storage::disk('local')->response($payout->evidence_path);
    }

    /** Change who brought a booking (audited); the commission ledger follows. */
    public function assign(Request $request, Booking $booking): RedirectResponse
    {
        $data = $request->validate(['partner_id' => ['nullable', 'integer', 'exists:partners,id'], 'reason' => ['required', 'string', 'max:255']], ['reason.required' => 'Say why the partner changes — it is kept in the history.']);
        Commissions::assign($booking, isset($data['partner_id']) ? Partner::find($data['partner_id']) : null, $request->user(), $data['reason']);

        return back()->with('message', 'Partner updated for '.$booking->reference.'.');
    }

    /** A portal login for the partner: sees only their own customers, bookings and commissions. */
    public function portalUser(Request $request, Partner $partner): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:255', 'unique:users,email'], 'password' => ['required', 'string', 'min:10', 'max:100']]);
        $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => Hash::make($data['password'])]);
        $user->forceFill(['partner_id' => $partner->id])->save();
        $user->assignRole('Referral Partner');
        Activity::record('partner_login_created', $partner, ['email' => $user->email]);

        return back()->with('message', 'Login created for '.$user->email.'. Give them the password you typed; they sign in at '.url('/admin').'.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Partner $partner = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'company' => ['nullable', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'status' => [$partner ? 'required' : 'nullable', Rule::in(array_keys(Partner::STATUSES))],
            'payout_instructions' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $data['status'] ??= 'active';

        return $data;
    }
}
