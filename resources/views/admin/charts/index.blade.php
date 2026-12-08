@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-finance.css') }}?v={{ @filemtime(public_path('assets/css/admin-finance.css')) }}">
{{-- Sprint note 28: build a chart from any of the main figures. --}}
@php
  $fmt = fn ($v) => $unit === 'money' ? money($v) : number_format($v);
  $max = collect($data)->sortByDesc('value')->first();
@endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">
  <div class="row"><div class="col-12"><div class="page-title-box d-flex flex-wrap align-items-baseline gap-2">
    <h4 class="mb-0">Charts</h4><span class="text-muted">Choose a figure and a period. Everything is in Toronto time.</span>
  </div></div></div>

  <form method="get" class="card"><div class="card-body d-flex flex-wrap gap-2 align-items-end">
    <div><label class="form-label small mb-1" for="ch-metric">Figure</label><select class="form-select" id="ch-metric" name="metric" onchange="this.form.submit()">@foreach($allowed as $k => [$l])<option value="{{ $k }}" @selected($f['metric'] === $k)>{{ $l }}</option>@endforeach</select></div>
    <div><label class="form-label small mb-1" for="ch-group">Per</label><select class="form-select" id="ch-group" name="group" onchange="this.form.submit()">@foreach(\App\Support\Charts::GROUPS as $k => $l)<option value="{{ $k }}" @selected($f['group'] === $k)>{{ $l }}</option>@endforeach</select></div>
    <div><label class="form-label small mb-1" for="ch-from">From</label><input class="form-control" type="date" id="ch-from" name="from" value="{{ $from->toDateString() }}"></div>
    <div><label class="form-label small mb-1" for="ch-to">To</label><input class="form-control" type="date" id="ch-to" name="to" value="{{ $to->toDateString() }}"></div>
    @if($tours->isNotEmpty())
    <div><label class="form-label small mb-1" for="ch-tour">Tour</label><select class="form-select" id="ch-tour" name="tour"><option value="">All tours</option>@foreach($tours as $t)<option value="{{ $t->id }}" @selected((int) $f['tour'] === $t->id)>{{ \Illuminate\Support\Str::limit($t->name, 40) }}</option>@endforeach</select></div>
    @endif
    <button class="btn btn-primary">Show</button>
    <a class="btn btn-light" href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}"><i class="ri-download-2-line me-1"></i>CSV</a>
  </div></form>

  <div class="card"><div class="card-body">
    <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-2">
      <div><h5 class="mb-0">{{ $label }} per {{ strtolower(\App\Support\Charts::GROUPS[$f['group']]) }}</h5><div class="text-muted small">{{ $hint }}</div></div>
      <div class="text-end"><div class="fs-4 fw-semibold">{{ $fmt($total) }}</div><div class="text-muted small">total · {{ $from->format('M j, Y') }} – {{ $to->format('M j, Y') }}</div></div>
    </div>
    @if($total == 0)
      <div class="text-center text-muted py-5"><i class="ri-bar-chart-2-line fs-1 d-block mb-2"></i>Nothing in this period.</div>
    @else
      @include('admin.partials.bar_chart', ['id' => 'chart-main', 'data' => $data, 'unit' => $unit, 'name' => $label])
      @if($max)<p class="text-muted small mb-0 mt-2">Highest: {{ $max['label'] }} — {{ $fmt($max['value']) }}</p>@endif
    @endif
  </div></div>

  <div class="card"><div class="card-body p-0">
    <details><summary class="p-3 fw-semibold" style="cursor:pointer">Show the figures as a table</summary>
      <div class="table-responsive"><table class="table table-sm mb-0"><thead class="table-light"><tr><th>Period</th><th class="text-end">{{ $label }}</th></tr></thead>
        <tbody>@foreach($data as $row)<tr><td>{{ $row['label'] }}</td><td class="text-end">{{ $fmt($row['value']) }}</td></tr>@endforeach</tbody></table></div>
    </details>
  </div></div>
</div></div>
@include('admin.includes.footer')
