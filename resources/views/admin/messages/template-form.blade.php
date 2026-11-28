@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
@php
  $tz = \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;
@endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div><h4 class="mb-0">{{ $template->name }}</h4><span class="text-muted">Template · version {{ $template->version }}</span></div>
    <a class="btn btn-light" href="{{ route('message-templates.index') }}"><i class="ri-arrow-left-line me-1"></i>All templates</a>
  </div>
  @include('admin.includes.validation_errors')

  <form method="post" action="{{ route('message-templates.update', $template) }}" id="tpl-form" class="row g-3">@csrf @method('PUT')
    <div class="col-xl-7">
      <div class="card tl-card"><div class="card-body">
        <div class="row g-2 mb-3">
          <div class="col-md-8"><label class="form-label" for="tpl-name">Name</label><input class="form-control" id="tpl-name" name="name" maxlength="120" value="{{ old('name', $template->name) }}" required></div>
          <div class="col-md-4 d-flex align-items-end"><div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" id="tpl-active" name="is_active" value="1" @checked(old('is_active', $template->is_active))><label class="form-check-label" for="tpl-active">Can be used</label></div></div>
        </div>
        <div class="mb-3"><label class="form-label" for="msg-subject">Subject</label><input class="form-control" id="msg-subject" name="subject" maxlength="200" value="{{ old('subject', $template->subject) }}" required></div>
        <div class="mb-2"><label class="form-label" for="msg-body">Message</label><textarea class="form-control msg-textarea" id="msg-body" name="body" rows="14" required>{{ old('body', $template->body) }}</textarea>
          <div class="form-text">Plain text. Leave an empty line between paragraphs; links become clickable.</div></div>
        <div class="d-flex justify-content-end gap-2 mt-3"><a class="btn btn-light" href="{{ route('message-templates.index') }}">Cancel</a><button class="btn btn-primary">Save</button></div>
      </div></div>

      <div class="card tl-card mt-3"><div class="card-body">
        <h5 class="mb-3">Versions</h5>
        @foreach($template->versions as $v)
          <details class="msg-version"><summary><span class="fw-semibold">v{{ $v->version }}</span> <span class="text-muted">{{ $v->created_at?->timezone($tz)->format('M j, Y g:i A') }}@if($v->user) · {{ $v->user->name }}@endif</span>@if($v->version === $template->version) <span class="badge rounded-pill bg-success bg-opacity-10 text-success">Current</span>@endif</summary>
            <div class="msg-preview-subject mt-2">{{ $v->subject }}</div><div class="msg-preview-body">{{ $v->body }}</div></details>
        @endforeach
      </div></div>
    </div>

    <div class="col-xl-5">
      <div class="card tl-card msg-sticky"><div class="card-body">
        <div class="msg-preview" aria-live="polite">
          <div class="msg-preview-head"><i class="ri-eye-line"></i> Preview <span class="text-muted" id="pv-to">{{ $sample ? '— with booking '.$sample->reference : '— no booking to fill it with yet' }}</span></div>
          <div class="msg-preview-subject" id="pv-subject"></div>
          <div class="msg-preview-body" id="pv-body"></div>
          <div class="text-danger mt-2" id="pv-unknown" hidden></div>
        </div>
        <h6 class="mt-4 mb-2">Details you can insert</h6>
        <p class="text-muted mb-2">Click to add at the cursor.</p>
        <div class="msg-chips">@foreach($variables as $name => $hint)<button type="button" class="msg-chip" data-var="{{ $name }}" title="{{ $hint }}">{{ $name }}</button>@endforeach</div>
      </div></div>
    </div>
  </form>

</div></div></div>
<script>
(function () {
  var subject = document.getElementById('msg-subject'), body = document.getElementById('msg-body'), lastFocus = body, timer = null;
  function preview() {
    clearTimeout(timer);
    timer = setTimeout(function () {
      var fd = new FormData(); fd.append('subject', subject.value); fd.append('body', body.value); fd.append('key', @json($template->key));
      fd.append('_token', document.querySelector('#tpl-form input[name=_token]').value);
      fetch(@json(route('message-templates.preview')), { method: 'POST', body: fd, headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
          if (!d) return;
          document.getElementById('pv-subject').textContent = d.subject; document.getElementById('pv-body').textContent = d.body;
          var u = document.getElementById('pv-unknown'); u.hidden = !d.unknown.length;
          u.textContent = d.unknown.length ? 'Unknown detail: {' + d.unknown.join('}, {') + '} — use one from the list.' : '';
        });
    }, 300);
  }
  [subject, body].forEach(function (el) { el.addEventListener('input', preview); el.addEventListener('focus', function () { lastFocus = el; }); });
  document.querySelectorAll('.msg-chip').forEach(function (chip) {
    chip.addEventListener('click', function () {
      var el = lastFocus, token = '{' + chip.dataset.var + '}', s = el.selectionStart || el.value.length, e = el.selectionEnd || s;
      el.value = el.value.slice(0, s) + token + el.value.slice(e); el.focus(); el.selectionStart = el.selectionEnd = s + token.length; preview();
    });
  });
  preview();
})();
</script>
@include('admin.includes.footer')
