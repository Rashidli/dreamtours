@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
@php
  $tz = \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;
  [$stLabel, $stTone] = \App\Models\Partner::STATUSES[$partner->status];
  $tabUrl = fn ($t) => route('partners.show', [$partner, 'tab' => $t]);
  $canApprove = auth()->user()->can('approve-commissions');
  $canPay = auth()->user()->can('pay-commissions');
  $payableTotal = \App\Support\Money::add('0', ...$payable->pluck('amount')->all());
@endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div><div class="d-flex align-items-center gap-2"><a class="btn btn-light btn-sm" href="{{ route('partners.index') }}" aria-label="All partners"><i class="ri-arrow-left-line"></i></a><h4 class="mb-0">{{ $partner->name }}</h4><span class="badge rounded-pill bg-{{ $stTone }} bg-opacity-10 text-{{ $stTone }}">{{ $stLabel }}</span></div>
      <span class="text-muted">{{ $partner->code }}{{ $partner->company ? ' · '.$partner->company : '' }}{{ $partner->email ? ' · '.$partner->email : '' }}{{ $partner->phone ? ' · '.$partner->phone : '' }}</span></div>
    <div class="d-flex flex-wrap gap-2">
      <button type="button" class="btn btn-light" data-copy="{{ $partner->referralUrl() }}"><i class="ri-links-line me-1"></i>Copy referral link</button>
      @can('edit-partners')<button class="btn btn-light" data-bs-toggle="modal" data-bs-target="#partner-edit"><i class="ri-pencil-line me-1"></i>Edit</button>@endcan
      @if($canPay && $payable->isNotEmpty() && \App\Support\Money::cmp($payableTotal, 0) > 0)<button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#partner-pay"><i class="ri-hand-coin-line me-1"></i>Pay {{ money($payableTotal) }}</button>@endif
    </div>
  </div>
  @include('admin.includes.validation_errors')

  <div class="row g-3 mb-3">
    @foreach([['eligible', 'To approve', 'info', 'Earned: confirmed and paid in full'], ['approved', 'To pay', 'primary', 'Approved, not paid yet'], ['paid', 'Paid', 'success', 'All payouts so far'], ['pending', 'Pending', 'secondary', 'Bookings not paid in full yet']] as [$key, $label, $tone, $hint])
      <div class="col-6 col-xl-3"><div class="card crm-tile h-100" style="border-top:3px solid var(--bs-{{ $tone }})"><div class="card-body"><div class="text-muted">{{ $label }}</div><div class="fs-4 fw-semibold">{{ money($totals[$key]) }}</div><div class="text-muted">{{ $hint }}</div></div></div></div>
    @endforeach
  </div>

  <div class="row g-3">
    <div class="col-xl-8">
      <div class="card tl-card"><div class="card-body p-0">
        <div class="tl-tabs-bar"><div class="tl-tabs" role="navigation" aria-label="Partner sections">
          @foreach(['commissions' => 'Commissions', 'bookings' => 'Bookings', 'rules' => 'Rates', 'payouts' => 'Payouts'] as $t => $l)<a class="tl-tab {{ $tab === $t ? 'active' : '' }}" href="{{ $tabUrl($t) }}">{{ $l }}</a>@endforeach
        </div></div>

        @if($tab === 'commissions')
          @if($commissions->isEmpty())
            <div class="crm-empty py-5"><i class="ri-money-dollar-box-line"></i>No commissions yet. They appear as soon as a booking comes in through this partner.</div>
          @else
          <form method="post" action="{{ route('partners.approve') }}" id="approve-form">@csrf
          <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table">
            <thead><tr>@if($canApprove)<th style="width:36px"><span class="visually-hidden">Select</span></th>@endif<th>Booking</th><th>Passengers × rate</th><th class="text-end">Amount</th><th>Status</th></tr></thead>
            <tbody>
            @foreach($commissions as $c)
              <tr>
                @if($canApprove)<td>@if($c->status === 'eligible')<input class="form-check-input" type="checkbox" name="ids[]" value="{{ $c->id }}" aria-label="Approve {{ $c->booking?->reference }}">@endif</td>@endif
                <td>@if($c->booking)<a href="{{ route('bookings.show', $c->booking) }}">{{ $c->booking->reference }}</a> {{ $c->booking->first_name }} {{ $c->booking->last_name }}<span class="sub">{{ $c->booking->tour?->name }} · {{ $c->booking->departure?->departs_at->format('M j, Y') }}</span>@else<span class="text-muted">{{ $c->kind === 'bonus' ? 'Volume bonus' : 'Booking removed' }}</span>@endif
                  @if($c->note)<span class="sub">{{ $c->note }}</span>@endif</td>
                <td>{{ $c->quantity }} × {{ money($c->rate, $c->currency) }}<span class="sub">{{ $c->rule_snapshot['scope'] ?? '' }}</span></td>
                <td class="text-end fw-semibold {{ \App\Support\Money::cmp($c->amount, 0) < 0 ? 'text-danger' : '' }}">{{ money($c->amount, $c->currency) }}</td>
                <td>@php [$cl, $ct, $ch] = \App\Models\PartnerCommission::STATUSES[$c->status]; @endphp<span class="badge rounded-pill bg-{{ $ct }} bg-opacity-10 text-{{ $ct }}" title="{{ $ch }}">{{ $cl }}</span>
                  <span class="sub">@if($c->status === 'paid')paid {{ $c->payout?->paid_on?->format('M j, Y') }}@elseif($c->status === 'reversed'){{ $c->reversed_reason }}@elseif($c->approved_at)approved {{ $c->approved_at->timezone($tz)->format('M j') }}@endif</span></td>
              </tr>
            @endforeach
            </tbody>
          </table></div>
          @if($canApprove && $commissions->contains('status', 'eligible'))<div class="p-3 d-flex justify-content-end"><button class="btn btn-primary"><i class="ri-check-line me-1"></i>Approve selected</button></div>@endif
          </form>
          <div class="p-3 pt-0">{{ $commissions->links() }}</div>
          @endif
        @elseif($tab === 'bookings')
          @if($bookings->isEmpty())
            <div class="crm-empty py-5"><i class="ri-calendar-check-line"></i>No bookings through this partner yet.</div>
          @else
          <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table">
            <thead><tr><th>Booking</th><th>Trip</th><th class="text-end">Passengers</th><th>Status</th></tr></thead>
            <tbody>@foreach($bookings as $b)
              <tr><td><a href="{{ route('bookings.show', $b) }}">{{ $b->reference }}</a><span class="sub">{{ $b->first_name }} {{ $b->last_name }}</span></td>
                <td>{{ $b->tour?->name }}<span class="sub">{{ $b->departure?->departs_at->format('M j, Y') }}</span></td>
                <td class="text-end">{{ $b->participant_count }}</td>
                <td>{{ \App\Models\Booking::STATUSES[$b->status] ?? $b->status }}<span class="sub">{{ \App\Models\Booking::PAYMENT_STATUSES[$b->payment_status] ?? $b->payment_status }}</span></td></tr>
            @endforeach</tbody>
          </table></div>
          <div class="p-3">{{ $bookings->links() }}</div>
          @endif
        @elseif($tab === 'rules')
          <div class="p-3">@include('admin.partners._rules', ['rules' => $partner->rules, 'partner' => $partner, 'title' => 'Rates for '.$partner->name, 'hint' => 'These beat the default commission. The most specific wins: trip date, tour, price band, then any trip.'])</div>
          <div class="px-3 pb-3"><div class="card tl-card"><div class="card-body">
            <div class="tf-head"><div class="tf-icon"><i class="ri-coupon-3-line"></i></div><div><h5>Promo codes</h5><p>A booking made with one of these codes counts as {{ $partner->name }}'s sale (it does not change the price).</p></div></div>
            @forelse($partner->promoCodes as $promo)
              <div class="d-flex justify-content-between align-items-center py-2 border-bottom {{ $promo->is_active ? '' : 'text-muted' }}">
                <div><span class="fw-semibold font-monospace">{{ $promo->code }}</span> · {{ $promo->scopeLabel() }}@unless($promo->is_active) <span class="badge rounded-pill bg-light text-body">Off</span>@endunless</div>
                @can('edit-partners')<form method="post" action="{{ route('partners.promo.toggle', [$partner, $promo]) }}">@csrf<button class="btn btn-link btn-sm p-0">{{ $promo->is_active ? 'Switch off' : 'Switch on' }}</button></form>@endcan
              </div>
            @empty
              <p class="text-muted mb-0">No promo codes yet — the referral link still works.</p>
            @endforelse
            @can('edit-partners')
            <details class="mt-3"><summary class="fw-semibold" style="cursor:pointer">Add a promo code</summary>
              <form method="post" action="{{ route('partners.promo.store', $partner) }}" class="mt-2" data-rule-form>@csrf
                <div class="mb-2"><label class="form-label" for="promo-code">Code</label><input class="form-control text-uppercase" id="promo-code" name="code" maxlength="40" required value="{{ old('code', $partner->code) }}"></div>
                <div class="mb-2"><label class="form-label" for="promo-scope">Valid for</label><select class="form-select" id="promo-scope" name="scope" data-rule-scope><option value="any">Any trip</option><option value="tour">One tour</option><option value="date">One trip date</option></select></div>
                <div class="mb-2" data-scope="tour" hidden><label class="form-label" for="promo-tour">Tour</label><select class="form-select" id="promo-tour" name="tour_id"><option value="">Choose…</option>@foreach($tours as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></div>
                <div class="mb-2" data-scope="date" hidden><label class="form-label" for="promo-date">Trip date</label><select class="form-select" id="promo-date" name="tour_departure_id"><option value="">Choose…</option>@foreach($dates as $d)<option value="{{ $d->id }}">{{ $d->departs_at->format('M j, Y') }} — {{ $d->tour?->name }}</option>@endforeach</select></div>
                <button class="btn btn-primary w-100">Add code</button>
              </form>
            </details>
            @endcan
          </div></div></div>
        @else
          @if($payouts->isEmpty())
            <div class="crm-empty py-5"><i class="ri-hand-coin-line"></i>No payouts yet.</div>
          @else
          <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table">
            <thead><tr><th>Paid on</th><th>Method</th><th class="text-end">Amount</th><th>Evidence</th></tr></thead>
            <tbody>@foreach($payouts as $po)
              <tr><td>{{ $po->paid_on->format('M j, Y') }}<span class="sub">{{ $po->commissions_count }} {{ str('row')->plural($po->commissions_count) }} · by {{ $po->creator?->name ?? '—' }}</span></td>
                <td>{{ $methods[$po->method] ?? $po->method }}<span class="sub">{{ $po->reference }}{{ $po->note ? ' · '.$po->note : '' }}</span></td>
                <td class="text-end fw-semibold">{{ money($po->amount, $po->currency) }}</td>
                <td>@if($po->evidence_path)<a href="{{ route('partners.payouts.evidence', $po) }}" target="_blank" rel="noopener"><i class="ri-attachment-2"></i> Open</a>@else<span class="text-muted">—</span>@endif</td></tr>
            @endforeach</tbody>
          </table></div>
          @endif
        @endif
      </div></div>
    </div>

    <div class="col-xl-4">
      <div class="card tl-card"><div class="card-body">
        <div class="tf-head"><div class="tf-icon"><i class="ri-links-line"></i></div><div><h5>Referral link</h5><p>Anyone who opens it is remembered for {{ \App\Support\Partners::days() }} days; their bookings and requests count for {{ $partner->name }}.</p></div></div>
        <div class="input-group"><input class="form-control" value="{{ $partner->referralUrl() }}" readonly aria-label="Referral link"><button type="button" class="btn btn-light" data-copy="{{ $partner->referralUrl() }}" aria-label="Copy"><i class="ri-file-copy-line"></i></button></div>
        @if($partner->payout_instructions)<h6 class="mt-3 mb-1">How to pay</h6><p class="mb-0" style="white-space:pre-wrap">{{ $partner->payout_instructions }}</p>@endif
      </div></div>

      <div class="card tl-card mt-3"><div class="card-body">
        <div class="tf-head"><div class="tf-icon"><i class="ri-user-shared-line"></i></div><div><h5>Partner login</h5><p>They see only their own customers, bookings, commissions and payouts, and can make registration links.</p></div></div>
        @forelse($partner->users as $u)
          <div class="py-1"><i class="ri-user-line me-1"></i>{{ $u->name }} <span class="text-muted">{{ $u->email }}</span></div>
        @empty
          <p class="text-muted">No login yet.</p>
        @endforelse
        @can('edit-partners')
          <details class="mt-2"><summary class="fw-semibold" style="cursor:pointer">Create a login</summary>
            <form method="post" action="{{ route('partners.portal-user', $partner) }}" class="mt-2">@csrf
              <div class="mb-2"><label class="form-label" for="pu-name">Name</label><input class="form-control" id="pu-name" name="name" value="{{ old('name', $partner->name) }}" required></div>
              <div class="mb-2"><label class="form-label" for="pu-email">Email (to sign in)</label><input class="form-control" id="pu-email" type="email" name="email" value="{{ old('email', $partner->email) }}" required></div>
              <div class="mb-2"><label class="form-label" for="pu-pass">Password</label><input class="form-control" id="pu-pass" type="text" name="password" minlength="10" autocomplete="new-password" required><div class="form-text">At least 10 characters. Give it to them by phone or in person.</div></div>
              <button class="btn btn-primary w-100">Create login</button>
            </form>
          </details>
        @endcan
      </div></div>
      @if($partner->notes)<div class="card tl-card mt-3"><div class="card-body"><h6>Notes</h6><p class="mb-0" style="white-space:pre-wrap">{{ $partner->notes }}</p></div></div>@endif
    </div>
  </div>

  @can('edit-partners')
  <div class="modal fade" id="partner-edit" tabindex="-1" aria-labelledby="partner-edit-t" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form method="post" action="{{ route('partners.update', $partner) }}">@csrf @method('PUT')
      <div class="modal-header"><h5 class="modal-title" id="partner-edit-t">Edit partner</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body">@include('admin.partners._form', ['partner' => $partner])</div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save</button></div>
    </form>
  </div></div></div>
  @endcan

  @if($canPay && $payable->isNotEmpty())
  <div class="modal fade" id="partner-pay" tabindex="-1" aria-labelledby="partner-pay-t" aria-hidden="true"><div class="modal-dialog modal-lg"><div class="modal-content">
    <form method="post" action="{{ route('partners.pay', $partner) }}" enctype="multipart/form-data" id="pay-form">@csrf
      <div class="modal-header"><h5 class="modal-title" id="partner-pay-t">Pay {{ $partner->name }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body">
        <div class="msg-recipients mb-3">
          @foreach($payable as $c)
            <label class="msg-recipient"><input class="form-check-input" type="checkbox" name="ids[]" value="{{ $c->id }}" data-amount="{{ $c->amount }}" checked>
              <span class="flex-grow-1">{{ $c->booking?->reference ?? ($c->kind === 'bonus' ? 'Volume bonus' : 'Booking removed') }} <span class="text-muted">{{ $c->quantity }} × {{ money($c->rate) }}</span>@if($c->note)<span class="sub">{{ $c->note }}</span>@endif</span>
              <span class="fw-semibold {{ \App\Support\Money::cmp($c->amount, 0) < 0 ? 'text-danger' : '' }}">{{ money($c->amount, $c->currency) }}</span></label>
          @endforeach
        </div>
        <div class="d-flex justify-content-between fw-semibold mb-3"><span>Total of this payout</span><span id="pay-total">{{ money($payableTotal) }}</span></div>
        <div class="row g-2">
          <div class="col-md-4"><label class="form-label" for="pay-date">Paid on</label><input class="form-control" id="pay-date" type="date" name="paid_on" max="{{ now()->timezone($tz)->toDateString() }}" value="{{ now()->timezone($tz)->toDateString() }}" required></div>
          <div class="col-md-4"><label class="form-label" for="pay-method">Method</label><select class="form-select" id="pay-method" name="method">@foreach($methods as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
          <div class="col-md-4"><label class="form-label" for="pay-ref">Reference</label><input class="form-control" id="pay-ref" name="reference" maxlength="120" placeholder="e.g. e-Transfer ID"></div>
          <div class="col-md-6"><label class="form-label" for="pay-ev">Evidence <span class="text-muted fw-normal">(screenshot or PDF)</span></label><input class="form-control" id="pay-ev" type="file" name="evidence" accept="image/*,.heic,.pdf"></div>
          <div class="col-md-6"><label class="form-label" for="pay-note">Note</label><input class="form-control" id="pay-note" name="note" maxlength="500"></div>
        </div>
        @if($partner->payout_instructions)<p class="text-muted mt-3 mb-0"><i class="ri-information-line me-1"></i>{{ $partner->payout_instructions }}</p>@endif
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" data-confirm="Record this payout as paid? The selected commissions are marked paid and cannot be paid again." data-confirm-button="Record payout">Record payout</button></div>
    </form>
  </div></div></div>
  @endif

</div></div></div>
<script>
(function () {
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy]'); if (!b) return;
    var done = function () { if (window.dtToast) window.dtToast('Link copied.'); };
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(b.dataset.copy).then(done); else window.prompt('Copy the link:', b.dataset.copy);
  });
  var form = document.getElementById('pay-form');
  if (form) form.addEventListener('change', function () {
    var cents = 0; form.querySelectorAll('input[name="ids[]"]:checked').forEach(function (i) { cents += Math.round(parseFloat(i.dataset.amount) * 100); });
    document.getElementById('pay-total').textContent = 'CA$' + (cents / 100).toFixed(2);
  });
})();
</script>
@include('admin.includes.footer')
