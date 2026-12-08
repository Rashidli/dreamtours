{{-- Commission rules: for all partners ($partner null) or one partner. Rates per passenger, and boosters (sprint note 35). --}}
@php
  $canEdit = auth()->user()->can('edit-partners');
  $fid = 'rule-'.($partner?->id ?? 'all');
  $rates = $rules->where('kind', '!=', 'booster');
  $boosters = $rules->where('kind', 'booster')->sortBy('min_passengers');
@endphp
<div class="card tl-card"><div class="card-body">
  <div class="tf-head"><div class="tf-icon"><i class="ri-percent-line"></i></div><div><h5>{{ $title }}</h5><p>{{ $hint }}</p></div></div>
  @if($rates->isEmpty())
    <p class="text-muted mb-0">{{ $partner ? 'No own rate — the default commission applies.' : 'No default yet: partners without their own rate earn nothing.' }}</p>
  @endif
  @foreach([['Rates', $rates], ['Boosters — extra per passenger once enough are sold on one date', $boosters]] as [$heading, $list])
    @if($list->isNotEmpty())
    <div class="small text-uppercase text-muted fw-semibold mt-2">{{ $heading }}</div>
    @endif
    @foreach($list as $r)
      <div class="d-flex justify-content-between align-items-center gap-2 py-2 border-bottom {{ $r->is_active ? '' : 'text-muted' }}">
        <div>
          @if($r->kind === 'booster')
            From <span class="fw-semibold">{{ $r->min_passengers }}</span> passengers: <span class="fw-semibold">+{{ money($r->amount_per_passenger) }}</span> each · {{ $r->scopeLabel() }}
          @else
            <span class="fw-semibold">{{ money($r->amount_per_passenger) }}</span> per passenger · {{ $r->scopeLabel() }}
          @endif
          @unless($r->is_active) <span class="badge rounded-pill bg-light text-body">Off</span>@endunless
        </div>
        @if($canEdit)
        <div class="dropdown flex-shrink-0"><button class="btn btn-sm btn-light" type="button" data-bs-toggle="dropdown" aria-label="Rule actions"><i class="ri-more-2-fill"></i></button>
          <div class="dropdown-menu dropdown-menu-end p-2" style="min-width:250px">
            <form method="post" action="{{ route('partners.rules.toggle', $r) }}">@csrf<button class="dropdown-item">{{ $r->is_active ? 'Switch off' : 'Switch on' }}</button></form>
            <form method="post" action="{{ route('partners.rules.copy', $r) }}" class="px-2 py-1">@csrf
              <label class="form-label small mb-1" for="copy-{{ $r->id }}">Copy to</label>
              <div class="d-flex gap-1"><select class="form-select form-select-sm" id="copy-{{ $r->id }}" name="to_partner"><option value="">All partners (default)</option>@foreach($allPartners as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select><button class="btn btn-sm btn-outline-primary">Copy</button></div>
            </form>
            <div class="dropdown-divider"></div>
            <form method="post" action="{{ route('partners.rules.destroy', $r) }}" data-confirm="Remove this rule? Commissions already recorded keep their rate.">@csrf @method('DELETE')<button class="dropdown-item text-danger">Remove</button></form>
          </div></div>
        @endif
      </div>
    @endforeach
  @endforeach
  @if($canEdit)
    <details class="mt-3"><summary class="fw-semibold" style="cursor:pointer">Add a rate or booster</summary>
      <form method="post" action="{{ route('partners.rules.store') }}" class="mt-2" data-rule-form>@csrf
        @if($partner)<input type="hidden" name="partner_id" value="{{ $partner->id }}">@endif
        <div class="mb-2"><label class="form-label" for="{{ $fid }}-kind">Type</label>
          <select class="form-select" id="{{ $fid }}-kind" name="kind" data-rule-kind><option value="rate">Rate per passenger</option><option value="booster">Booster (extra after N passengers on one date)</option></select></div>
        <div class="mb-2"><label class="form-label" for="{{ $fid }}-scope">Applies to</label>
          <select class="form-select" id="{{ $fid }}-scope" name="scope" data-rule-scope><option value="any">Any trip</option><option value="tour">One tour</option><option value="date">One trip date</option><option value="band">Trips in a price range</option></select></div>
        <div class="mb-2" data-scope="tour" hidden><label class="form-label" for="{{ $fid }}-tour">Tour</label><select class="form-select" id="{{ $fid }}-tour" name="tour_id"><option value="">Choose…</option>@foreach($tours as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></div>
        <div class="mb-2" data-scope="date" hidden><label class="form-label" for="{{ $fid }}-date">Trip date</label><select class="form-select" id="{{ $fid }}-date" name="tour_departure_id"><option value="">Choose…</option>@foreach($dates as $d)<option value="{{ $d->id }}">{{ $d->departs_at->format('M j, Y') }} — {{ $d->tour?->name }}</option>@endforeach</select></div>
        <div class="row g-2 mb-2" data-scope="band" hidden>
          <div class="col-6"><label class="form-label" for="{{ $fid }}-min">Trip price from</label><input class="form-control" id="{{ $fid }}-min" type="number" step="0.01" min="0" name="min_price" placeholder="80"></div>
          <div class="col-6"><label class="form-label" for="{{ $fid }}-max">up to</label><input class="form-control" id="{{ $fid }}-max" type="number" step="0.01" min="0" name="max_price" placeholder="119.99"></div>
        </div>
        <div class="mb-2" data-kind="booster" hidden><label class="form-label" for="{{ $fid }}-minp">From how many passengers sold on one date</label><input class="form-control" id="{{ $fid }}-minp" type="number" min="1" name="min_passengers" placeholder="10"></div>
        <div class="mb-2"><label class="form-label" for="{{ $fid }}-amt"><span data-kind="rate">Commission per passenger</span><span data-kind="booster" hidden>Extra per passenger (for all of them)</span></label><div class="input-group"><span class="input-group-text">CA$</span><input class="form-control" id="{{ $fid }}-amt" type="number" step="0.01" min="0" name="amount_per_passenger" required placeholder="5.00"></div></div>
        <button class="btn btn-primary w-100">Save</button>
        <div class="form-text">Rates apply to bookings that get their first commission after saving. Boosters: once the step is reached, every earning passenger on that date gets the extra (the highest step reached counts), e.g. from 10 → +2, from 15 → +3.</div>
      </form>
    </details>
  @endif
</div></div>
@once
<script>
document.addEventListener('change', function (e) {
  var form = e.target.closest('[data-rule-form]');
  if (!form) return;
  if (e.target.matches('[data-rule-scope]')) form.querySelectorAll('[data-scope]').forEach(function (el) { el.hidden = el.dataset.scope !== e.target.value; });
  if (e.target.matches('[data-rule-kind]')) form.querySelectorAll('[data-kind]').forEach(function (el) { el.hidden = el.dataset.kind !== e.target.value; });
});
</script>
@endonce
