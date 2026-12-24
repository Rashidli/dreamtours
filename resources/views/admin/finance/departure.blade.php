@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
@php
  $tz = \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;
  $neg = fn ($v) => \App\Support\Money::cmp($v, 0) < 0 ? 'text-danger' : '';
  // "−CA$10", not "CA$-10".
  $m = fn ($v) => \App\Support\Money::cmp($v, 0) < 0 ? '−'.money(\App\Support\Money::sub('0', $v)) : money($v);
@endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div><h4 class="mb-0">Trip finance</h4><span class="text-muted">{{ $departure->tour?->name }} · {{ $departure->departs_at->format('D, M j, Y') }} · {{ $f['passengers'] }} {{ str('passenger')->plural($f['passengers']) }} in {{ $f['bookings'] }} {{ str('booking')->plural($f['bookings']) }}</span></div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-light" href="{{ route('tour-departures.passengers', $departure) }}"><i class="ri-group-line me-1"></i>Passengers</a>
      @can('create-expenses')<a class="btn btn-primary" href="{{ route('expenses.create', ['departure' => $departure->id]) }}"><i class="ri-add-line me-1"></i>Add expense</a>@endcan
    </div>
  </div>

  {{-- Booked, cash and profit are kept apart on purpose (§21). --}}
  <div class="row g-3 mb-3">
    <div class="col-lg-4"><div class="card crm-tile h-100" style="border-top:3px solid var(--bs-primary)"><div class="card-body">
      <div class="text-muted">Booked revenue</div><div class="fs-3 fw-semibold">{{ money($f['booked']) }}</div>
      <div class="text-muted">What live bookings owe after discounts — not cash.</div>
    </div></div></div>
    <div class="col-lg-4"><div class="card crm-tile h-100" style="border-top:3px solid var(--bs-info)"><div class="card-body">
      <div class="text-muted">Cash collected</div><div class="fs-3 fw-semibold">{{ money($f['collected']) }}</div>
      <div class="text-muted">Confirmed payments less refunds{{ \App\Support\Money::cmp($f['refunds'], 0) > 0 ? ' ('.money($f['refunds']).' refunded)' : '' }}. Still to collect: <b>{{ money($f['outstanding']) }}</b></div>
    </div></div></div>
    <div class="col-lg-4"><div class="card crm-tile h-100" style="border-top:3px solid var(--bs-{{ \App\Support\Money::cmp($f['projected'], 0) < 0 ? 'danger' : 'success' }})"><div class="card-body">
      <div class="text-muted">{{ $departed ? 'Profit (trip has left)' : 'Projected margin' }}</div><div class="fs-3 fw-semibold {{ $neg($departed ? $f['cash_position'] : $f['projected']) }}">{{ $m($departed ? $f['cash_position'] : $f['projected']) }}</div>
      <div class="text-muted">@if($departed)Cash collected − expenses − commissions. Projected was {{ $m($f['projected']) }}.@else Booked − expenses − commissions. Cash position now: <b class="{{ $neg($f['cash_position']) }}">{{ $m($f['cash_position']) }}</b> (not final profit).@endif</div>
    </div></div></div>
  </div>

  <div class="card tl-card mb-3"><div class="card-body">
    <table class="table mb-0 msg-table">
      <tbody>
        <tr><td>Confirmed passenger sales (booked)</td><td class="text-end">{{ money($f['booked']) }}</td></tr>
        <tr><td>Cash received so far</td><td class="text-end">{{ money($f['collected']) }}</td></tr>
        <tr><td>Outstanding balance</td><td class="text-end">{{ money($f['outstanding']) }}</td></tr>
        <tr><td>Trip expenses (approved)</td><td class="text-end">− {{ money($f['expenses']) }}</td></tr>
        <tr><td>Partner commissions</td><td class="text-end">− {{ money($f['commissions']) }}</td></tr>
        <tr class="fw-semibold"><td>Projected operating margin</td><td class="text-end {{ $neg($f['projected']) }}">{{ $m($f['projected']) }}</td></tr>
        <tr class="fw-semibold"><td>Cash position before future collections</td><td class="text-end {{ $neg($f['cash_position']) }}">{{ $m($f['cash_position']) }}</td></tr>
      </tbody>
    </table>
    <p class="text-muted mb-0 mt-2">Excludes business overhead and taxes. Expenses count once approved.</p>
  </div></div>

  <div class="row g-3">
    <div class="col-xl-6"><div class="card tl-card h-100"><div class="card-body p-0">
      <div class="p-3 pb-0"><h5>Expenses</h5></div>
      @if($expenses->isEmpty() && $allocations->isEmpty())
        <div class="crm-empty py-4"><i class="ri-bill-line"></i>No expenses on this date yet.</div>
      @else
      <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table">
        <tbody>
          @foreach($expenses as $e)<tr class="{{ $e->status === 'approved' ? '' : 'text-muted' }}"><td>{{ $e->payee }}<span class="sub">{{ $e->category?->name }} · {{ $e->spent_on->format('M j') }} · {{ \App\Models\Expense::STATUSES[$e->status][0] }}</span></td><td class="text-end">{{ money($e->amount) }}</td></tr>@endforeach
          @foreach($allocations as $a)<tr class="{{ $a->expense?->status === 'approved' ? '' : 'text-muted' }}"><td>{{ $a->expense?->payee }} <span class="badge rounded-pill bg-light text-body">shared</span><span class="sub">{{ $a->expense?->category?->name }} · share of {{ money($a->expense?->amount ?? 0) }} · {{ \App\Models\Expense::STATUSES[$a->expense?->status ?? 'void'][0] }}</span></td><td class="text-end">{{ money($a->amount) }}</td></tr>@endforeach
        </tbody>
      </table></div>
      @endif
      <div class="p-3"><a href="{{ route('expenses.index', ['departure' => $departure->id]) }}">All expenses of this date</a></div>
    </div></div></div>

    <div class="col-xl-6"><div class="card tl-card h-100"><div class="card-body p-0">
      <div class="p-3 pb-0"><h5>Payments received</h5></div>
      @if($payments->isEmpty())
        <div class="crm-empty py-4"><i class="ri-money-dollar-circle-line"></i>No confirmed payments yet.</div>
      @else
      <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table"><tbody>
        @foreach($payments as $p)<tr><td><a href="{{ route('bookings.show', $p->booking_id) }}">{{ $p->booking?->reference }}</a> {{ $p->booking?->first_name }} {{ $p->booking?->last_name }}<span class="sub">{{ $p->paid_on?->format('M j, Y') }} · {{ \App\Models\BookingPayment::METHODS[$p->method] ?? $p->method }}{{ $p->booking?->status === 'cancelled' ? ' · booking cancelled' : '' }}</span></td><td class="text-end {{ $p->kind === 'refund' ? 'text-danger' : '' }}">{{ $p->kind === 'refund' ? '− ' : '' }}{{ money($p->amount) }}</td></tr>@endforeach
      </tbody></table></div>
      @endif
      @if($commissions->isNotEmpty())
        <div class="p-3 pb-0"><h5>Partner commissions</h5></div>
        <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table"><tbody>
          @foreach($commissions as $c)<tr><td>{{ $c->partner?->name }}<span class="sub">{{ $c->booking?->reference ?? 'Volume bonus' }} · {{ \App\Models\PartnerCommission::STATUSES[$c->status][0] }}</span></td><td class="text-end">{{ money($c->amount) }}</td></tr>@endforeach
        </tbody></table></div>
      @endif
    </div></div></div>
  </div>

</div></div></div>@include('admin.includes.footer')
