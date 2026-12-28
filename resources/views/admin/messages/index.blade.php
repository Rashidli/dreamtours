@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
@php
  $tz = \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;
  $url = fn (array $changes) => route('messages.index', array_filter(array_merge($f, $changes), fn ($v) => $v !== null && $v !== ''));
  $total = $counts->sum();
@endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="d-flex align-items-baseline gap-2"><h4 class="mb-0">Sent messages</h4><span class="text-muted">{{ number_format($total) }} in total</span></div>
    <div class="d-flex flex-wrap gap-2">
      @can('edit-message-templates')<a class="btn btn-light" href="{{ route('message-templates.index') }}"><i class="ri-file-text-line me-1"></i>Templates & reminders</a>@endcan
      @if(!empty($f['departure']))<a class="btn btn-primary" href="{{ route('messages.compose', ['departure' => $f['departure']]) }}"><i class="ri-mail-send-line me-1"></i>Message this date</a>@endif
    </div>
  </div>

  @if($logOnly)
    <div class="ui-banner ui-banner-warning mb-3" role="status"><i class="ri-alert-fill ui-banner-icon" aria-hidden="true"></i>
      <div class="ui-banner-body"><b>Email sending is not connected yet.</b> Messages are prepared and logged here, but they are written to the server log instead of reaching guests. They will go out once the email service (SMTP) is set up.</div></div>
  @endif

  <div class="card tl-card"><div class="card-body p-0">
    <div class="tl-tabs-bar">
      <div class="tl-tabs" role="navigation" aria-label="Status">
        <a class="tl-tab {{ empty($f['status']) ? 'active' : '' }}" href="{{ $url(['status' => null, 'page' => null]) }}">All</a>
        @foreach(\App\Models\Message::STATUSES as $key => [$label])
          @if($counts[$key] ?? 0)<a class="tl-tab {{ ($f['status'] ?? '') === $key ? 'active' : '' }}" href="{{ $url(['status' => $key, 'page' => null]) }}">{{ $label }} <span class="text-muted">{{ $counts[$key] }}</span></a>@endif
        @endforeach
      </div>
    </div>
    <form class="msg-filters" method="get" action="{{ route('messages.index') }}">
      @foreach(['status', 'booking', 'departure'] as $keep)@if(!empty($f[$keep]))<input type="hidden" name="{{ $keep }}" value="{{ $f[$keep] }}">@endif @endforeach
      <input class="form-control" type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Search recipient, subject or booking reference" aria-label="Search">
      <select class="form-select" name="source" aria-label="Source" onchange="this.form.submit()">
        <option value="">Any source</option>
        @foreach(['manual' => 'Sent by staff', 'rule' => 'Reminder rules', 'system' => 'Automatic emails', 'resend' => 'Resent', 'campaign' => 'Campaigns', 'stop_change' => 'Trip time changes', 'reminder' => 'Trip reminders', 'invoice' => 'Invoices'] as $v => $l)<option value="{{ $v }}" @selected(($f['source'] ?? '') === $v)>{{ $l }}</option>@endforeach
      </select>
      <button class="btn btn-primary"><i class="ri-search-line"></i><span class="d-none d-md-inline ms-1">Search</span></button>
      @if(array_filter($f))<a class="btn btn-light" href="{{ route('messages.index') }}" title="Clear filters" aria-label="Clear filters"><i class="ri-close-line"></i></a>@endif
    </form>

    @if($messages->isEmpty())
      <div class="crm-empty py-5"><i class="ri-mail-line"></i>{{ array_filter($f) ? 'No messages match these filters.' : 'No messages yet. Send one from a booking or a tour date, or switch on a reminder rule.' }}</div>
    @else
    <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table">
      <thead><tr><th>Recipient</th><th>Message</th><th>Status</th><th>When</th><th class="text-end"><span class="visually-hidden">Actions</span></th></tr></thead>
      <tbody>
      @foreach($messages as $m)
        @php [$label, $tone] = \App\Models\Message::STATUSES[$m->status] ?? [$m->status, 'secondary']; @endphp
        <tr>
          <td><span class="fw-semibold">{{ $m->recipient_name ?: $m->recipient }}</span><span class="sub">{{ $m->recipient }}@if($m->booking) · <a href="{{ route('bookings.show', $m->booking) }}">{{ $m->booking->reference }}</a>@endif</span></td>
          <td class="msg-subject"><span class="d-block text-truncate">{{ $m->subject ?: '(no subject)' }}</span><span class="sub">{{ $m->sourceLabel() }}</span></td>
          <td>
            <span class="badge rounded-pill bg-{{ $tone }} bg-opacity-10 text-{{ $tone }}">{{ $label }}</span>
            @if($m->status === 'sent' && $m->provider === 'log')<span class="sub text-warning">Logged only</span>@endif
            @if($m->status === 'failed' && $m->failure_reason)<span class="sub text-danger text-truncate d-block msg-reason">{{ $m->failure_reason }}</span>@endif
          </td>
          <td class="text-nowrap">{{ $m->created_at->timezone($tz)->format('M j, g:i A') }}</td>
          <td class="text-end text-nowrap">
            <button type="button" class="btn btn-light btn-sm" data-bs-toggle="modal" data-bs-target="#msg-{{ $m->id }}">Details</button>
            @if(in_array($m->status, ['failed', 'sent', 'delivered', 'read'], true) && $m->booking_id)
              @can('send-messages')<form class="d-inline" method="post" action="{{ route('messages.resend', $m) }}" data-confirm="Send this message to {{ $m->recipient }} again? They get the same text once more." data-confirm-button="Send again">@csrf<button class="btn btn-sm {{ $m->status === 'failed' ? 'btn-primary' : 'btn-light' }}" title="Send again"><i class="ri-repeat-line"></i><span class="d-none d-xl-inline ms-1">Resend</span></button></form>@endcan
            @endif
          </td>
        </tr>
      @endforeach
      </tbody>
    </table></div>
    <div class="p-3">{{ $messages->links() }}</div>
    @endif
  </div></div>

  @foreach($messages as $m)
    @php [$label, $tone] = \App\Models\Message::STATUSES[$m->status] ?? [$m->status, 'secondary']; @endphp
    <div class="modal fade" id="msg-{{ $m->id }}" tabindex="-1" aria-labelledby="msg-{{ $m->id }}-t" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
      <div class="modal-header"><h5 class="modal-title" id="msg-{{ $m->id }}-t">{{ $m->subject ?: 'Message' }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body">
        <dl class="msg-facts">
          <dt>To</dt><dd>{{ $m->recipient_name ? $m->recipient_name.' · ' : '' }}{{ $m->recipient }}</dd>
          <dt>Status</dt><dd><span class="badge rounded-pill bg-{{ $tone }} bg-opacity-10 text-{{ $tone }}">{{ $label }}</span>@if($m->failure_reason)<div class="{{ $m->status === 'failed' ? 'text-danger' : 'text-warning' }} mt-1">{{ $m->failure_reason }}</div>@endif</dd>
          <dt>Source</dt><dd>{{ $m->sourceLabel() }}@if($m->template) · template “{{ $m->template->name }}” v{{ $m->template_version }}@endif</dd>
          @if($m->booking)<dt>Booking</dt><dd><a href="{{ route('bookings.show', $m->booking) }}">{{ $m->booking->reference }}</a>@if($m->departure) · {{ $m->departure->tour?->name }}, {{ $m->departure->departs_at->format('M j, Y') }}@endif</dd>@endif
          <dt>Timeline</dt><dd>Created {{ $m->created_at->timezone($tz)->format('M j, Y g:i A') }}@if($m->sent_at) · sent {{ $m->sent_at->timezone($tz)->format('g:i A') }}@endif @if($m->failed_at) · failed {{ $m->failed_at->timezone($tz)->format('g:i A') }}@endif @if($m->attempts > 1) · {{ $m->attempts }} tries @endif</dd>
        </dl>
        {{-- Text taken from HTML emails keeps the layout's blank lines and indents: show at most one empty line between paragraphs. --}}
        <div class="msg-body">{{ preg_replace('/(\R[ \t]*){3,}/', "\n\n", preg_replace('/^[ \t]+/m', '', trim((string) $m->body))) }}</div>
      </div>
    </div></div></div>
  @endforeach

</div></div></div>@include('admin.includes.footer')
