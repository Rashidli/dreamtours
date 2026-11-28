@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
@php
  $tz = \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;
  $canApprove = auth()->user()->can('approve-expenses');
  $sumOf = fn ($status) => \App\Support\Money::of($totals[$status]->total ?? 0);
  $countOf = fn ($status) => (int) ($totals[$status]->n ?? 0);
  $filtered = (bool) array_filter($f);
@endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="d-flex align-items-baseline gap-2"><h4 class="mb-0">Expenses</h4>@if($waiting)<span class="text-muted">{{ $waiting }} waiting for approval</span>@endif</div>
    <div class="d-flex flex-wrap gap-2">
      <div class="btn-group"><a class="btn btn-outline-secondary" href="{{ request()->fullUrlWithQuery(['export' => 'xlsx', 'page' => null]) }}" title="Download the expenses matching these filters"><i class="ri-file-excel-2-line"></i> Excel</a><a class="btn btn-outline-secondary" href="{{ request()->fullUrlWithQuery(['export' => 'csv', 'page' => null]) }}">CSV</a></div>
    @can('create-expenses')<a class="btn btn-primary" href="{{ route('expenses.create', array_filter(['departure' => $f['departure'] ?? null])) }}"><i class="ri-add-line me-1"></i>Record expense</a>@endcan
    </div>
  </div>
  @include('admin.includes.flash')
  @include('admin.includes.validation_errors')

  <div class="row g-3 mb-3">
    @foreach([['approved', 'Approved', 'success', 'Counts in profit'], ['pending', 'Waiting for approval', 'warning', 'Not counted yet'], ['void', 'Void / rejected', 'secondary', 'Kept on record, not counted']] as [$st, $label, $tone, $hint])
      <div class="col-md-4"><div class="card crm-tile h-100" style="border-top:3px solid var(--bs-{{ $tone }})"><div class="card-body">
        <div class="text-muted">{{ $label }}{{ $filtered ? ' (filtered)' : '' }}</div>
        <div class="fs-4 fw-semibold">{{ money($st === 'void' ? \App\Support\Money::add($sumOf('void'), $sumOf('rejected')) : $sumOf($st)) }}</div>
        <div class="text-muted">{{ $st === 'void' ? $countOf('void') + $countOf('rejected') : $countOf($st) }} {{ str('expense')->plural($st === 'void' ? $countOf('void') + $countOf('rejected') : $countOf($st)) }} · {{ $hint }}</div>
      </div></div></div>
    @endforeach
  </div>

  <div class="row g-3">
    <div class="col-xl-9">
      <div class="card tl-card"><div class="card-body p-0">
        <form class="msg-filters" method="get" action="{{ route('expenses.index') }}">
          @if(!empty($f['departure']))<input type="hidden" name="departure" value="{{ $f['departure'] }}">@endif
          <input class="form-control" type="date" name="from" value="{{ $f['from'] ?? '' }}" aria-label="From" style="flex:0 1 160px">
          <input class="form-control" type="date" name="to" value="{{ $f['to'] ?? '' }}" aria-label="To" style="flex:0 1 160px">
          <select class="form-select" name="category" aria-label="Category"><option value="">Any category</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected((int) ($f['category'] ?? 0) === $c->id)>{{ $c->name }}</option>@endforeach</select>
          <select class="form-select" name="scope" aria-label="Applies to"><option value="">Trips & overhead</option>@foreach(\App\Models\Expense::SCOPES as $k => $l)<option value="{{ $k }}" @selected(($f['scope'] ?? '') === $k)>{{ $l }}</option>@endforeach</select>
          <select class="form-select" name="status" aria-label="Status"><option value="">Any status</option>@foreach(\App\Models\Expense::STATUSES as $k => [$l])<option value="{{ $k }}" @selected(($f['status'] ?? '') === $k)>{{ $l }}</option>@endforeach</select>
          <input class="form-control" name="payee" value="{{ $f['payee'] ?? '' }}" list="payees" placeholder="Vendor / payee" aria-label="Vendor">
          <datalist id="payees">@foreach($payees as $p)<option value="{{ $p }}">@endforeach</datalist>
          <button class="btn btn-primary"><i class="ri-search-line"></i></button>
          @if($filtered)<a class="btn btn-light" href="{{ route('expenses.index') }}" aria-label="Clear filters"><i class="ri-close-line"></i></a>@endif
        </form>
        @if($expenses->isEmpty())
          <div class="crm-empty py-5"><i class="ri-bill-line"></i>{{ $filtered ? 'No expenses match.' : 'No expenses yet. Record coach rental, admissions, wages… against a trip date or as overhead.' }}</div>
        @else
        <form method="post" action="{{ route('expenses.approve') }}" id="approve-form">@csrf</form>
        <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table">
          <thead><tr>@if($canApprove)<th style="width:36px"><span class="visually-hidden">Select</span></th>@endif<th>Date</th><th>Payee</th><th>Applies to</th><th class="text-end">Amount</th><th>Status</th><th></th></tr></thead>
          <tbody>@foreach($expenses as $e)
            @php
              [$sl, $st] = \App\Models\Expense::STATUSES[$e->status];
            @endphp
            <tr>
              @if($canApprove)<td>@if($e->status === 'pending')<input class="form-check-input" type="checkbox" name="ids[]" value="{{ $e->id }}" form="approve-form" aria-label="Select">@endif</td>@endif
              <td class="text-nowrap">{{ $e->spent_on->format('M j, Y') }}</td>
              <td><span class="fw-semibold">{{ $e->payee }}</span><span class="sub">{{ $e->category?->name }}{{ $e->description ? ' · '.\Illuminate\Support\Str::limit($e->description, 60) : '' }}</span></td>
              <td>@if($e->scope === 'departure' && $e->departure)<a href="{{ route('departures.finance', $e->departure) }}">{{ $e->departure->tour?->name }}</a><span class="sub">{{ $e->departure->departs_at->format('M j, Y') }}</span>@elseif($e->scope === 'shared'){{ $e->allocations->count() }} dates<span class="sub">split {{ strtolower(\App\Models\Expense::ALLOCATIONS[$e->allocation] ?? '') }}</span>@else Overhead @endif</td>
              <td class="text-end fw-semibold">{{ money($e->amount, $e->currency) }}@if(\App\Support\Money::cmp($e->tax_amount, 0) > 0)<span class="sub">tax {{ money($e->tax_amount, $e->currency) }}</span>@endif</td>
              <td><span class="badge rounded-pill bg-{{ $st }} bg-opacity-10 text-{{ $st }}">{{ $sl }}</span>@if($e->status_reason)<span class="sub">{{ $e->status_reason }}</span>@endif</td>
              <td class="text-end text-nowrap"><button type="button" class="btn btn-light btn-sm" data-bs-toggle="modal" data-bs-target="#exp-{{ $e->id }}">Details</button></td>
            </tr>
          @endforeach</tbody>
        </table></div>
        @if($canApprove && $expenses->contains('status', 'pending'))<div class="p-3 d-flex justify-content-end"><button class="btn btn-primary" form="approve-form"><i class="ri-check-line me-1"></i>Approve selected</button></div>@endif
        <div class="p-3 pt-0">{{ $expenses->links() }}</div>
        @endif
      </div></div>
    </div>

    <div class="col-xl-3">
      <div class="card tl-card"><div class="card-body">
        <h5 class="mb-2">Categories</h5>
        @foreach($categories as $c)
          @can('manage-expense-categories')
            <form method="post" action="{{ route('expense-categories.update', $c) }}" class="d-flex gap-1 align-items-center py-1">@csrf @method('PUT')
              <input class="form-control {{ $c->is_active ? '' : 'text-muted' }}" name="name" value="{{ $c->name }}" aria-label="Category name">
              <input type="hidden" name="is_active" value="0"><input class="form-check-input flex-shrink-0" type="checkbox" name="is_active" value="1" @checked($c->is_active) title="In use" aria-label="In use" onchange="this.form.submit()">
            </form>
          @else
            <div class="py-1 {{ $c->is_active ? '' : 'text-muted' }}">{{ $c->name }}</div>
          @endcan
        @endforeach
        @can('manage-expense-categories')
          <form method="post" action="{{ route('expense-categories.store') }}" class="d-flex gap-1 mt-2">@csrf<input class="form-control" name="name" maxlength="100" placeholder="New category" aria-label="New category" required><button class="btn btn-light" aria-label="Add"><i class="ri-add-line"></i></button></form>
          <div class="form-text">Untick to stop using a category; past expenses keep it.</div>
        @endcan
      </div></div>
    </div>
  </div>

  @foreach($expenses as $e)
    @php
      [$sl, $st] = \App\Models\Expense::STATUSES[$e->status];
    @endphp
    <div class="modal fade" id="exp-{{ $e->id }}" tabindex="-1" aria-labelledby="exp-{{ $e->id }}-t" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
      <div class="modal-header"><h5 class="modal-title" id="exp-{{ $e->id }}-t">{{ $e->payee }} · {{ money($e->amount, $e->currency) }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body">
        <dl class="msg-facts">
          <dt>Date</dt><dd>{{ $e->spent_on->format('M j, Y') }}</dd>
          <dt>Category</dt><dd>{{ $e->category?->name }}</dd>
          <dt>Applies to</dt><dd>{{ \App\Models\Expense::SCOPES[$e->scope] }}@if($e->departure) — {{ $e->departure->tour?->name }}, {{ $e->departure->departs_at->format('M j, Y') }}@endif</dd>
          @if($e->scope === 'shared')<dt>Split</dt><dd>@foreach($e->allocations as $a)<div>{{ money($a->amount) }} · {{ $a->departure?->tour?->name }} {{ $a->departure?->departs_at->format('M j') }}</div>@endforeach</dd>@endif
          <dt>Amount</dt><dd>{{ money($e->amount, $e->currency) }} (tax {{ money($e->tax_amount, $e->currency) }})</dd>
          <dt>Paid by</dt><dd>{{ \App\Models\Expense::METHODS[$e->method] ?? $e->method }}{{ $e->reference ? ' · '.$e->reference : '' }}</dd>
          @if($e->description)<dt>Note</dt><dd>{{ $e->description }}</dd>@endif
          <dt>Receipt</dt><dd>@if($e->receipt_path)<a href="{{ route('expenses.receipt', $e) }}" target="_blank" rel="noopener"><i class="ri-attachment-2"></i> Open</a>@else<span class="text-muted">None</span>@endif</dd>
          <dt>Status</dt><dd><span class="badge rounded-pill bg-{{ $st }} bg-opacity-10 text-{{ $st }}">{{ $sl }}</span> {{ $e->status_reason }}</dd>
          <dt>Recorded</dt><dd>{{ $e->creator?->name ?? '—' }}, {{ $e->created_at->timezone($tz)->format('M j, Y g:i A') }}@if($e->approved_at)<br>{{ $e->status === 'approved' ? 'Approved' : 'Decided' }} by {{ $e->approver?->name ?? '—' }}, {{ $e->approved_at->timezone($tz)->format('M j, Y g:i A') }}@endif</dd>
        </dl>
      </div>
      <div class="modal-footer flex-wrap">
        @if($e->status === 'pending')
          @can('create-expenses')<a class="btn btn-light" href="{{ route('expenses.edit', $e) }}">Edit</a>@endcan
          @if($canApprove)
            <form method="post" action="{{ route('expenses.reject', $e) }}" class="d-flex gap-1">@csrf<input class="form-control" name="reason" placeholder="Reason to reject" aria-label="Reason" required><button class="btn btn-outline-danger">Reject</button></form>
          @endif
        @endif
        @if($canApprove && $e->status === 'approved')
          <form method="post" action="{{ route('expenses.void', $e) }}" class="d-flex gap-1 w-100">@csrf<input class="form-control" name="reason" placeholder="Why void it? (e.g. entered twice)" aria-label="Reason" required><button class="btn btn-outline-danger">Void</button></form>
        @endif
      </div>
    </div></div></div>
  @endforeach

</div></div></div>@include('admin.includes.footer')
