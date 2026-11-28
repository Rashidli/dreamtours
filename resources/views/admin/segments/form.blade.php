@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
@php
  $editing = $segment->exists;
  $rules = old('rules', $segment->rules ?? []);
@endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="d-flex align-items-center gap-2"><a class="btn btn-light btn-sm" href="{{ route('segments.index') }}" aria-label="All segments"><i class="ri-arrow-left-line"></i></a><h4 class="mb-0">{{ $editing ? $segment->name : 'New segment' }}</h4></div>
  </div>
  @include('admin.includes.flash')
  @include('admin.includes.validation_errors')

  <form method="post" action="{{ $editing ? route('segments.update', $segment) : route('segments.store') }}" id="seg-form" class="row g-3">@csrf @if($editing) @method('PUT') @endif
    <div class="col-xl-7">
      <div class="card tl-card"><div class="card-body">
        <div class="row g-2 mb-3">
          <div class="col-md-6"><label class="form-label" for="s-name">Name</label><input class="form-control" id="s-name" name="name" maxlength="120" value="{{ old('name', $segment->name) }}" required placeholder="e.g. Loyal travellers"></div>
          <div class="col-md-6"><label class="form-label" for="s-desc">Note <span class="text-muted fw-normal">(optional)</span></label><input class="form-control" id="s-desc" name="description" maxlength="255" value="{{ old('description', $segment->description) }}"></div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
          <span>Customers who match</span>
          <select class="form-select w-auto" name="match" id="s-match" aria-label="Match"><option value="all" @selected(old('match', $segment->match) === 'all')>all of these (AND)</option><option value="any" @selected(old('match', $segment->match) === 'any')>any of these (OR)</option></select>
        </div>
        <div id="s-rules"></div>
        <button type="button" class="btn btn-light mt-2" id="s-add"><i class="ri-add-line me-1"></i>Add a rule</button>
        <div class="d-flex justify-content-end mt-3"><button class="btn btn-primary">{{ $editing ? 'Save segment' : 'Save segment' }}</button></div>
      </div></div>
    </div>
    <div class="col-xl-5">
      <div class="card tl-card msg-sticky"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-2"><h5 class="mb-0">Audience</h5>
          <select class="form-select w-auto" id="s-channel" aria-label="Channel">@foreach(\App\Models\MarketingConsent::CHANNELS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <div class="seg-counts"><div><span class="text-muted">In segment</span><b id="c-total">—</b></div><div><span class="text-muted">Can receive</span><b id="c-eligible" class="text-success">—</b></div></div>
        <div id="c-blocked" class="text-muted mt-1"></div>
        <h6 class="mt-3 mb-2">First people <span class="text-muted fw-normal">(by name)</span></h6>
        <div id="c-people" class="seg-people"></div>
      </div></div>
    </div>
  </form>

</div></div></div>
<style>
.seg-rule { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr) minmax(0, 1.2fr) auto; gap: 8px; align-items: center; padding: 8px 0; border-bottom: 1px solid #f1f1f1; }
.seg-counts { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.seg-counts > div { background: #f7f7f7; border-radius: 10px; padding: 10px 12px; display: flex; flex-direction: column; }
.seg-counts b { font-size: 24px; }
.seg-people { max-height: 420px; overflow-y: auto; }
.seg-person { display: flex; justify-content: space-between; gap: 8px; padding: 6px 0; border-bottom: 1px solid #f1f1f1; }
@media (max-width: 767.98px) { .seg-rule { grid-template-columns: 1fr 1fr; } }
</style>
<script>
(function () {
  var FIELDS = @json($fields), OPTIONS = @json($options), start = @json(array_values($rules));
  var box = document.getElementById('s-rules'), form = document.getElementById('seg-form'), n = 0, timer = null;
  var esc = function (t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; };
  function valueInput(type, name, value) {
    if (type === 'none') return '<span class="text-muted">—</span><input type="hidden" name="' + name + '" value="1">';
    if (OPTIONS[type]) {
      var o = '<option value="">Choose…</option>';
      Object.keys(OPTIONS[type]).forEach(function (k) { o += '<option value="' + esc(k) + '"' + (String(k) === String(value) ? ' selected' : '') + '>' + esc(OPTIONS[type][k]) + '</option>'; });
      return '<select class="form-select" name="' + name + '" aria-label="Value">' + o + '</select>';
    }
    var t = type === 'date' ? 'date' : (type === 'number' || type === 'days' ? 'number' : 'text');
    return '<input class="form-control" type="' + t + '" name="' + name + '" value="' + esc(value) + '"' + (t === 'number' ? ' min="0" step="any"' : '') + (type === 'days' ? ' placeholder="days"' : '') + ' aria-label="Value">';
  }
  function row(rule) {
    var i = n++, f = rule.field || 'tours_count', def = FIELDS[f], div = document.createElement('div');
    div.className = 'seg-rule';
    var fo = ''; Object.keys(FIELDS).forEach(function (k) { fo += '<option value="' + k + '"' + (k === f ? ' selected' : '') + '>' + esc(FIELDS[k][0]) + '</option>'; });
    var oo = ''; Object.keys(def[2]).forEach(function (k) { oo += '<option value="' + k + '"' + (k === rule.op ? ' selected' : '') + '>' + esc(def[2][k]) + '</option>'; });
    div.innerHTML = '<select class="form-select" name="rules[' + i + '][field]" aria-label="Field">' + fo + '</select>'
      + '<select class="form-select" name="rules[' + i + '][op]" aria-label="Condition">' + oo + '</select>'
      + '<div>' + valueInput(def[1], 'rules[' + i + '][value]', rule.value) + '</div>'
      + '<button type="button" class="btn btn-light" aria-label="Remove rule" data-remove><i class="ri-close-line"></i></button>';
    div.querySelector('select').addEventListener('change', function () { div.replaceWith(row({ field: this.value })); preview(); });
    div.querySelector('[data-remove]').addEventListener('click', function () { div.remove(); preview(); });
    return div;
  }
  function preview() {
    clearTimeout(timer);
    timer = setTimeout(function () {
      var fd = new FormData(form); fd.delete('_method'); fd.append('channel', document.getElementById('s-channel').value);
      fetch(@json(route('segments.preview')), { method: 'POST', body: fd, headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
          if (!d) return;
          document.getElementById('c-total').textContent = d.total.toLocaleString();
          document.getElementById('c-eligible').textContent = d.eligible.toLocaleString();
          document.getElementById('c-blocked').innerHTML = Object.keys(d.blocked).map(function (k) { return esc(k) + ': ' + d.blocked[k]; }).join(' · ');
          document.getElementById('c-people').innerHTML = d.people.length ? d.people.map(function (p) {
            return '<div class="seg-person"><a href="' + esc(p.url) + '" target="_blank" rel="noopener">' + esc(p.name) + '</a><span class="' + (p.blocked ? 'text-muted' : 'text-success') + '">' + esc(p.blocked || 'can receive') + '</span></div>';
          }).join('') : '<p class="text-muted mb-0">Nobody matches.</p>';
        });
    }, 300);
  }
  (start.length ? start : [{}]).forEach(function (r) { box.appendChild(row(r)); });
  document.getElementById('s-add').addEventListener('click', function () { box.appendChild(row({})); preview(); });
  form.addEventListener('input', preview); form.addEventListener('change', preview);
  document.getElementById('s-channel').addEventListener('change', preview);
  preview();
})();
</script>
@include('admin.includes.footer')
