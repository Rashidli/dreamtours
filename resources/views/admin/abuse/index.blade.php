@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
{{-- Sprint notes 43–44: what the public-form protection refused, and blocked addresses. --}}
<div class="main-content"><div class="page-content"><div class="container-fluid">
  <div class="row"><div class="col-12"><div class="page-title-box d-flex flex-wrap align-items-baseline gap-2">
    <h4 class="mb-0">Spam protection</h4>
    <span class="text-muted">Public forms (booking, requests, visa, waitlist, newsletter, reviews, landing pages) refuse bots and repeats. Everything refused is listed here.</span>
  </div></div></div>
  @include('admin.includes.flash')
  @include('admin.includes.validation_errors')

  <div class="row g-3 mb-3">
    @foreach($reasons as $key => [$label, $hint])
      <div class="col-6 col-md-4 col-xl-2"><a class="card h-100 text-reset text-decoration-none {{ ($f['reason'] ?? null) === $key ? 'border-primary' : '' }}" href="{{ route('abuse.index', ['reason' => $key]) }}"><div class="card-body py-3">
        <div class="text-muted small">{{ $label }}</div><div class="fs-4 fw-semibold">{{ $byReason[$key] ?? 0 }}</div><div class="small text-muted">last 7 days</div>
      </div></a></div>
    @endforeach
  </div>

  <div class="row g-3">
    <div class="col-xl-8"><div class="card"><div class="card-body p-0">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3 border-bottom">
        <h5 class="mb-0">Refused submissions @if($f['reason'] ?? null)<span class="badge bg-light text-body">{{ $reasons[$f['reason']][0] }}</span>@endif @if($f['ip'] ?? null)<span class="badge bg-light text-body">{{ $f['ip'] }}</span>@endif</h5>
        @if(array_filter($f))<a class="btn btn-sm btn-light" href="{{ route('abuse.index') }}">Show all</a>@endif
      </div>
      @if($events->isEmpty())
        <div class="text-center text-muted py-5"><i class="ri-shield-check-line fs-1 d-block mb-2"></i>Nothing refused{{ array_filter($f) ? ' for this filter' : ' yet' }}.</div>
      @else
      <div class="table-responsive"><table class="table align-middle mb-0">
        <thead class="table-light"><tr><th>When</th><th>Why</th><th>Form</th><th>Address</th><th>Email given</th></tr></thead>
        <tbody>@foreach($events as $e)
          <tr>
            <td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($e->created_at)->timezone(\App\Support\TripTime::tz())->format('M j, g:i A') }}</td>
            <td><span title="{{ $reasons[$e->reason][1] ?? '' }}">{{ $reasons[$e->reason][0] ?? $e->reason }}</span></td>
            <td class="small">{{ $e->route }}</td>
            <td><a href="{{ route('abuse.index', ['ip' => $e->ip]) }}">{{ $e->ip }}</a>@if(in_array($e->ip, $blocked, true)) <span class="badge bg-danger">Blocked</span>@endif<div class="small text-muted text-truncate" style="max-width:220px" title="{{ $e->user_agent }}">{{ $e->user_agent }}</div></td>
            <td class="small">{{ $e->email ?? '—' }}</td>
          </tr>
        @endforeach</tbody>
      </table></div>
      <div class="p-3">{{ $events->links() }}</div>
      @endif
    </div></div></div>

    <div class="col-xl-4">
      <div class="card"><div class="card-body">
        <h5>Most refused addresses <span class="text-muted fw-normal small">7 days</span></h5>
        @forelse($topIps as $row)
          <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
            <div><a href="{{ route('abuse.index', ['ip' => $row->ip]) }}">{{ $row->ip }}</a><div class="small text-muted">{{ $row->n }} refused</div></div>
            @unless(in_array($row->ip, $blocked, true))
              <form method="post" action="{{ route('abuse.block') }}" data-confirm="Block {{ $row->ip }} from all public forms?">@csrf<input type="hidden" name="ip" value="{{ $row->ip }}"><input type="hidden" name="action" value="block"><button class="btn btn-sm btn-outline-danger">Block</button></form>
            @endunless
          </div>
        @empty
          <p class="text-muted mb-0">No refusals in the last 7 days.</p>
        @endforelse
      </div></div>
      <div class="card"><div class="card-body">
        <h5>Blocked addresses</h5>
        @forelse($blocked as $ip)
          <div class="d-flex justify-content-between align-items-center py-2 border-bottom"><span>{{ $ip }}</span>
            <form method="post" action="{{ route('abuse.block') }}">@csrf<input type="hidden" name="ip" value="{{ $ip }}"><input type="hidden" name="action" value="unblock"><button class="btn btn-sm btn-light">Unblock</button></form></div>
        @empty
          <p class="text-muted">None.</p>
        @endforelse
        <form method="post" action="{{ route('abuse.block') }}" class="d-flex gap-2 mt-3">@csrf<input type="hidden" name="action" value="block"><label class="visually-hidden" for="block-ip">IP address</label><input class="form-control" id="block-ip" name="ip" placeholder="IP address" required><button class="btn btn-danger">Block</button></form>
        <p class="form-text mb-0">A blocked address cannot send any public form. Staff logins are not affected.</p>
      </div></div>
    </div>
  </div>
</div></div>
@include('admin.includes.footer')
