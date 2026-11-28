@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
@php
  $tz = \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;
  $rows = $bookings->map(fn ($b) => ['booking' => $b, 'why' => \App\Support\Messages::ineligible($b, $template)]);
  $eligible = $rows->whereNull('why')->count();
  $back = $departure ? route('tour-departures.passengers', $departure) : url()->previous();
@endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div><h4 class="mb-0">Send a message</h4>
      <span class="text-muted">@if($departure){{ $departure->tour?->name }} · {{ $departure->departs_at?->timezone($tz)->format('D, M j, Y') }}@else{{ $bookings->count() }} selected {{ str('booking')->plural($bookings->count()) }}@endif</span></div>
    <a class="btn btn-light" href="{{ $back }}"><i class="ri-arrow-left-line me-1"></i>Back</a>
  </div>

  @if(config('mail.default') === 'log')
    <div class="ui-banner ui-banner-warning mb-3" role="status"><i class="ri-alert-fill ui-banner-icon" aria-hidden="true"></i>
      <div class="ui-banner-body"><b>Email sending is not connected yet.</b> You can prepare and log messages; they reach guests once the email service is set up.</div></div>
  @endif
  @include('admin.includes.validation_errors')

  <form method="post" action="{{ route('messages.send') }}" id="msg-form" class="row g-3">@csrf
    @if($departure)<input type="hidden" name="departure" value="{{ $departure->id }}">@endif
    <div class="col-xl-5">
      <div class="card tl-card"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <h5 class="mb-0">Recipients</h5>
          <span class="text-muted"><span id="msg-count">{{ $eligible }}</span> of {{ $bookings->count() }}</span>
        </div>
        @if($bookings->isEmpty())
          <div class="crm-empty"><i class="ri-user-line"></i>No bookings to message.</div>
        @else
          <label class="msg-all"><input type="checkbox" class="form-check-input" id="msg-all" @checked($eligible)> Everyone who can receive it</label>
          <div class="msg-recipients">
          @foreach($rows as ['booking' => $b, 'why' => $why])
            <label class="msg-recipient {{ $why ? 'is-off' : '' }}" data-booking="{{ $b->id }}">
              <input type="checkbox" class="form-check-input" name="bookings[]" value="{{ $b->id }}" @checked(!$why && (old('bookings') === null || in_array($b->id, old('bookings', [])))) @disabled($why)>
              <span><span class="fw-semibold">{{ $b->first_name }} {{ $b->last_name }}</span> <span class="text-muted">{{ $b->reference }}</span>
                <span class="sub">{{ $b->email ?: 'no email' }}@if(!$departure && $b->tour) · {{ $b->tour->name }}@endif · balance {{ money($b->outstanding_amount ?? 0, $b->currency ?: 'CAD') }}</span>
                <span class="sub text-warning msg-why" @if(!$why) hidden @endif>{{ $why }}</span></span>
            </label>
          @endforeach
          </div>
        @endif
      </div></div>
    </div>

    <div class="col-xl-7">
      <div class="card tl-card"><div class="card-body">
        <div class="mb-3">
          <label class="form-label" for="msg-template">Template</label>
          <select class="form-select" id="msg-template" name="template_id">
            @foreach($templates as $t)<option value="{{ $t->id }}" data-key="{{ $t->key }}" data-subject="{{ $t->subject }}" data-body="{{ $t->body }}" @selected((int) old('template_id', $template?->id) === $t->id)>{{ $t->name }}</option>@endforeach
          </select>
        </div>
        <div class="mb-3"><label class="form-label" for="msg-subject">Subject</label><input class="form-control" id="msg-subject" name="subject" maxlength="200" value="{{ old('subject', $template?->subject) }}" required></div>
        <div class="mb-2"><label class="form-label" for="msg-body">Message</label><textarea class="form-control msg-textarea" id="msg-body" name="body" rows="12" required>{{ old('body', $template?->body) }}</textarea></div>
        <details class="msg-vars mb-3"><summary>Insert a detail <span class="text-muted">— filled in for each guest</span></summary>
          <div class="msg-chips">@foreach(\App\Support\Messages::VARIABLES as $name => $hint)<button type="button" class="msg-chip" data-var="{{ $name }}" title="{{ $hint }}">{{ $name }}</button>@endforeach</div>
        </details>

        <div class="msg-preview" aria-live="polite">
          <div class="msg-preview-head"><i class="ri-eye-line"></i> Preview <span class="text-muted" id="pv-to"></span></div>
          <div class="msg-preview-subject" id="pv-subject"></div>
          <div class="msg-preview-body" id="pv-body"></div>
          <div class="text-danger mt-2" id="pv-unknown" hidden></div>
        </div>

        <div class="d-flex justify-content-end gap-2 mt-3">
          <button class="btn btn-primary" id="msg-send" @disabled(!$eligible)><i class="ri-send-plane-line me-1"></i>Send to <span data-count>{{ $eligible }}</span></button>
        </div>
      </div></div>
    </div>
  </form>

