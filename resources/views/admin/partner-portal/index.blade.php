@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
@php
  $tz = \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;
  $newLink = session('new_link');
  $dateLabel = fn ($d) => ($d->tour?->name ?? '').' · '.$d->departs_at->format('D, M j, Y');
@endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div><h4 class="mb-0">Hello, {{ $partner->name }}</h4><span class="text-muted">Partner code {{ $partner->code }}{{ $partner->status === 'paused' ? ' · paused: new links are not available' : '' }}</span></div>
  </div>

  <div class="row g-3 mb-3">
    @foreach([['earned', 'Earned', 'success', 'Eligible, approved and paid'], ['approved', 'Approved to pay', 'primary', 'In your next payout'], ['paid', 'Paid to you', 'secondary', 'All payouts'], ['pending', 'Pending', 'warning', 'Bookings not fully paid yet']] as [$k, $l, $tone, $hint])
      <div class="col-6 col-xl-3"><div class="card crm-tile h-100" style="border-top:3px solid var(--bs-{{ $tone }})"><div class="card-body"><div class="text-muted">{{ $l }}</div><div class="fs-4 fw-semibold">{{ money($totals[$k]) }}</div><div class="text-muted">{{ $hint }}</div></div></div></div>
    @endforeach
  </div>

  <div class="row g-3">
    <div class="col-xl-4">
      <div class="card tl-card"><div class="card-body">
        <div class="tf-head"><div class="tf-icon"><i class="ri-links-line"></i></div><div><h5>Your referral link</h5><p>Share it anywhere. People who book within {{ \App\Support\Partners::days() }} days of opening it count for you.</p></div></div>
        <div class="input-group"><input class="form-control" value="{{ $partner->referralUrl() }}" readonly aria-label="Referral link"><button type="button" class="btn btn-primary" data-copy="{{ $partner->referralUrl() }}"><i class="ri-file-copy-line"></i></button></div>
      </div></div>

      @if($partner->status === 'active')
      <div class="card tl-card mt-3"><div class="card-body">
        <div class="tf-head"><div class="tf-icon"><i class="ri-link-m"></i></div><div><h5>Registration link for one date</h5><p>Must be opened within {{ \App\Support\RegistrationLinks::minutes() }} minutes. Use it to register a customer yourself, or send it to them.</p></div></div>
        <form method="post" action="{{ route('partner-portal.link') }}">@csrf
          <label class="form-label" for="pl-date">Date</label>
          <select class="form-select mb-2" id="pl-date" name="tour_departure_id" required><option value="">Choose a date…</option>@foreach($departures as $d)<option value="{{ $d->id }}">{{ $dateLabel($d) }} · {{ $d->available_seats }} left</option>@endforeach</select>
          <input class="form-control mb-2" name="note" maxlength="255" placeholder="Note for yourself (optional)" aria-label="Note">
          <button class="btn btn-primary w-100">Create link</button>
        </form>
        @foreach($links as $l)
          @php
            $url = \App\Support\RegistrationLinks::urlFor($l);
          @endphp
          <div class="d-flex justify-content-between align-items-center py-2 border-bottom"><span>{{ $l->departure ? $dateLabel($l->departure) : '—' }}<span class="sub text-muted d-block">{{ ucfirst($l->state()) }}</span></span>@if($url)<button type="button" class="btn btn-light btn-sm" data-copy="{{ $url }}">Copy</button>@endif</div>
        @endforeach
      </div></div>
      @endif

      <div class="card tl-card mt-3"><div class="card-body">
        <h5 class="mb-3">Sales by tour</h5>
        @forelse($byTour as $tour => $s)
          <div class="d-flex justify-content-between py-1 border-bottom"><span>{{ $tour }}</span><span class="text-muted">{{ $s['bookings'] }} {{ str('booking')->plural($s['bookings']) }} · {{ $s['paid_passengers'] }}/{{ $s['passengers'] }} paid</span></div>
        @empty
          <p class="text-muted mb-0">No bookings yet.</p>
        @endforelse
      </div></div>
    </div>

    <div class="col-xl-8">
      <div class="card tl-card"><div class="card-body p-0">
        <div class="p-3 pb-0"><h5>Your bookings</h5></div>
        @if($bookings->isEmpty())
          <div class="crm-empty py-4"><i class="ri-calendar-check-line"></i>No bookings yet. Share your link to get started.</div>
        @else
        <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table">
          <thead><tr><th>Customer</th><th>Trip</th><th class="text-end">Passengers</th><th>Status</th></tr></thead>
          <tbody>@foreach($bookings as $b)
            <tr><td>{{ $b->first_name }} {{ $b->last_name }}<span class="sub">{{ $b->reference }}</span></td>
              <td>{{ $b->tour?->name }}<span class="sub">{{ $b->departure?->departs_at->format('M j, Y') }}</span></td>
              <td class="text-end">{{ $b->participant_count }}</td>
              <td>{{ \App\Models\Booking::STATUSES[$b->status] ?? $b->status }}<span class="sub">{{ \App\Models\Booking::PAYMENT_STATUSES[$b->payment_status] ?? '' }}</span></td></tr>
          @endforeach</tbody>
        </table></div>
        @endif
      </div></div>

      <div class="card tl-card mt-3"><div class="card-body p-0">
        <div class="p-3 pb-0"><h5>Commissions</h5></div>
        @if($commissions->isEmpty())
          <div class="crm-empty py-4"><i class="ri-money-dollar-box-line"></i>Commissions appear here when your bookings come in. They are earned once a booking is confirmed and paid in full.</div>
        @else
        <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table">
          <thead><tr><th>Booking</th><th>Passengers × rate</th><th class="text-end">Amount</th><th>Status</th></tr></thead>
          <tbody>@foreach($commissions as $c)
            @php
              [$cl, $ct, $ch] = \App\Models\PartnerCommission::STATUSES[$c->status];
            @endphp
            <tr><td>{{ $c->booking?->reference ?? ($c->kind === 'bonus' ? 'Volume bonus' : '') }}<span class="sub">{{ $c->booking?->tour?->name }} · {{ $c->booking?->departure?->departs_at->format('M j, Y') }}</span>@if($c->note)<span class="sub">{{ $c->note }}</span>@endif</td>
              <td>{{ $c->quantity }} × {{ money($c->rate, $c->currency) }}</td>
              <td class="text-end fw-semibold {{ \App\Support\Money::cmp($c->amount, 0) < 0 ? 'text-danger' : '' }}">{{ money($c->amount, $c->currency) }}</td>
              <td><span class="badge rounded-pill bg-{{ $ct }} bg-opacity-10 text-{{ $ct }}" title="{{ $ch }}">{{ $cl }}</span></td></tr>
          @endforeach</tbody>
        </table></div>
        @endif
      </div></div>

      <div class="row g-3 mt-0">
        <div class="col-lg-6"><div class="card tl-card h-100"><div class="card-body">
          <h5 class="mb-3">Payouts</h5>
          @forelse($payouts as $po)
            <div class="d-flex justify-content-between py-1 border-bottom"><span>{{ $po->paid_on->format('M j, Y') }}<span class="text-muted"> · {{ \App\Http\Controllers\Admin\PartnerController::METHODS[$po->method] ?? $po->method }}</span></span><span class="fw-semibold">{{ money($po->amount, $po->currency) }}</span></div>
          @empty
            <p class="text-muted mb-0">No payouts yet.</p>
          @endforelse
        </div></div></div>
        <div class="col-lg-6"><div class="card tl-card h-100"><div class="card-body">
          <h5 class="mb-3">Your leads</h5>
          @forelse($leads as $lead)
            <div class="d-flex justify-content-between py-1 border-bottom"><span>{{ $lead->first_name }} {{ $lead->last_name }}</span><span class="text-muted">{{ $lead->stage?->name }}</span></div>
          @empty
            <p class="text-muted mb-0">No enquiries yet.</p>
          @endforelse
        </div></div></div>
      </div>
    </div>
  </div>

  @if($newLink)
    <div class="modal fade" id="rl-new" tabindex="-1" aria-labelledby="rl-new-t" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
      <div class="modal-header"><h5 class="modal-title" id="rl-new-t">Link ready</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body"><div class="input-group"><input class="form-control" value="{{ $newLink['url'] }}" readonly aria-label="Link"><button type="button" class="btn btn-primary" data-copy="{{ $newLink['url'] }}">Copy</button></div>
        <p class="mt-3 mb-0">Must be opened before {{ \Illuminate\Support\Carbon::parse($newLink['expires'])->timezone($tz)->format('g:i A') }}.</p></div>
      <div class="modal-footer"><a class="btn btn-light" href="https://wa.me/?text={{ rawurlencode('Your DreamTour registration link: '.$newLink['url']) }}" target="_blank" rel="noopener"><i class="ri-whatsapp-line me-1"></i>WhatsApp</a><button type="button" class="btn btn-primary" data-bs-dismiss="modal">Done</button></div>
    </div></div></div>
  @endif

</div></div></div>
<script>
(function () {
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy]'); if (!b) return;
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(b.dataset.copy).then(function () { if (window.dtToast) window.dtToast('Link copied.'); }); else window.prompt('Copy the link:', b.dataset.copy);
  });
  var fresh = document.getElementById('rl-new');
  if (fresh) window.addEventListener('load', function () { if (window.bootstrap) new bootstrap.Modal(fresh).show(); });
})();
</script>
@include('admin.includes.footer')
