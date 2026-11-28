@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-finance.css') }}?v={{ @filemtime(public_path('assets/css/admin-finance.css')) }}">
@php
  $M = \App\Support\Money::class;
  $m = fn ($v) => $M::cmp($v, 0) < 0 ? '−'.money($M::sub('0', $v)) : money($v);
  $neg = fn ($v) => $M::cmp($v, 0) < 0 ? 'is-neg' : '';
  $q = fn (array $extra = []) => array_filter(array_merge(['preset' => $f['preset'], 'from' => $f['preset'] === 'custom' ? $f['from'] : null, 'to' => $f['preset'] === 'custom' ? $f['to'] : null, 'tour' => $f['tour'] ?? null, 'destination' => $f['destination'] ?? null, 'category' => $f['category'] ?? null, 'payee' => $f['payee'] ?? null, 'method' => $f['method'] ?? null], $extra));
  $period = \Illuminate\Support\Carbon::parse($f['from'])->format('M j, Y').' – '.\Illuminate\Support\Carbon::parse($f['to'])->format('M j, Y');
  $adsCat = \App\Models\ExpenseCategory::where('key', 'marketing')->value('id');
  $chart = collect($months)->map(fn ($r) => ['label' => $r['label'], 'cash' => (float) $r['cash'], 'expenses' => (float) $r['expenses']])->values();
  $maxCat = (float) ($by_category->max('total') ?: 1);
@endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div><h4 class="mb-0">Finance</h4><span class="text-muted">{{ $period }}</span></div>
    <div class="btn-group" role="group" aria-label="Download">
      @foreach(['xlsx' => 'Excel', 'csv' => 'CSV', 'pdf' => 'PDF'] as $fmt => $l)<a class="btn btn-light" href="{{ route('finance.index', $q(['export' => $fmt])) }}"><i class="ri-download-2-line me-1"></i>{{ $l }}</a>@endforeach
    </div>
  </div>

  {{-- Filters: one row above everything they control. --}}
  <form class="card tl-card mb-3" method="get" action="{{ route('finance.index') }}"><div class="card-body fin-filters">
    <div class="tl-tabs" role="radiogroup" aria-label="Period">
      @foreach(\App\Http\Controllers\Admin\FinanceController::PRESETS as $k => $l)
        <input type="radio" class="btn-check" name="preset" id="p-{{ $k }}" value="{{ $k }}" @checked($f['preset'] === $k) onchange="this.form.querySelector('.fin-custom').hidden = this.value !== 'custom'; if (this.value !== 'custom') this.form.submit()"><label class="tl-tab" for="p-{{ $k }}">{{ $l }}</label>
      @endforeach
    </div>
    <div class="fin-custom" @if($f['preset'] !== 'custom') hidden @endif><input class="form-control" type="date" name="from" value="{{ $f['from'] }}" aria-label="From"> <span class="text-muted">to</span> <input class="form-control" type="date" name="to" value="{{ $f['to'] }}" aria-label="To"></div>
    <select class="form-select" name="tour" aria-label="Tour"><option value="">All tours</option>@foreach($tours as $t)<option value="{{ $t->id }}" @selected((int) ($f['tour'] ?? 0) === $t->id)>{{ $t->name }}</option>@endforeach</select>
    <select class="form-select" name="destination" aria-label="Destination"><option value="">All destinations</option>@foreach($destinations as $dd)<option value="{{ $dd->id }}" @selected((int) ($f['destination'] ?? 0) === $dd->id)>{{ $dd->name }}</option>@endforeach</select>
    <select class="form-select" name="method" aria-label="Payment type"><option value="">Any payment type</option>@foreach($methods as $k => $l)<option value="{{ $k }}" @selected(($f['method'] ?? '') === $k)>{{ $l }}</option>@endforeach</select>
    <select class="form-select" name="category" aria-label="Expense category"><option value="">Any expense category</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected((int) ($f['category'] ?? 0) === $c->id)>{{ $c->name }}</option>@endforeach</select>
    <input class="form-control" name="payee" list="fin-payees" value="{{ $f['payee'] ?? '' }}" placeholder="Vendor" aria-label="Vendor"><datalist id="fin-payees">@foreach($payees as $p)<option value="{{ $p }}">@endforeach</datalist>
    <button class="btn btn-primary">Apply</button>
    @if(($f['tour'] ?? null) || ($f['destination'] ?? null) || ($f['category'] ?? null) || ($f['payee'] ?? null) || ($f['method'] ?? null))<a class="btn btn-light" href="{{ route('finance.index', ['preset' => $f['preset'], 'from' => $f['preset'] === 'custom' ? $f['from'] : null, 'to' => $f['preset'] === 'custom' ? $f['to'] : null]) }}">Clear</a>@endif
  </div></form>

  {{-- Booked, cash and profit kept apart (§21). Every total links to what makes it up. --}}
  <div class="fin-groups">
    <section class="fin-group"><h2>Trips leaving in the period <span>({{ $departures->count() }})</span></h2>
      <a class="fin-kpi" href="#trips"><span>Gross booking value</span><b>{{ $m($trips['booked']) }}</b><small>booked, not cash</small></a>
      <a class="fin-kpi" href="#trips"><span>Outstanding receivables</span><b>{{ $m($trips['outstanding']) }}</b><small>still to collect</small></a>
      <a class="fin-kpi" href="#trips"><span>Projected margin</span><b class="{{ $neg($trips['projected']) }}">{{ $m($trips['projected']) }}</b><small>booked − trip expenses − commissions</small></a>
    </section>
    <section class="fin-group"><h2>Cash in the period</h2>
      <a class="fin-kpi" href="{{ route('payments.index', array_filter(['from' => $f['from'], 'to' => $f['to'], 'method' => $f['method'] ?? null, 'tour' => $f['tour'] ?? null])) }}"><span>Received</span><b>{{ $m($paid) }}</b><small>confirmed payments</small></a>
      <a class="fin-kpi" href="{{ route('payments.index', array_filter(['from' => $f['from'], 'to' => $f['to']])) }}"><span>Refunds</span><b>{{ $m($refunded) }}</b><small>paid back</small></a>
      <div class="fin-kpi is-total"><span>Net collected</span><b class="{{ $neg($net_collected) }}">{{ $m($net_collected) }}</b><small>received − refunds</small></div>
    </section>
    <section class="fin-group"><h2>Costs</h2>
      <a class="fin-kpi" href="#trips"><span>Trip expenses</span><b>{{ $m($trips['expenses']) }}</b><small>approved, these trips</small></a>
      <a class="fin-kpi" href="{{ route('expenses.index', ['scope' => 'overhead', 'status' => 'approved', 'from' => $f['from'], 'to' => $f['to']]) }}"><span>Overhead</span><b>{{ $m($overhead) }}</b><small>paid in the period</small></a>
      <a class="fin-kpi" href="{{ route('partners.commissions') }}"><span>Partner commissions</span><b>{{ $m($trips['commissions']) }}</b><small>these trips</small></a>
      <a class="fin-kpi" href="{{ route('expenses.index', ['category' => $adsCat, 'status' => 'approved', 'from' => $f['from'], 'to' => $f['to']]) }}"><span>Advertising</span><b>{{ $m($ads) }}</b><small>marketing / ads paid</small></a>
    </section>
    <section class="fin-group"><h2>Profit</h2>
      <a class="fin-kpi" href="#trips"><span>Realized trip profit</span><b class="{{ $neg($realized) }}">{{ $m($realized) }}</b><small>{{ $trips_left }} {{ str('trip')->plural($trips_left) }} that left: cash − expenses − commissions</small></a>
      <div class="fin-kpi is-total"><span>Net profit</span><b class="{{ $neg($net_profit) }}">{{ $m($net_profit) }}</b><small>realized trip profit − overhead</small></div>
    </section>
  </div>

  <div class="row g-3 mt-1">
    <div class="col-xl-8">
      <div class="card tl-card h-100"><div class="card-body viz-root">
        <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-2">
          <h5 class="mb-0">Cash in and expenses out, by month</h5>
          <div class="fin-legend" aria-hidden="true"><span><i style="background:var(--series-1)"></i>Net cash received</span><span><i style="background:var(--series-2)"></i>Approved expenses paid</span></div>
        </div>
        <div class="fin-chart" id="fin-chart" role="img" aria-label="Monthly net cash received and expenses paid; the table below has the figures"></div>
        <div class="fin-tip" id="fin-tip" hidden></div>
        <details class="mt-2"><summary class="text-muted" style="cursor:pointer">Show as a table</summary>
          <table class="table msg-table mt-2 mb-0"><thead><tr><th>Month</th><th class="text-end">Net cash received</th><th class="text-end">Expenses paid</th><th class="text-end">Difference</th></tr></thead>
          <tbody>@foreach($months as $r)<tr><td>{{ $r['label'] }}</td><td class="text-end">{{ $m($r['cash']) }}</td><td class="text-end">{{ $m($r['expenses']) }}</td><td class="text-end">{{ $m($M::sub($r['cash'], $r['expenses'])) }}</td></tr>@endforeach</tbody></table>
        </details>
      </div></div>
    </div>
    <div class="col-xl-4">
      <div class="card tl-card h-100"><div class="card-body viz-root">
        <h5 class="mb-3">Expenses by category <span class="text-muted fw-normal">(paid in the period)</span></h5>
        @forelse($by_category as $c)
          <a class="fin-bar" href="{{ route('expenses.index', ['category' => $c->id, 'status' => 'approved', 'from' => $f['from'], 'to' => $f['to']]) }}" title="{{ $c->name }}: {{ money($c->total) }}">
            <span class="fin-bar-label">{{ $c->name }}</span><span class="fin-bar-value">{{ money($c->total) }}</span>
            <span class="fin-bar-track"><span class="fin-bar-fill" style="width:{{ max(1, round((float) $c->total / $maxCat * 100, 1)) }}%"></span></span>
          </a>
        @empty
          <p class="text-muted mb-0">No approved expenses paid in this period.</p>
        @endforelse
      </div></div>
    </div>
  </div>

  <div class="card tl-card mt-3" id="trips"><div class="card-body p-0">
    @php
      $emptyTrips = $departures->filter(fn ($dep) => !$rows[$dep->id]['bookings'] && \App\Support\Money::isZero($rows[$dep->id]['expenses']) && \App\Support\Money::isZero($rows[$dep->id]['commissions']))->count();
    @endphp
    <div class="p-3 pb-0 d-flex flex-wrap justify-content-between align-items-baseline gap-2"><h5 class="mb-0">Trips leaving in the period</h5>
      @if($emptyTrips)<button type="button" class="btn btn-link p-0" onclick="document.querySelectorAll('#trips tr[data-empty]').forEach(function (r) { r.hidden = !r.hidden; }); this.textContent = this.textContent.indexOf('Show') === 0 ? 'Hide trips with no bookings' : 'Show all {{ $departures->count() }} trips ({{ $emptyTrips }} with no bookings or costs)';">Show all {{ $departures->count() }} trips ({{ $emptyTrips }} with no bookings or costs)</button>@endif
    </div>
    @if($departures->isEmpty())
      <div class="crm-empty py-4"><i class="ri-calendar-line"></i>No trips leave in this period.</div>
    @else
    <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table">
      <thead><tr><th>Trip</th><th class="text-end">Pax</th><th class="text-end">Booked</th><th class="text-end">Collected</th><th class="text-end">Outstanding</th><th class="text-end">Expenses</th><th class="text-end">Commissions</th><th class="text-end">Projected</th><th class="text-end">Cash position</th></tr></thead>
      <tbody>
      @foreach($departures as $dep)
        @php
          $r = $rows[$dep->id];
        @endphp
        <tr @if(!$r['bookings'] && \App\Support\Money::isZero($r['expenses']) && \App\Support\Money::isZero($r['commissions'])) data-empty hidden @endif><td><a href="{{ route('departures.finance', $dep) }}">{{ $dep->tour?->name ?? 'Deleted tour' }}</a><span class="sub">{{ $dep->departs_at->timezone($tz)->format('D, M j, Y') }}{{ $dep->departs_at->isPast() ? ' · left' : '' }}</span></td>
          <td class="text-end">{{ $r['passengers'] }}</td><td class="text-end">{{ $m($r['booked']) }}</td><td class="text-end">{{ $m($r['collected']) }}</td><td class="text-end">{{ $m($r['outstanding']) }}</td>
          <td class="text-end">{{ $m($r['expenses']) }}</td><td class="text-end">{{ $m($r['commissions']) }}</td><td class="text-end fw-semibold {{ $neg($r['projected']) ? 'text-danger' : '' }}">{{ $m($r['projected']) }}</td><td class="text-end {{ $neg($r['cash_position']) ? 'text-danger' : '' }}">{{ $m($r['cash_position']) }}</td></tr>
      @endforeach
      </tbody>
      <tfoot><tr class="fw-semibold"><td>Total</td><td class="text-end">{{ $trips['passengers'] }}</td><td class="text-end">{{ $m($trips['booked']) }}</td><td class="text-end">{{ $m($trips['collected']) }}</td><td class="text-end">{{ $m($trips['outstanding']) }}</td><td class="text-end">{{ $m($trips['expenses']) }}</td><td class="text-end">{{ $m($trips['commissions']) }}</td><td class="text-end">{{ $m($trips['projected']) }}</td><td class="text-end">{{ $m($trips['cash_position']) }}</td></tr></tfoot>
    </table></div>
    @endif
    <p class="text-muted p-3 mb-0">How it is counted: trip figures follow trips leaving in the period; cash and overhead follow the date they were paid. Booked revenue is not cash, and cash is not profit. Only approved expenses count. Taxes are not deducted.</p>
  </div></div>