</div></div></div>
<script>
(function () {
  var form = document.getElementById('msg-form'), sel = document.getElementById('msg-template'), subject = document.getElementById('msg-subject'), body = document.getElementById('msg-body');
  var boxes = function () { return Array.prototype.slice.call(form.querySelectorAll('input[name="bookings[]"]')); };
  var all = document.getElementById('msg-all'), sendBtn = document.getElementById('msg-send'), lastFocus = body, timer = null;
  function count() {
    var n = boxes().filter(function (b) { return b.checked && !b.disabled; }).length;
    document.getElementById('msg-count').textContent = n;
    form.querySelectorAll('[data-count]').forEach(function (el) { el.textContent = n; });
    sendBtn.disabled = !n;
    if (all) all.checked = n > 0 && n === boxes().filter(function (b) { return !b.disabled; }).length;
  }
  function preview() {
    clearTimeout(timer);
    timer = setTimeout(function () {
      var fd = new FormData(form);
      if (!fd.getAll('bookings[]').length) boxes().forEach(function (b) { fd.append('bookings[]', b.value); });
      fetch(@json(route('messages.preview')), { method: 'POST', body: fd, headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
          if (!d) return;
          document.getElementById('pv-to').textContent = d.to ? '— as ' + d.to + ' gets it' : '— nobody selected can receive this template';
          document.getElementById('pv-subject').textContent = d.subject || '';
          document.getElementById('pv-body').textContent = d.body || '';
          var u = document.getElementById('pv-unknown');
          u.hidden = !d.unknown.length; u.textContent = d.unknown.length ? 'Unknown detail: {' + d.unknown.join('}, {') + '} — pick one from “Insert a detail”.' : '';
          // Who this template cannot go to (e.g. a balance reminder to someone fully paid).
          form.querySelectorAll('.msg-recipient').forEach(function (row) {
            var why = d.skipped[row.dataset.booking] || '', box = row.querySelector('input'), note = row.querySelector('.msg-why');
            var wasOff = box.disabled;
            box.disabled = !!why; row.classList.toggle('is-off', !!why);
            if (why) box.checked = false; else if (wasOff) box.checked = true;
            note.hidden = !why; note.textContent = why;
          });
          count();
        });
    }, 300);
  }
  if (sel) sel.addEventListener('change', function () {
    var o = sel.options[sel.selectedIndex];
    var edited = body.value.trim() && body.dataset.from && body.value !== body.dataset.from;
    var apply = function () { subject.value = o.dataset.subject; body.value = o.dataset.body; body.dataset.from = body.value; preview(); };
    if (edited && window.dtConfirm) window.dtConfirm('Replace your text with the “' + o.text + '” template? Your changes to the message are lost.', apply, { button: 'Replace text' }); else apply();
  });
  body.dataset.from = body.value;
  [subject, body].forEach(function (el) { el.addEventListener('input', preview); el.addEventListener('focus', function () { lastFocus = el; }); });
  form.querySelectorAll('.msg-chip').forEach(function (chip) {
    chip.addEventListener('click', function () {
      var el = lastFocus, token = '{' + chip.dataset.var + '}', s = el.selectionStart || el.value.length, e = el.selectionEnd || s;
      el.value = el.value.slice(0, s) + token + el.value.slice(e); el.focus(); el.selectionStart = el.selectionEnd = s + token.length; preview();
    });
  });
  form.addEventListener('change', function (e) { if (e.target.name === 'bookings[]') count(); });
  if (all) all.addEventListener('change', function () { boxes().forEach(function (b) { if (!b.disabled) b.checked = all.checked; }); count(); });
  form.addEventListener('submit', function (e) {
    if (form.dataset.ok) return;
    e.preventDefault();
    var n = boxes().filter(function (b) { return b.checked; }).length;
    var go = function () { form.dataset.ok = 1; sendBtn.disabled = true; form.submit(); };
    if (window.dtConfirm) window.dtConfirm('Send this message to ' + n + ' ' + (n === 1 ? 'guest' : 'guests') + '? Each gets their own copy with their details.', go, { button: 'Send ' + n }); else go();
  });
  count(); preview();
})();
</script>
@include('admin.includes.footer')
