<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\TourDeparture;
use App\Support\Activity;
use App\Support\Finance;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Expenses (CRM §21): record, approve, void; per-date, shared or overhead. Accounting roles only. */
class ExpenseController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:list-expenses')->only(['index', 'receipt']);
        $this->middleware('permission:create-expenses')->only(['create', 'store', 'edit', 'update']);
        $this->middleware('permission:approve-expenses')->only(['approve', 'reject', 'void']);
        $this->middleware('permission:manage-expense-categories')->only(['storeCategory', 'updateCategory']);
    }

    public function index(Request $request): View|\Symfony\Component\HttpFoundation\Response
    {
        $f = $request->validate([
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in(array_keys(Expense::STATUSES))],
            'category' => ['nullable', 'integer'], 'scope' => ['nullable', Rule::in(array_keys(Expense::SCOPES))],
            'payee' => ['nullable', 'string', 'max:150'], 'departure' => ['nullable', 'integer'],
        ]);
        $query = Expense::query()
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('spent_on', '>=', $d))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where('spent_on', '<=', $d))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($f['category'] ?? null, fn ($q, $c) => $q->where('expense_category_id', $c))
            ->when($f['scope'] ?? null, fn ($q, $s) => $q->where('scope', $s))
            ->when($f['payee'] ?? null, fn ($q, $p) => $q->where('payee', 'like', "%$p%"))
            ->when($f['departure'] ?? null, fn ($q, $d) => $q->where(fn ($w) => $w->where('tour_departure_id', $d)->orWhereHas('allocations', fn ($a) => $a->where('tour_departure_id', $d))));
        if ($format = $request->query('export')) {
            abort_unless(in_array($format, \App\Support\TableExport::FORMATS, true), 404);

            return $this->export($request, clone $query, $format);
        }
        // Totals of exactly the filtered rows (SQL), approved separately from waiting.
        $totals = (clone $query)->selectRaw("status, sum(amount) total, sum(tax_amount) tax, count(*) n")->groupBy('status')->get()->keyBy('status');

        return view('admin.expenses.index', [
            'expenses' => $query->with(['category', 'departure.tour.translations', 'creator:id,name', 'allocations'])->latest('spent_on')->latest('id')->paginate(40)->withQueryString(),
            'f' => $f,
            'totals' => $totals,
            'categories' => ExpenseCategory::orderBy('sort_order')->get(),
            'payees' => Expense::query()->distinct()->orderBy('payee')->limit(300)->pluck('payee'),
            'waiting' => Expense::where('status', 'pending')->count(),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form(new Expense([
            'spent_on' => now()->timezone(ActivityLogController::DISPLAY_TIMEZONE)->toDateString(),
            'scope' => $request->filled('departure') ? 'departure' : 'departure',
            'tour_departure_id' => $request->integer('departure') ?: null,
            'currency' => 'CAD', 'method' => 'card', 'allocation' => 'passengers',
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $expense = new Expense(['status' => 'pending', 'created_by' => $request->user()->id]);
        $this->save($request, $expense);

        return redirect()->route('expenses.index', array_filter(['departure' => $expense->tour_departure_id]))->with('message', 'Expense of '.money($expense->amount, $expense->currency).' recorded — waiting for approval.');
    }

    public function edit(Expense $expense): View
    {
        abort_unless($expense->status === 'pending', 403, 'Approved, rejected or void expenses cannot be edited. Void it and record a new one.');

        return $this->form($expense->load('allocations'));
    }

    public function update(Request $request, Expense $expense): RedirectResponse
    {
        abort_unless($expense->status === 'pending', 403, 'Approved, rejected or void expenses cannot be edited.');
        $this->save($request, $expense);

        return redirect()->route('expenses.index')->with('message', 'Expense saved.');
    }

    public function approve(Request $request): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer']], ['ids.required' => 'Tick the expenses to approve.'])['ids'];
        $n = 0;
        foreach (Expense::whereIn('id', $ids)->where('status', 'pending')->get() as $expense) {
            $expense->forceFill(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now(), 'status_reason' => null])->save();
            $n++;
        }

        return back()->with('message', $n.' '.str('expense')->plural($n).' approved.');
    }

    public function reject(Request $request, Expense $expense): RedirectResponse
    {
        abort_unless($expense->status === 'pending', 422);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => 'Say why it is rejected.'])['reason'];
        $expense->forceFill(['status' => 'rejected', 'status_reason' => $reason, 'approved_by' => $request->user()->id, 'approved_at' => now()])->save();

        return back()->with('message', 'Expense rejected.');
    }

    /** A wrong approved expense is voided (kept, not counted), never deleted. */
    public function void(Request $request, Expense $expense): RedirectResponse
    {
        abort_if($expense->status === 'void', 422);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => 'Say why it is voided.'])['reason'];
        $expense->forceFill(['status' => 'void', 'status_reason' => $reason])->save();
        Activity::record('expense_voided', $expense, ['reason' => $reason]);

        return back()->with('message', 'Expense voided. It stays on record but no longer counts.');
    }

    public function receipt(Expense $expense): StreamedResponse
    {
        abort_unless($expense->receipt_path && Storage::disk('local')->exists($expense->receipt_path), 404);

        return Storage::disk('local')->response($expense->receipt_path);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100', 'unique:expense_categories,name']]);
        ExpenseCategory::create(['name' => $data['name'], 'sort_order' => (int) ExpenseCategory::max('sort_order') + 1]);

        return back()->with('message', 'Category “'.$data['name'].'” added.');
    }

    public function updateCategory(Request $request, ExpenseCategory $category): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('expense_categories', 'name')->ignore($category->id)], 'is_active' => ['nullable', 'boolean']]);
        $category->update(['name' => $data['name'], 'is_active' => $request->boolean('is_active')]);

        return back()->with('message', 'Category saved.');
    }

    /** The filtered expenses for the accountant (CRM §25): one row per expense, shared ones with their split. */
    private function export(Request $request, $query, string $format): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $tz = ActivityLogController::DISPLAY_TIMEZONE;
        $rows = $query->with(['category', 'departure.tour.translations', 'creator:id,name', 'approver:id,name', 'allocations.departure'])->orderBy('spent_on')->orderBy('id')->get();
        Activity::record('expenses_exported', null, ['rows' => $rows->count(), 'format' => strtoupper($format), 'filters' => http_build_query($request->except(['export', 'page']))], label: 'Expenses');

        return \App\Support\TableExport::download('dreamtour-expenses-'.now($tz)->format('Y-m-d'), $rows, [
            'Date' => fn ($e) => $e->spent_on?->format('Y-m-d'),
            'Payee' => fn ($e) => $e->payee,
            'Category' => fn ($e) => $e->category?->name,
            'Description' => fn ($e) => $e->description,
            'Amount (CAD)' => fn ($e) => (string) $e->amount,
            'Tax included (CAD)' => fn ($e) => (string) $e->tax_amount,
            'Status' => fn ($e) => Expense::STATUSES[$e->status][0] ?? $e->status,
            'Counts in profit' => fn ($e) => $e->status === 'approved' ? 'Yes' : 'No',
            'Applies to' => fn ($e) => Expense::SCOPES[$e->scope] ?? $e->scope,
            'Trip' => fn ($e) => $e->departure ? $e->departure->tour?->name.' '.$e->departure->departs_at?->format('Y-m-d') : null,
            'Split' => fn ($e) => $e->allocations->map(fn ($a) => $a->departure?->departs_at?->format('Y-m-d').': '.$a->amount)->implode('; ') ?: null,
            'Method' => fn ($e) => Expense::METHODS[$e->method] ?? $e->method,
            'Reference' => fn ($e) => $e->reference,
            'Receipt attached' => fn ($e) => $e->receipt_path ? 'Yes' : 'No',
            'Recorded by' => fn ($e) => $e->creator?->name,
            'Approved / decided by' => fn ($e) => $e->approver?->name,
            'Decided at' => fn ($e) => $e->approved_at?->timezone($tz)->format('Y-m-d H:i'),
            'Reason' => fn ($e) => $e->status_reason,
        ], $format);
    }

    private function form(Expense $expense): View
    {
        return view('admin.expenses.form', [
            'expense' => $expense,
            'categories' => ExpenseCategory::where('is_active', true)->orWhere('id', $expense->expense_category_id)->orderBy('sort_order')->get(),
            'departures' => TourDeparture::with('tour.translations')->whereHas('tour')->where('departs_at', '>=', now(\App\Support\TripTime::tz())->subMonths(6)->format('Y-m-d H:i:s'))->orderByDesc('departs_at')->limit(300)->get(),
            'payees' => Expense::query()->distinct()->orderBy('payee')->limit(300)->pluck('payee'),
            'shared' => $expense->exists ? $expense->allocations->pluck('tour_departure_id')->all() : [],
        ]);
    }

    private function save(Request $request, Expense $expense): void
    {
        $data = $request->validate([
            'spent_on' => ['required', 'date', 'before_or_equal:'.now()->addDay()->toDateString()],
            'payee' => ['required', 'string', 'max:150'],
            'expense_category_id' => ['required', 'integer', 'exists:expense_categories,id'],
            'scope' => ['required', Rule::in(array_keys(Expense::SCOPES))],
            'tour_departure_id' => ['nullable', 'required_if:scope,departure', 'integer', 'exists:tour_departures,id'],
            'shared_departures' => ['nullable', 'required_if:scope,shared', 'array', 'min:2'], 'shared_departures.*' => ['integer', 'exists:tour_departures,id'],
            'allocation' => ['nullable', Rule::in(array_keys(Expense::ALLOCATIONS))],
            'description' => ['nullable', 'string', 'max:500'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'tax_amount' => ['nullable', 'numeric', 'min:0', 'lte:amount'],
            'method' => ['required', Rule::in(array_keys(Expense::METHODS))],
            'reference' => ['nullable', 'string', 'max:120'],
            'receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,heic,pdf', 'max:10240'],
        ], [
            'tour_departure_id.required_if' => 'Choose the trip date this expense belongs to.',
            'shared_departures.required_if' => 'Choose at least two dates to share it between.',
            'shared_departures.min' => 'Choose at least two dates to share it between.',
        ]);
        DB::transaction(function () use ($request, $expense, $data) {
            $expense->fill([
                'spent_on' => $data['spent_on'], 'payee' => trim($data['payee']), 'expense_category_id' => $data['expense_category_id'],
                'scope' => $data['scope'], 'tour_departure_id' => $data['scope'] === 'departure' ? $data['tour_departure_id'] : null,
                'allocation' => $data['scope'] === 'shared' ? ($data['allocation'] ?? 'passengers') : null,
                'description' => $data['description'] ?? null, 'amount' => Money::of($data['amount']), 'tax_amount' => Money::of($data['tax_amount'] ?? 0),
                'currency' => 'CAD', 'method' => $data['method'], 'reference' => $data['reference'] ?? null,
            ]);
            if ($request->hasFile('receipt')) {
                $expense->receipt_path = $request->file('receipt')->store('expense-receipts', 'local');
            }
            $expense->save();
            Finance::saveAllocations($expense, $data['shared_departures'] ?? []);
        });
    }
}