</div></div></div>
<script>
(function () {
  // Monthly grouped bars: one y-axis (dollars), two series, a 2px gap between bars, rounded ends on the data side.
  var data = @json($chart), el = document.getElementById('fin-chart'), tip = document.getElementById('fin-tip');
  if (!el || !data.length) return;
  var fmt = function (v) { return (v < 0 ? '−' : '') + 'CA$' + Math.abs(v).toLocaleString('en-CA', { maximumFractionDigits: 0 }); };
  function draw() {
    var W = el.clientWidth || 600, H = 240, padL = 56, padB = 28, padT = 8, padR = 8;
    var max = Math.max(1, Math.max.apply(null, data.map(function (d) { return Math.max(d.cash, d.expenses); })));
    var step = Math.pow(10, Math.floor(Math.log10(max))), nice = Math.ceil(max / step) * step;
    var plotW = W - padL - padR, plotH = H - padT - padB, group = plotW / data.length;
    var bar = Math.max(4, Math.min(28, (group - 12) / 2)), y = function (v) { return padT + plotH - Math.max(0, v) / nice * plotH; };
    var svg = '<svg width="' + W + '" height="' + H + '" viewBox="0 0 ' + W + ' ' + H + '" xmlns="http://www.w3.org/2000/svg">';
    for (var i = 0; i <= 4; i++) {
      var v = nice / 4 * i, gy = y(v);
      svg += '<line x1="' + padL + '" x2="' + (W - padR) + '" y1="' + gy + '" y2="' + gy + '" stroke="var(--grid)" stroke-width="1"/>';
      svg += '<text x="' + (padL - 8) + '" y="' + (gy + 4) + '" text-anchor="end" font-size="11" fill="var(--text-secondary)">' + fmt(v) + '</text>';
    }
    var every = Math.ceil(data.length / 12);
    data.forEach(function (d, i) {
      var gx = padL + group * i + (group - bar * 2 - 2) / 2;
      [['cash', 'var(--series-1)', 0], ['expenses', 'var(--series-2)', 1]].forEach(function (s) {
        var val = Math.max(0, d[s[0]]), top = y(val), h = padT + plotH - top, x = gx + s[2] * (bar + 2);
        if (h > 0) svg += '<path d="M' + x + ',' + (padT + plotH) + 'V' + (top + Math.min(4, h)) + 'Q' + x + ',' + top + ' ' + (x + Math.min(4, bar / 2)) + ',' + top + 'H' + (x + bar - Math.min(4, bar / 2)) + 'Q' + (x + bar) + ',' + top + ' ' + (x + bar) + ',' + (top + Math.min(4, h)) + 'V' + (padT + plotH) + 'Z" fill="' + s[1] + '"/>';
      });
      if (i % every === 0) svg += '<text x="' + (padL + group * i + group / 2) + '" y="' + (H - 8) + '" text-anchor="middle" font-size="11" fill="var(--text-secondary)">' + (data.length > 6 ? d.label.slice(0, 3) + (i === 0 || d.label.slice(0, 3) === 'Jan' ? ' ' + d.label.slice(-2) : '') : d.label) + '</text>';
      svg += '<rect x="' + (padL + group * i) + '" y="' + padT + '" width="' + group + '" height="' + plotH + '" fill="transparent" data-i="' + i + '"/>';
    });
    svg += '<line x1="' + padL + '" x2="' + (W - padR) + '" y1="' + (padT + plotH) + '" y2="' + (padT + plotH) + '" stroke="var(--axis)" stroke-width="1"/></svg>';
    el.innerHTML = svg;
  }
  el.addEventListener('mousemove', function (e) {
    var r = e.target.closest('rect[data-i]'); if (!r) { tip.hidden = true; return; }
    var d = data[+r.dataset.i];
    tip.innerHTML = '<b>' + d.label + '</b><span><i style="background:var(--series-1)"></i>Net cash ' + fmt(d.cash) + '</span><span><i style="background:var(--series-2)"></i>Expenses ' + fmt(d.expenses) + '</span><span>Difference ' + fmt(d.cash - d.expenses) + '</span>';
    var box = el.getBoundingClientRect(); tip.hidden = false;
    tip.style.left = (el.offsetLeft + Math.min(box.width - 200, Math.max(0, e.clientX - box.left + 12))) + 'px'; tip.style.top = (el.offsetTop + e.clientY - box.top + 12) + 'px';
  });
  el.addEventListener('mouseleave', function () { tip.hidden = true; });
  draw(); window.addEventListener('resize', draw);
})();
</script>
@include('admin.includes.footer')
