{{-- Commission rules: for all partners ($partner null) or one partner. Rules are switched off, never deleted. --}}
@php
  $canEdit = auth()->user()->can('edit-partners');
  $fid = 'rule-'.($partner?->id ?? 'all');
@endphp
<div class="card tl-card"><div class="card-body">
  <div class="tf-head"><div class="tf-icon"><i class="ri-percent-line"></i></div><div><h5>{{ $title }}</h5><p>{{ $hint }}</p></div></div>
  @forelse($rules as $r)
    <div class="d-flex justify-content-between align-items-center py-2 border-bottom {{ $r->is_active ? '' : 'text-muted' }}">
      <div><span class="fw-semibold">{{ money($r->amount_per_passenger) }}</span> per passenger · {{ $r->scopeLabel() }}@unless($r->is_active) <span class="badge rounded-pill bg-light text-body">Off</span>@endunless</div>
      @if($canEdit)<form method="post" action="{{ route('partners.rules.toggle', $r) }}">@csrf<button class="btn btn-link btn-sm p-0">{{ $r->is_active ? 'Switch off' : 'Switch on' }}</button></form>@endif
    </div>
  @empty
    <p class="text-muted mb-0">{{ $partner ? 'No own rate — the default commission applies.' : 'No default yet: partners without their own rate earn nothing.' }}</p>
  @endforelse
  @if($canEdit)
    <details class="mt-3"><summary class="fw-semibold" style="cursor:pointer">Add a rate</summary>
      <form method="post" action="{{ route('partners.rules.store') }}" class="mt-2" data-rule-form>@csrf
        @if($partner)<input type="hidden" name="partner_id" value="{{ $partner->id }}">@endif
        <div class="mb-2"><label class="form-label" for="{{ $fid }}-scope">Applies to</label>
          <select class="form-select" id="{{ $fid }}-scope" name="scope" data-rule-scope><option value="any">Any trip</option><option value="tour">One tour</option><option value="band">Trips in a price range</option></select></div>
        <div class="mb-2" data-scope="tour" hidden><label class="form-label" for="{{ $fid }}-tour">Tour</label><select class="form-select" id="{{ $fid }}-tour" name="tour_id"><option value="">Choose…</option>@foreach($tours as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></div>
        <div class="row g-2 mb-2" data-scope="band" hidden>
          <div class="col-6"><label class="form-label" for="{{ $fid }}-min">Trip price from</label><input class="form-control" id="{{ $fid }}-min" type="number" step="0.01" min="0" name="min_price" placeholder="80"></div>
          <div class="col-6"><label class="form-label" for="{{ $fid }}-max">up to</label><input class="form-control" id="{{ $fid }}-max" type="number" step="0.01" min="0" name="max_price" placeholder="119.99"></div>
        </div>
        <div class="mb-2"><label class="form-label" for="{{ $fid }}-amt">Commission per passenger</label><div class="input-group"><span class="input-group-text">CA$</span><input class="form-control" id="{{ $fid }}-amt" type="number" step="0.01" min="0" name="amount_per_passenger" required placeholder="5.00"></div></div>
        <button class="btn btn-primary w-100">Save rate</button>
        <div class="form-text">Applies to bookings that get their first commission after saving; earlier ones keep their rate.</div>
      </form>
    </details>
  @endif
</div></div>
@once
<script>
document.addEventListener('change', function (e) {
  if (!e.target.matches('[data-rule-scope]')) return;
  var form = e.target.closest('[data-rule-form]');
  form.querySelectorAll('[data-scope]').forEach(function (el) { el.hidden = el.dataset.scope !== e.target.value; });
});
</script>
@endonce
