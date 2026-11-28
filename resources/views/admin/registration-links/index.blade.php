@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
@php
  $tz = \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;
  $states = \App\Http\Controllers\Admin\RegistrationLinkController::STATES;
  $newLink = session('new_link');
  $dateLabel = fn ($d) => $d ? ($d->tour?->name ?? 'Deleted tour').' · '.$d->departs_at?->timezone($tz)->format('D, M j, Y g:i A') : '—';
@endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div><h4 class="mb-0">Registration links</h4><span class="text-muted">{{ $departure ? $dateLabel($departure) : 'Private links that open the booking form for one date' }}</span></div>
    <div class="d-flex flex-wrap gap-2">
      @if($departure)<a class="btn btn-light" href="{{ route('tour-departures.passengers', $departure) }}"><i class="ri-group-line me-1"></i>Passengers</a>@endif
      <div class="btn-group" role="group" aria-label="Which links">
        <a class="btn {{ $live ? 'btn-primary' : 'btn-light' }}" href="{{ route('registration-links.index', array_filter(['departure' => $departure?->id])) }}">Live</a>
        <a class="btn {{ $live ? 'btn-light' : 'btn-primary' }}" href="{{ route('registration-links.index', array_filter(['departure' => $departure?->id, 'show' => 'all'])) }}">All</a>
      </div>
    </div>
  </div>
  @include('admin.includes.validation_errors')

  <div class="row g-3">
    <div class="col-xl-4">
      <div class="card tl-card"><div class="card-body">
        <div class="tf-head"><div class="tf-icon"><i class="ri-link-m"></i></div><div><h5>New link</h5><p>Send it by WhatsApp, SMS or email. It shows no personal details.</p></div></div>
        <form method="post" action="{{ route('registration-links.store') }}">@csrf
          <div class="mb-3"><label class="form-label" for="rl-date">Date</label>
            <select class="form-select" id="rl-date" name="tour_departure_id" required>
              <option value="">Choose a date…</option>
              @foreach($departures as $d)<option value="{{ $d->id }}" @selected((int) old('tour_departure_id', $departure?->id) === $d->id) @disabled(!$d->is_bookable)>{{ $dateLabel($d) }}{{ $d->is_bookable ? ' · '.$d->available_seats.' left' : ' · closed' }}</option>@endforeach
            </select></div>
          <div class="mb-3"><label class="form-label" for="rl-source">Source <span class="text-muted fw-normal">(optional)</span></label>
            <input class="form-control" id="rl-source" name="source" maxlength="60" list="rl-sources" value="{{ old('source') }}" placeholder="e.g. WhatsApp, Instagram, phone call">
            <datalist id="rl-sources"><option value="WhatsApp"><option value="Phone call"><option value="Instagram"><option value="Facebook"><option value="Email"><option value="Walk-in"><option value="Partner"></datalist></div>
          <div class="mb-3"><label class="form-label" for="rl-customer">Customer email <span class="text-muted fw-normal">(optional)</span></label>
            <input class="form-control" id="rl-customer" name="customer_email" type="email" value="{{ old('customer_email') }}" placeholder="Pre-fills their name and email">
            <div class="form-text">Only for people already in Customers.</div></div>
          <div class="mb-3"><label class="form-label" for="rl-note">Note for staff <span class="text-muted fw-normal">(optional)</span></label><input class="form-control" id="rl-note" name="note" maxlength="255" value="{{ old('note') }}"></div>
          <div class="form-check mb-3"><input type="hidden" name="single_use" value="0"><input class="form-check-input" type="checkbox" id="rl-single" name="single_use" value="1" @checked(old('single_use', '1'))><label class="form-check-label" for="rl-single">One booking only</label></div>
          <button class="btn btn-primary w-100"><i class="ri-link-m me-1"></i>Create link</button>
        </form>
      </div></div>

      <div class="card tl-card mt-3"><div class="card-body">
        <h6 class="mb-2"><i class="ri-information-line me-1"></i>How links work</h6>
        <ul class="text-muted ps-3 mb-0">
          <li>The guest must <b>open</b> the link within <b>{{ $minutes }} minutes</b>.</li>
          <li>After opening they have <b>{{ $grace }} minutes</b> to send the booking form; it is checked again when they send it.</li>
          <li>A link is for one date. “One booking only” links stop after the first booking.</li>
          <li>When a link runs out, seats are not released by it — only bookings take seats.</li>
        </ul>
        @can('edit-settings')
          <form method="post" action="{{ route('registration-links.settings') }}" class="row g-2 mt-2 align-items-end">@csrf
            <div class="col-5"><label class="form-label" for="rl-min">Open within (min)</label><input class="form-control" id="rl-min" type="number" name="minutes" min="1" max="1440" value="{{ $minutes }}"></div>
            <div class="col-5"><label class="form-label" for="rl-grace">Finish within (min)</label><input class="form-control" id="rl-grace" type="number" name="grace" min="1" max="1440" value="{{ $grace }}"></div>
            <div class="col-2"><button class="btn btn-light w-100" title="Save time limits" aria-label="Save time limits"><i class="ri-save-line"></i></button></div>
          </form>
        @endcan
      </div></div>
    </div>

    <div class="col-xl-8">
      <div class="card tl-card"><div class="card-body p-0">
        @if($links->isEmpty())
          <div class="crm-empty py-5"><i class="ri-link-m"></i>{{ $live ? 'No live links. Create one on the left — it appears here with a countdown.' : 'No links yet.' }}</div>
        @else
        <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table">
          <thead><tr><th>Date</th><th>For</th><th>Status</th><th class="text-end"><span class="visually-hidden">Actions</span></th></tr></thead>
          <tbody>
          @foreach($links as $l)
            @php
              $state = $l->state();
              [$label, $tone] = $states[$state];
              $url = \App\Support\RegistrationLinks::urlFor($l);
              $deadline = $state === 'opened' ? $l->opened_at->copy()->addMinutes($grace) : $l->expires_at;
            @endphp
            <tr>
              <td><span class="fw-semibold">{{ $l->departure?->tour?->name ?? 'Deleted tour' }}</span><span class="sub">{{ $l->departure?->departs_at?->timezone($tz)->format('D, M j, g:i A') }}</span></td>
              <td>{{ $l->customer ? $l->customer->first_name.' '.$l->customer->last_name : 'Anyone with the link' }}<span class="sub">{{ $l->source ?: 'No source' }} · by {{ $l->creator?->name ?? '—' }}, {{ $l->created_at->timezone($tz)->format('M j, g:i A') }}</span></td>
              <td><span class="badge rounded-pill bg-{{ $tone }} bg-opacity-10 text-{{ $tone }}">{{ $label }}</span>
                @if(in_array($state, ['active', 'opened'], true))<span class="sub"><span data-countdown="{{ $deadline->toIso8601String() }}"></span> left{{ $state === 'opened' ? ' to finish' : ' to open' }}</span>@endif
                @if($l->booking)<span class="sub"><a href="{{ route('bookings.show', $l->booking) }}">{{ $l->booking->reference }}</a></span>@endif</td>
              <td class="text-end text-nowrap">
                @if($url)<button type="button" class="btn btn-primary btn-sm" data-copy="{{ $url }}"><i class="ri-file-copy-line me-1"></i>Copy</button>@endif
                <button type="button" class="btn btn-light btn-sm" data-bs-toggle="modal" data-bs-target="#rl-{{ $l->id }}">Details</button>
              </td>
            </tr>
          @endforeach
          </tbody>
        </table></div>
        <div class="p-3">{{ $links->links() }}</div>
        @endif
      </div></div>
    </div>
  </div>

  @foreach($links as $l)
    @php
      $state = $l->state();
      [$label, $tone] = $states[$state];
    @endphp
    <div class="modal fade" id="rl-{{ $l->id }}" tabindex="-1" aria-labelledby="rl-{{ $l->id }}-t" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
      <div class="modal-header"><h5 class="modal-title" id="rl-{{ $l->id }}-t">Registration link</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body">
        <dl class="msg-facts">
          <dt>Date</dt><dd>{{ $dateLabel($l->departure) }}</dd>
          <dt>Status</dt><dd><span class="badge rounded-pill bg-{{ $tone }} bg-opacity-10 text-{{ $tone }}">{{ $label }}</span></dd>
          <dt>For</dt><dd>{{ $l->customer ? $l->customer->first_name.' '.$l->customer->last_name.' · '.$l->customer->email : 'Anyone with the link' }}</dd>
          <dt>Source</dt><dd>{{ $l->source ?: '—' }}</dd>
          @if($l->note)<dt>Note</dt><dd>{{ $l->note }}</dd>@endif
          <dt>Created</dt><dd>{{ $l->created_at->timezone($tz)->format('M j, Y g:i:s A') }} by {{ $l->creator?->name ?? '—' }}</dd>
          <dt>Expires</dt><dd>{{ $l->expires_at->timezone($tz)->format('M j, Y g:i:s A') }}</dd>
          <dt>Opened</dt><dd>{{ $l->opened_at ? $l->opened_at->timezone($tz)->format('M j, Y g:i:s A') : 'Not yet' }}</dd>
          <dt>Bookings</dt><dd>{{ $l->uses }}{{ $l->single_use ? ' (one allowed)' : '' }}@if($l->booking) · <a href="{{ route('bookings.show', $l->booking) }}">{{ $l->booking->reference }}</a>@endif</dd>
          @if($l->revoked_at)<dt>Revoked</dt><dd>{{ $l->revoked_at->timezone($tz)->format('M j, Y g:i A') }}{{ $l->revoker ? ' by '.$l->revoker->name : '' }}{{ $l->replaced_by ? ' · replaced by a new link' : '' }}</dd>@endif
        </dl>
      </div>
      <div class="modal-footer">
        @if(in_array($state, ['active', 'opened'], true))
          <form method="post" action="{{ route('registration-links.revoke', $l) }}" data-confirm="Revoke this link? Whoever opens it sees that it has expired." data-confirm-button="Revoke">@csrf<button class="btn btn-outline-danger">Revoke</button></form>
        @endif
        @if($l->departure?->is_bookable)
          <form method="post" action="{{ route('registration-links.regenerate', $l) }}" @if(in_array($state, ['active', 'opened'], true)) data-confirm="Make a new link? This one stops working." data-confirm-button="New link" @endif>@csrf<button class="btn btn-primary">New link with the same settings</button></form>
        @endif
      </div>
    </div></div></div>
  @endforeach

  @if($newLink)
    {{-- Shown once after creating: copy, share on WhatsApp, and see how long it lasts. --}}
    <div class="modal fade" id="rl-new" tabindex="-1" aria-labelledby="rl-new-t" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
      <div class="modal-header"><h5 class="modal-title" id="rl-new-t"><i class="ri-checkbox-circle-fill text-success me-1"></i>Link ready</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body">
        <label class="form-label" for="rl-new-url">Send this link to the guest</label>
        <div class="input-group"><input class="form-control" id="rl-new-url" value="{{ $newLink['url'] }}" readonly><button type="button" class="btn btn-primary" data-copy="{{ $newLink['url'] }}"><i class="ri-file-copy-line me-1"></i>Copy</button></div>
        <p class="mt-3 mb-0">Must be opened within <b data-countdown="{{ $newLink['expires'] }}"></b> (until {{ \Illuminate\Support\Carbon::parse($newLink['expires'])->timezone($tz)->format('g:i A') }}).</p>
      </div>
      <div class="modal-footer"><a class="btn btn-light" href="https://wa.me/?text={{ rawurlencode('Here is your private DreamTour registration link: '.$newLink['url']) }}" target="_blank" rel="noopener"><i class="ri-whatsapp-line me-1"></i>Share on WhatsApp</a><button type="button" class="btn btn-primary" data-bs-dismiss="modal">Done</button></div>
    </div></div></div>
  @endif

</div></div></div>
<script>
(function () {
  // Copy buttons
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy]'); if (!b) return;
    var done = function () { if (window.dtToast) window.dtToast('Link copied.'); };
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(b.dataset.copy).then(done, function () { window.prompt('Copy the link:', b.dataset.copy); });
    else window.prompt('Copy the link:', b.dataset.copy);
  });
  // Countdowns (mm:ss); at zero the page reloads so states are fresh.
  var els = document.querySelectorAll('[data-countdown]');
  function tick() {
    els.forEach(function (el) {
      var left = Math.max(0, Math.round((new Date(el.dataset.countdown) - Date.now()) / 1000));
      el.textContent = left >= 3600 ? Math.floor(left / 3600) + 'h ' + Math.floor(left % 3600 / 60) + 'm' : Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0');
      if (!left && !el.dataset.done) { el.dataset.done = 1; if (!document.querySelector('.modal.show')) setTimeout(function () { location.reload(); }, 1500); }
    });
  }
  if (els.length) { tick(); setInterval(tick, 1000); }
  var fresh = document.getElementById('rl-new');
  if (fresh) window.addEventListener('load', function () { if (window.bootstrap) new bootstrap.Modal(fresh).show(); });
})();
</script>
@include('admin.includes.footer')
