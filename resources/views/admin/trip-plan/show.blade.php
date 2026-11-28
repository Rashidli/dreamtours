@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-tripplan.css') }}?v={{ @filemtime(public_path('assets/css/admin-tripplan.css')) }}">
@php
  $local = fn ($at) => $at?->copy()->timezone($tz);
  $input = fn ($at) => $at ? $at->copy()->timezone($tz)->format('Y-m-d\TH:i') : '';
  $days = $departure->stops->groupBy('day_number');
  $multiDay = $days->count() > 1;
  $back = $office ? route('tour-departures.passengers', $departure) : route('my-trips.show', $departure);
@endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div><h4 class="mb-0">Day plan</h4><span class="text-muted">{{ $departure->tour->name }} · {{ $local($departure->departs_at)->format('D, M j, Y · g:i A') }}</span></div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-light" href="{{ $back }}"><i class="ri-arrow-left-line me-1"></i>{{ $office ? 'Passengers' : 'Trip' }}</a>
      <a class="btn btn-light" href="{{ route('my-trips.show', $departure) }}#roster"><i class="ri-checkbox-multiple-line me-1"></i>Check-in</a>
    </div>
  </div>
  @include('admin.includes.flash')
  @include('admin.includes.validation_errors')

  {{-- Right now: what the leader needs at a glance. --}}
  <div class="tp-now">
    <div class="tp-now-item"><span class="tp-now-label">Now</span><span class="tp-now-value">{{ $next['current']?->name ?? '—' }}</span>@if($next['current']?->return_at)<span class="tp-now-sub">bus leaves {{ $local($next['current']->return_at)->format('g:i A') }}</span>@endif</div>
    <div class="tp-now-item"><span class="tp-now-label">Next stop</span><span class="tp-now-value">{{ $next['next']?->name ?? '—' }}</span>@if($next['next']?->arrive_at)<span class="tp-now-sub">arrive {{ $local($next['next']->arrive_at)->format('g:i A') }}</span>@endif</div>
    <div class="tp-now-item tp-now-bus"><span class="tp-now-label">{{ $next['bus']['label'] ?? 'Next bus departure' }}</span>@if($next['bus'])<span class="tp-now-value"><span data-countdown="{{ $next['bus']['at']->toIso8601String() }}"></span></span><span class="tp-now-sub">at {{ $local($next['bus']['at'])->format('g:i A') }}</span>@else<span class="tp-now-value">—</span>@endif</div>
    <a class="tp-now-item {{ $missing ? 'is-alert' : '' }}" href="{{ route('my-trips.show', [$departure, 'attendance' => 'missing']) }}#roster"><span class="tp-now-label">Still missing</span><span class="tp-now-value">{{ $missing }}</span><span class="tp-now-sub">{{ $missing ? 'tap to see who' : 'everyone is here' }}</span></a>
  </div>

  <div class="row g-3">
    <div class="col-xl-8">
      @if($departure->stops->isEmpty())
        <div class="card tl-card"><div class="card-body">
          <div class="crm-empty py-4"><i class="ri-route-line"></i>No day plan for this date yet.
            @if($canEdit)<form method="post" action="{{ route('trip-plan.prepare', $departure) }}" class="mt-3">@csrf<button class="btn btn-primary"><i class="ri-magic-line me-1"></i>Make it from the tour itinerary</button></form>@endif
          </div>
        </div></div>
      @endif

      @foreach($days as $day => $stops)
        <div class="card tl-card mb-3"><div class="card-body p-0">
          @if($multiDay)<div class="tp-day">Day {{ $day }} · {{ $local($departure->departs_at)->copy()->addDays($day - 1)->format('D, M j') }}</div>@endif
          @foreach($stops as $stop)
            @php
              $isNow = $next['current']?->is($stop);
            @endphp
            <div class="tp-stop {{ $stop->is_cancelled ? 'is-cancelled' : '' }} {{ $isNow ? 'is-now' : '' }}" id="stop-{{ $stop->id }}">
              <div class="tp-times">
                <span class="tp-time">{{ $stop->arrive_at ? $local($stop->arrive_at)->format('g:i A') : '—' }}</span>
                @if($stop->return_at)<span class="tp-time-back"><i class="ri-bus-line"></i> {{ $local($stop->return_at)->format('g:i A') }}</span>@endif
              </div>
              <div class="tp-body">
                <div class="tp-name">{{ $stop->name }}@if($stop->is_cancelled) <span class="badge rounded-pill bg-secondary">Cancelled</span>@endif @if($isNow) <span class="badge rounded-pill bg-success">Now</span>@endif</div>
                @if($stop->meeting_place)<div class="text-muted"><i class="ri-map-pin-line"></i> {{ $stop->meeting_place }}@if($stop->map_url) · <a href="{{ $stop->map_url }}" target="_blank" rel="noopener">Map</a>@endif</div>@elseif($stop->map_url)<div><a href="{{ $stop->map_url }}" target="_blank" rel="noopener"><i class="ri-map-pin-line"></i> Map</a></div>@endif
                @if($stop->instructions)<div class="tp-note"><i class="ri-information-line"></i> {{ $stop->instructions }}</div>@endif
                @if($stop->leader_notes)<div class="tp-note tp-note-staff"><i class="ri-lock-line"></i> {{ $stop->leader_notes }}</div>@endif
                @if($stop->changes->isNotEmpty())<div class="text-muted tp-changed">Changed {{ $stop->changes->count() }}× · last by {{ $stop->changes->first()->user?->name ?? '—' }} at {{ $local($stop->changes->first()->created_at)->format('g:i A') }}</div>@endif
                @if($canEdit && !$stop->is_cancelled)
                  <div class="tp-actions">
                    <button type="button" class="btn btn-primary btn-sm" data-change-time data-stop="{{ $stop->id }}" data-name="{{ $stop->name }}" data-field="return_at" data-arrive="{{ $input($stop->arrive_at) }}" data-return="{{ $input($stop->return_at) }}"><i class="ri-time-line me-1"></i>Change time</button>
                    <button type="button" class="btn btn-light btn-sm" data-edit-stop data-stop="{{ $stop->id }}" data-name="{{ $stop->name }}" data-meeting="{{ $stop->meeting_place }}" data-instructions="{{ $stop->instructions }}" data-notes="{{ $stop->leader_notes }}" data-map="{{ $stop->map_url }}">Details</button>
                    <form method="post" action="{{ route('trip-plan.stops.cancel', [$departure, $stop]) }}" class="d-inline" data-confirm="Cancel {{ $stop->name }}? Its reminders will not go out. Guests are not messaged — tell them on the bus." data-confirm-button="Cancel stop">@csrf<button class="btn btn-link btn-sm text-danger">Cancel stop</button></form>
                  </div>
                @endif
              </div>
            </div>
          @endforeach
        </div></div>
      @endforeach

      @if($canEdit)
        <details class="card tl-card mb-3"><summary class="card-body fw-semibold" style="cursor:pointer"><i class="ri-add-line me-1"></i>Add a stop</summary>
          <form method="post" action="{{ route('trip-plan.stops.store', $departure) }}" class="card-body pt-0 row g-2">@csrf
            <div class="col-md-6"><label class="form-label" for="ns-name">Stop</label><input class="form-control" id="ns-name" name="name" maxlength="150" required></div>
            <div class="col-md-6"><label class="form-label" for="ns-place">Meeting place</label><input class="form-control" id="ns-place" name="meeting_place" maxlength="200"></div>
            <div class="col-6 col-md-4"><label class="form-label" for="ns-arrive">Arrive</label><input class="form-control" id="ns-arrive" type="datetime-local" name="arrive" value="{{ $input($departure->departs_at) }}"></div>
            <div class="col-6 col-md-4"><label class="form-label" for="ns-return">Bus leaves</label><input class="form-control" id="ns-return" type="datetime-local" name="return"></div>
            <div class="col-md-4"><label class="form-label" for="ns-day">Day</label><input class="form-control" id="ns-day" type="number" min="1" max="60" name="day_number" value="1"></div>
            <div class="col-12"><label class="form-label" for="ns-ins">Note for guests</label><input class="form-control" id="ns-ins" name="instructions" maxlength="2000"></div>
            <div class="col-12"><button class="btn btn-primary">Add stop</button></div>
          </form>
        </details>
      @endif
    </div>

    <div class="col-xl-4">
      <div class="card tl-card mb-3"><div class="card-body">
        <div class="tf-head"><div class="tf-icon"><i class="ri-alarm-line"></i></div><div><h5>Trip alerts</h5><p>Automatic messages to the {{ $recipients }} {{ str('guest')->plural($recipients) }} who can receive them.</p></div></div>
        <ul class="text-muted ps-3">
          <li>Before the trip leaves: {{ implode(', ', $departureMinutes) ?: '—' }} min</li>
          <li>Before the bus leaves each stop: {{ implode(', ', $returnMinutes) ?: '—' }} min</li>
          <li>When a time changes, old reminders are cancelled and new ones follow the new time.</li>
        </ul>
        @if($office && $canEdit)
          <form method="post" action="{{ route('trip-plan.alerts', $departure) }}" @unless($departure->trip_alerts_on) data-confirm="Switch trip alerts on for this date? Guests get automatic reminders by email." data-confirm-button="Switch on" @endunless>@csrf
            <button class="btn {{ $departure->trip_alerts_on ? 'btn-light' : 'btn-primary' }} w-100">{{ $departure->trip_alerts_on ? 'Switch alerts off' : 'Switch alerts on' }}</button></form>
        @endif
        <p class="mt-2 mb-0"><span class="badge rounded-pill {{ $departure->trip_alerts_on ? 'bg-success' : 'bg-light text-body' }}">{{ $departure->trip_alerts_on ? 'On' : 'Off' }}</span>@if(config('mail.default') === 'log') <span class="text-warning">Email is not connected yet: messages are only logged.</span>@endif</p>
        @can('edit-settings')
          <details class="mt-3"><summary class="text-muted" style="cursor:pointer">Reminder times (all dates)</summary>
            <form method="post" action="{{ route('trip-plan.settings') }}" class="row g-2 mt-1">@csrf
              <div class="col-6"><label class="form-label" for="tp-dep">Before departure</label><input class="form-control" id="tp-dep" name="departure" value="{{ implode(', ', $departureMinutes) }}"></div>
              <div class="col-6"><label class="form-label" for="tp-ret">Before bus leaves</label><input class="form-control" id="tp-ret" name="return" value="{{ implode(', ', $returnMinutes) }}"></div>
              <div class="col-12"><button class="btn btn-light w-100">Save minutes</button></div>
            </form></details>
        @endcan
      </div></div>

      <div class="card tl-card"><div class="card-body">
        <h5 class="mb-3">Changes today</h5>
        @forelse($changes as $c)
          @php
            $counts = ($sent['stop_change:'.$c->id] ?? collect())->pluck('n', 'status');
          @endphp
          <div class="tp-change">
            <div><span class="fw-semibold">{{ $c->stop?->name }}</span> · {{ \App\Models\DepartureStopChange::FIELDS[$c->field] ?? $c->field }}</div>
            @if($c->field !== 'cancelled')<div>{{ $c->old_value ? $local($c->old_value)->format('g:i A') : 'not set' }} → <b>{{ $c->new_value ? $local($c->new_value)->format('g:i A') : '—' }}</b></div>@endif
            <div class="text-muted">{{ $c->user?->name ?? '—' }}, {{ $local($c->created_at)->format('M j, g:i A') }}{{ $c->reason ? ' · '.$c->reason : '' }}</div>
            <div class="text-muted">@if($c->notified){{ $c->recipients }} {{ str('guest')->plural($c->recipients) }} told @if($counts->sum()) — {{ $counts['sent'] ?? 0 }} sent @endif @if($counts['failed'] ?? 0)<span class="text-danger">· {{ $counts['failed'] }} failed</span>@endif @if($counts['queued'] ?? 0)· {{ $counts['queued'] }} waiting @endif @else Guests not messaged @endif</div>
          </div>
        @empty
          <p class="text-muted mb-0">No time changes.</p>
        @endforelse
      </div></div>
    </div>
  </div>

  @if($canEdit)
  <div class="modal fade" id="tp-time" tabindex="-1" aria-labelledby="tp-time-t" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form method="post" id="tp-time-form">@csrf
      <div class="modal-header"><h5 class="modal-title" id="tp-time-t">Change time</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body">
        <div class="btn-group w-100 mb-3" role="radiogroup" aria-label="Which time">
          <input type="radio" class="btn-check" name="field" value="return_at" id="tp-f-return" checked><label class="btn btn-outline-primary" for="tp-f-return"><i class="ri-bus-line me-1"></i>Bus leaves</label>
          <input type="radio" class="btn-check" name="field" value="arrive_at" id="tp-f-arrive"><label class="btn btn-outline-primary" for="tp-f-arrive">Arrival</label>
        </div>
        <label class="form-label" for="tp-new">New time</label>
        <input class="form-control form-control-lg mb-2" type="datetime-local" id="tp-new" name="time" required>
        <div class="d-flex gap-2 mb-3">@foreach([-15, -5, 5, 15, 30] as $d)<button type="button" class="btn btn-light btn-sm flex-fill" data-shift="{{ $d }}">{{ $d > 0 ? '+' : '' }}{{ $d }} min</button>@endforeach</div>
        <label class="form-label" for="tp-reason">Reason <span class="text-muted fw-normal">(optional, kept in history)</span></label>
        <input class="form-control mb-3" id="tp-reason" name="reason" maxlength="255" placeholder="e.g. traffic on the QEW">
        <div class="form-check"><input type="hidden" name="notify" value="0"><input class="form-check-input" type="checkbox" id="tp-notify" name="notify" value="1" checked><label class="form-check-label" for="tp-notify">Tell the {{ $recipients }} {{ str('guest')->plural($recipients) }} now</label></div>
        <p class="text-muted mt-2 mb-0">Also announce it on the bus — messages can arrive late.</p>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save new time</button></div>
    </form>
  </div></div></div>

  <div class="modal fade" id="tp-edit" tabindex="-1" aria-labelledby="tp-edit-t" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form method="post" id="tp-edit-form">@csrf @method('PUT')
      <div class="modal-header"><h5 class="modal-title" id="tp-edit-t">Stop details</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body">
        <div class="mb-2"><label class="form-label" for="te-name">Stop</label><input class="form-control" id="te-name" name="name" maxlength="150" required></div>
        <div class="mb-2"><label class="form-label" for="te-place">Meeting place</label><input class="form-control" id="te-place" name="meeting_place" maxlength="200" placeholder="Where guests meet the bus"></div>
        <div class="mb-2"><label class="form-label" for="te-map">Map link</label><input class="form-control" id="te-map" type="url" name="map_url" maxlength="500"></div>
        <div class="mb-2"><label class="form-label" for="te-ins">Note for guests</label><textarea class="form-control" id="te-ins" name="instructions" rows="2" maxlength="2000"></textarea><div class="form-text">Used in time-change and reminder messages.</div></div>
        <div class="mb-2"><label class="form-label" for="te-notes">Staff note</label><textarea class="form-control" id="te-notes" name="leader_notes" rows="2" maxlength="2000"></textarea><div class="form-text">Only staff see this.</div></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save</button></div>
    </form>
  </div></div></div>
  @endif

