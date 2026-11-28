@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
@php
  $tz = \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;
@endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="d-flex align-items-baseline gap-2"><h4 class="mb-0">Campaigns</h4><span class="text-muted">Promotional emails to segments</span></div>
    <div class="d-flex gap-2"><a class="btn btn-light" href="{{ route('segments.index') }}"><i class="ri-group-2-line me-1"></i>Segments</a>@can('edit-campaigns')<a class="btn btn-primary" href="{{ route('campaigns.create') }}"><i class="ri-add-line me-1"></i>New campaign</a>@endcan</div>
  </div>

  <div class="card tl-card"><div class="card-body p-0">
    @if($campaigns->isEmpty())
      <div class="crm-empty py-5"><i class="ri-mail-volume-line"></i>No campaigns yet. Make a segment first, then write the email here.</div>
    @else
    <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table">
      <thead><tr><th>Campaign</th><th>Status</th><th class="text-end">Recipients</th><th class="text-end">Sent</th><th class="text-end">Bookings (30 days)</th><th></th></tr></thead>
      <tbody>@foreach($campaigns as $c)
        @php
          [$sl, $st] = \App\Models\Campaign::STATUSES[$c->status];
          $s = $stats[$c->id];
        @endphp
        <tr><td><a class="fw-semibold text-body" href="{{ route('campaigns.show', $c) }}">{{ $c->name }}</a><span class="sub">{{ $c->segment?->name ?? ($c->segment_snapshot['name'] ?? 'No segment') }}{{ $c->subject ? ' · '.\Illuminate\Support\Str::limit($c->subject, 60) : '' }}</span></td>
          <td><span class="badge rounded-pill bg-{{ $st }} bg-opacity-10 text-{{ $st }}">{{ $sl }}</span><span class="sub">@if($c->started_at){{ $c->started_at->timezone($tz)->format('M j, g:i A') }}@elseif($c->scheduled_at){{ $c->scheduled_at->timezone($tz)->format('M j, g:i A') }}@else edited {{ $c->updated_at->timezone($tz)->format('M j') }} @endif</span></td>
          <td class="text-end">{{ $s ? number_format($s['audience']) : '—' }}</td>
          <td class="text-end">{{ $s ? number_format($s['sent']) : '—' }}</td>
          <td class="text-end">{{ $s ? $s['bookings'].' · '.money($s['revenue']) : '—' }}</td>
          <td class="text-end"><a class="btn btn-light btn-sm" href="{{ route('campaigns.show', $c) }}">Open</a></td></tr>
      @endforeach</tbody>
    </table></div>
    <div class="p-3">{{ $campaigns->links() }}</div>
    @endif
  </div></div>

</div></div></div>@include('admin.includes.footer')
