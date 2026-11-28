@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
@php
  $tz = \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;
  $editing = $campaign->exists;
  $logOnly = config('mail.default') === 'log';
@endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="d-flex align-items-center gap-2"><a class="btn btn-light btn-sm" href="{{ route('campaigns.index') }}" aria-label="All campaigns"><i class="ri-arrow-left-line"></i></a><h4 class="mb-0">{{ $editing ? $campaign->name : 'New campaign' }}</h4>
      @if($campaign->status === 'scheduled')<span class="badge rounded-pill bg-info bg-opacity-10 text-info">Scheduled {{ $campaign->scheduled_at->timezone($tz)->format('M j, g:i A') }}</span>@endif</div>
  </div>
  @include('admin.includes.flash')
  @include('admin.includes.validation_errors')
  @if($logOnly)<div class="ui-banner ui-banner-warning mb-3" role="status"><i class="ri-alert-fill ui-banner-icon" aria-hidden="true"></i><div class="ui-banner-body"><b>Email sending is not connected yet.</b> Campaigns are prepared and logged but do not reach customers until the email service is set up.</div></div>@endif

  <div class="row g-3">
    <div class="col-xl-7">
      <form method="post" action="{{ $editing ? route('campaigns.update', $campaign) : route('campaigns.store') }}" id="cp-form" class="card tl-card"><div class="card-body">@csrf @if($editing) @method('PUT') @endif
        <div class="row g-2 mb-3">
          <div class="col-md-6"><label class="form-label" for="cp-name">Campaign name <span class="text-muted fw-normal">(staff only)</span></label><input class="form-control" id="cp-name" name="name" maxlength="150" value="{{ old('name', $campaign->name) }}" required placeholder="e.g. Christmas markets 2026"></div>
          <div class="col-md-6"><label class="form-label" for="cp-seg">Send to segment</label><select class="form-select" id="cp-seg" name="segment_id"><option value="">Choose…</option>@foreach($segments as $s)<option value="{{ $s->id }}" @selected((int) old('segment_id', $campaign->segment_id) === $s->id)>{{ $s->name }}</option>@endforeach</select>
            @if($segments->isEmpty())<div class="form-text"><a href="{{ route('segments.create') }}">Make a segment first</a>.</div>@endif</div>
        </div>
        <div class="mb-3"><label class="form-label" for="msg-subject">Subject</label><input class="form-control" id="msg-subject" name="subject" maxlength="200" value="{{ old('subject', $campaign->subject) }}"></div>
        <label class="form-label" for="msg-body">Message</label>
        <textarea class="form-control msg-textarea" id="msg-body" name="body" rows="14">{{ old('body', $campaign->body) }}</textarea>
        <div class="form-text">Plain text; an empty line starts a new paragraph. Who it is from and the unsubscribe link are added at the end automatically.</div>
        <details class="msg-vars my-2"><summary>Insert a detail</summary><div class="msg-chips">@foreach($variables as $name => $hint)<button type="button" class="msg-chip" data-var="{{ $name }}" title="{{ $hint }}">{{ $name }}</button>@endforeach</div></details>
        <div class="d-flex justify-content-end"><button class="btn btn-primary">Save draft</button></div>
      </div></form>
    </div>

    <div class="col-xl-5">
      <div class="card tl-card mb-3"><div class="card-body">
        <h5 class="mb-2">Audience</h5>
        <div class="d-flex gap-3"><div><div class="text-muted">In segment</div><div class="fs-4 fw-semibold" id="cp-total">—</div></div><div><div class="text-muted">Will get it</div><div class="fs-4 fw-semibold text-success" id="cp-eligible">—</div></div></div>
        <div class="text-muted" id="cp-blocked"></div>
      </div></div>
      <div class="card tl-card mb-3"><div class="card-body">
        <div class="msg-preview" aria-live="polite">
          <div class="msg-preview-head"><i class="ri-eye-line"></i> Preview <span class="text-muted" id="pv-to"></span></div>
          <div class="msg-preview-subject" id="pv-subject"></div>
          <div class="msg-preview-body" id="pv-body"></div>
          <div class="text-danger mt-2" id="pv-unknown" hidden></div>
        </div>
      </div></div>
      @if($editing)
        <div class="card tl-card"><div class="card-body">
          <form method="post" action="{{ route('campaigns.test', $campaign) }}" class="d-flex gap-2 mb-3">@csrf<input class="form-control" type="email" name="to" value="{{ auth()->user()->email }}" aria-label="Send a test to"><button class="btn btn-light text-nowrap">Send test</button></form>
          @can('send-campaigns')
            <form method="post" action="{{ route('campaigns.send', $campaign) }}" id="cp-send">@csrf
              <div class="d-flex gap-3 mb-2">
                <div class="form-check"><input class="form-check-input" type="radio" name="when" id="cp-now" value="now" checked><label class="form-check-label" for="cp-now">Send now</label></div>
                <div class="form-check"><input class="form-check-input" type="radio" name="when" id="cp-later" value="later"><label class="form-check-label" for="cp-later">Schedule</label></div>
              </div>
              <input class="form-control mb-2" type="datetime-local" name="scheduled_at" id="cp-at" hidden aria-label="When">
              <button class="btn btn-primary w-100" data-confirm="Send this campaign? Everyone in the audience who may receive it gets one email; this cannot be undone once sent." data-confirm-button="Send">Send or schedule</button>
              <div class="form-text">Save the draft first — the saved version is what goes out. About {{ \App\Support\Campaigns::rate() }} emails a minute.</div>
            </form>
            @if($campaign->status === 'scheduled')<form method="post" action="{{ route('campaigns.cancel', $campaign) }}" class="mt-2">@csrf<button class="btn btn-link text-danger p-0">Cancel the schedule</button></form>@endif
          @endcan
        </div></div>
      @endif
    </div>
  </div>

