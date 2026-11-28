@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
@php
  $tz = \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;
  [$sl, $st] = \App\Models\Campaign::STATUSES[$campaign->status];
  $pct = fn ($n) => $stats['audience'] ? round($n / $stats['audience'] * 100) : 0;
@endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div><div class="d-flex align-items-center gap-2"><a class="btn btn-light btn-sm" href="{{ route('campaigns.index') }}" aria-label="All campaigns"><i class="ri-arrow-left-line"></i></a><h4 class="mb-0">{{ $campaign->name }}</h4><span class="badge rounded-pill bg-{{ $st }} bg-opacity-10 text-{{ $st }}">{{ $sl }}</span></div>
      <span class="text-muted">{{ $campaign->segment_snapshot['name'] ?? $campaign->segment?->name }}@if($campaign->started_at) · started {{ $campaign->started_at->timezone($tz)->format('M j, Y g:i A') }} by {{ $campaign->sender?->name }}@endif</span></div>
    @can('send-campaigns')@if($campaign->status === 'sending')<form method="post" action="{{ route('campaigns.cancel', $campaign) }}" data-confirm="Stop this campaign? Emails not sent yet will not go out." data-confirm-button="Stop">@csrf<button class="btn btn-outline-danger">Stop sending</button></form>@endif @endcan
  </div>
  @include('admin.includes.flash')

  <div class="row g-3 mb-3">
    @foreach([['Recipients', number_format($stats['audience']), 'secondary', 'opted in and reachable when it started'], ['Sent', number_format($stats['sent']), 'success', $pct($stats['sent']).'% · accepted by the mail server'], ['Waiting', number_format($stats['queued']), 'info', 'spread at '.$campaign->rate_per_minute.' a minute'], ['Not sent / failed', number_format($stats['cancelled'] + $stats['failed']), 'warning', $stats['cancelled'].' unsubscribed or stopped · '.$stats['failed'].' failed'], ['Bookings after it', $stats['bookings'].' · '.money($stats['revenue']), 'primary', 'by recipients within '.\App\Support\Campaigns::ATTRIBUTION_DAYS.' days — a possible result, not proof']] as [$label, $value, $tone, $hint])
      <div class="col-md-6 col-xl"><div class="card crm-tile h-100" style="border-top:3px solid var(--bs-{{ $tone }})"><div class="card-body"><div class="text-muted">{{ $label }}</div><div class="fs-4 fw-semibold">{{ $value }}</div><div class="text-muted">{{ $hint }}</div></div></div></div>
    @endforeach
  </div>
  <p class="text-muted"><i class="ri-information-line me-1"></i>Opens and clicks are not tracked — mail apps make them unreliable. Every recipient is in <a href="{{ route('messages.index', ['source' => 'campaign', 'q' => $campaign->subject]) }}">Sent messages</a>.</p>

  <div class="row g-3">
    <div class="col-xl-7"><div class="card tl-card"><div class="card-body">
      <h5 class="mb-2">What was sent</h5>
      <div class="msg-preview-subject">{{ $campaign->subject }}</div><div class="msg-preview-body">{{ $campaign->body }}</div>
      <p class="text-muted mt-2 mb-0">Plus the sender details and each person's own unsubscribe link.</p>
    </div></div></div>
    <div class="col-xl-5"><div class="card tl-card"><div class="card-body">
      <h5 class="mb-2">Not sent or failed</h5>
      @forelse($failures as $m)<div class="py-1 border-bottom"><span class="fw-semibold">{{ $m->recipient }}</span><div class="text-muted">{{ $m->failure_reason }}</div></div>
      @empty<p class="text-muted mb-0">None.</p>@endforelse
    </div></div></div>
  </div>

</div></div></div>@include('admin.includes.footer')