</div></div></div>
<script>
(function () {
  var base = @json(url('admin/departures/'.$departure->id.'/plan/stops'));
  function modal(id) { return window.bootstrap ? bootstrap.Modal.getOrCreateInstance(document.getElementById(id)) : null; }
  var timeForm = document.getElementById('tp-time-form'), timeInput = document.getElementById('tp-new'), current = null;
  function fill() {
    if (!current) return;
    var field = timeForm.querySelector('input[name=field]:checked').value;
    timeInput.value = (field === 'arrive_at' ? current.dataset.arrive : current.dataset.return) || current.dataset.arrive || current.dataset.return || '';
  }
  document.addEventListener('click', function (e) {
    var t = e.target.closest('[data-change-time]');
    if (t && timeForm) {
      current = t; timeForm.action = base + '/' + t.dataset.stop + '/time';
      document.getElementById('tp-time-t').textContent = 'Change time — ' + t.dataset.name;
      document.getElementById('tp-f-' + (t.dataset.return ? 'return' : 'arrive')).checked = true; fill(); modal('tp-time').show();
    }
    var ed = e.target.closest('[data-edit-stop]');
    if (ed) {
      var f = document.getElementById('tp-edit-form'); f.action = base + '/' + ed.dataset.stop;
      f.name.value = ed.dataset.name; f.meeting_place.value = ed.dataset.meeting || ''; f.map_url.value = ed.dataset.map || '';
      f.instructions.value = ed.dataset.instructions || ''; f.leader_notes.value = ed.dataset.notes || ''; modal('tp-edit').show();
    }
    var sh = e.target.closest('[data-shift]');
    if (sh && timeInput.value) {
      var d = new Date(timeInput.value); d.setMinutes(d.getMinutes() + parseInt(sh.dataset.shift, 10));
      var p = function (n) { return String(n).padStart(2, '0'); };
      timeInput.value = d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + 'T' + p(d.getHours()) + ':' + p(d.getMinutes());
    }
  });
  if (timeForm) timeForm.addEventListener('change', function (e) { if (e.target.name === 'field') fill(); });
  // Countdown to the next bus departure.
  var cd = document.querySelectorAll('[data-countdown]');
  function tick() { cd.forEach(function (el) { var s = Math.round((new Date(el.dataset.countdown) - Date.now()) / 1000); if (s <= 0) { el.textContent = 'now'; return; } var h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60); el.textContent = h ? h + 'h ' + m + 'm' : m + ' min'; }); }
  if (cd.length) { tick(); setInterval(tick, 15000); }
})();
</script>
@include('admin.includes.footer')