</div></div></div>
<script>
(function () {
  var form = document.getElementById('cp-form'), subject = document.getElementById('msg-subject'), body = document.getElementById('msg-body'), seg = document.getElementById('cp-seg'), lastFocus = body, timer = null;
  function preview() {
    clearTimeout(timer);
    timer = setTimeout(function () {
      var fd = new FormData(); fd.append('_token', form.querySelector('input[name=_token]').value); fd.append('subject', subject.value); fd.append('body', body.value); if (seg.value) fd.append('segment_id', seg.value);
      fetch(@json(route('campaigns.preview')), { method: 'POST', body: fd, headers: { 'Accept': 'application/json' }, credentials: 'same-origin' }).then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
        if (!d) return;
        document.getElementById('cp-total').textContent = d.audience ? d.audience.total.toLocaleString() : '—';
        document.getElementById('cp-eligible').textContent = d.audience ? d.audience.eligible.toLocaleString() : '—';
        document.getElementById('cp-blocked').textContent = d.audience ? Object.keys(d.audience.blocked).map(function (k) { return k + ': ' + d.audience.blocked[k]; }).join(' · ') : 'Choose a segment.';
        document.getElementById('pv-to').textContent = d.to ? '— as ' + d.to + ' gets it' : '';
        document.getElementById('pv-subject').textContent = d.subject; document.getElementById('pv-body').textContent = d.body;
        var u = document.getElementById('pv-unknown'); u.hidden = !d.unknown.length; u.textContent = d.unknown.length ? 'Unknown detail: {' + d.unknown.join('}, {') + '}' : '';
      });
    }, 300);
  }
  [subject, body].forEach(function (el) { el.addEventListener('input', preview); el.addEventListener('focus', function () { lastFocus = el; }); });
  seg.addEventListener('change', preview);
  document.querySelectorAll('.msg-chip').forEach(function (chip) { chip.addEventListener('click', function () {
    var el = lastFocus, token = '{' + chip.dataset.var + '}', s = el.selectionStart || el.value.length, e = el.selectionEnd || s;
    el.value = el.value.slice(0, s) + token + el.value.slice(e); el.focus(); el.selectionStart = el.selectionEnd = s + token.length; preview();
  }); });
  var send = document.getElementById('cp-send');
  if (send) send.addEventListener('change', function () { document.getElementById('cp-at').hidden = !document.getElementById('cp-later').checked; });
  preview();
})();
</script>
@include('admin.includes.footer')
