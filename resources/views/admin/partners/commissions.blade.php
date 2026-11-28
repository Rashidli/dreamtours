@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
@php
  $tz = \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;
  $canApprove = auth()->user()->can('approve-commissions') && $status === 'eligible';
@endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div><h4 class="mb-0">Commissions</h4><span class="text-muted">{{ \App\Models\PartnerCommission::STATUSES[$status][2] }}</span></div>
    <div class="d-flex flex-wrap gap-2">
      <div class="btn-group"><a class="btn btn-outline-secondary" href="{{ request()->fullUrlWithQuery(['export' => 'xlsx', 'page' => null, 'status' => $status]) }}" title="Download this tab"><i class="ri-file-excel-2-line"></i> Excel</a><a class="btn btn-outline-secondary" href="{{ request()->fullUrlWithQuery(['export' => 'csv', 'page' => null, 'status' => $status]) }}">CSV</a><a class="btn btn-outline-secondary" href="{{ request()->fullUrlWithQuery(['export' => 'xlsx', 'page' => null, 'status' => 'all']) }}" title="Every commission, all statuses">All (Excel)</a></div>
    <a class="btn btn-light" href="{{ route('partners.index') }}"><i class="ri-hand-heart-line me-1"></i>Partners</a>
    </div>
  </div>

  <div class="card tl-card"><div class="card-body p-0">
    <div class="tl-tabs-bar"><div class="tl-tabs" role="navigation" aria-label="Status">
      @foreach(\App\Models\PartnerCommission::STATUSES as $k => [$l])<a class="tl-tab {{ $status === $k ? 'active' : '' }}" href="{{ route('partners.commissions', array_filter(['status' => $k, 'partner' => $f['partner'] ?? null])) }}">{{ $l }} <span class="text-muted">{{ $counts[$k] ?? 0 }}</span></a>@endforeach
    </div></div>
    <form class="msg-filters" method="get" action="{{ route('partners.commissions') }}"><input type="hidden" name="status" value="{{ $status }}">
      <select class="form-select" name="partner" aria-label="Partner" onchange="this.form.submit()"><option value="">All partners</option>@foreach($partners as $p)<option value="{{ $p->id }}" @selected((int) ($f['partner'] ?? 0) === $p->id)>{{ $p->name }}</option>@endforeach</select>
    </form>
    @if($rows->isEmpty())
      <div class="crm-empty py-5"><i class="ri-money-dollar-box-line"></i>Nothing here.</div>
    @else
    <form method="post" action="{{ route('partners.approve') }}">@csrf
    <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table">
      <thead><tr>@if($canApprove)<th style="width:36px"><input class="form-check-input" type="checkbox" aria-label="Select all" onclick="this.closest('table').querySelectorAll('tbody input').forEach(i => i.checked = this.checked)"></th>@endif<th>Partner</th><th>Booking</th><th>Passengers × rate</th><th class="text-end">Amount</th></tr></thead>
      <tbody>@foreach($rows as $c)
        <tr>@if($canApprove)<td><input class="form-check-input" type="checkbox" name="ids[]" value="{{ $c->id }}" aria-label="Select"></td>@endif
          <td><a href="{{ route('partners.show', $c->partner_id) }}">{{ $c->partner?->name }}</a><span class="sub">{{ $c->partner?->code }}</span></td>
          <td>@if($c->booking)<a href="{{ route('bookings.show', $c->booking) }}">{{ $c->booking->reference }}</a> {{ $c->booking->first_name }} {{ $c->booking->last_name }}<span class="sub">{{ $c->booking->tour?->name }} · {{ $c->booking->departure?->departs_at->format('M j, Y') }}</span>@else — @endif @if($c->note)<span class="sub">{{ $c->note }}</span>@endif</td>
          <td>{{ $c->quantity }} × {{ money($c->rate, $c->currency) }}</td>
          <td class="text-end fw-semibold {{ \App\Support\Money::cmp($c->amount, 0) < 0 ? 'text-danger' : '' }}">{{ money($c->amount, $c->currency) }}</td></tr>
      @endforeach</tbody>
    </table></div>
    @if($canApprove)<div class="p-3 d-flex justify-content-end"><button class="btn btn-primary"><i class="ri-check-line me-1"></i>Approve selected</button></div>@endif
    </form>
    <div class="p-3 pt-0">{{ $rows->links() }}</div>
    @endif
  </div></div>
  @if($status === 'approved')<p class="text-muted mt-2"><i class="ri-information-line me-1"></i>To pay, open the partner and use “Pay”. Negative rows are claw backs and are deducted from the next payout.</p>@endif

</div></div></div>@include('admin.includes.footer')
