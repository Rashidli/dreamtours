{{-- Cruise information and cabin options (tour settings brief §3, §4). Shown when Cruise is picked in Categories. --}}
@php
  $cruise = $tour->cruiseDetail;
  $v = fn (string $key, $fallback = null) => old('cruise.'.$key, $cruise?->{$key} ?? $fallback);
  $dt = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('Y-m-d\TH:i') : '';
  $ports = array_values((array) old('cruise.ports', $cruise?->ports ?? []));
  $days = array_values((array) old('cruise.itinerary', $cruise?->itinerary ?? []));
  $cabins = array_values((array) old('cabins', collect($tour->roomOptionCodes())->filter(fn ($c) => \App\Support\RoomOptions::isCabin($c))
    ->map(fn ($c) => ['balcony' => \App\Support\RoomOptions::parse($c)['balcony'] ? '1' : '0', 'guests' => \App\Support\RoomOptions::occupancy($c)])->values()->all()));
  $photos = (array) ($cruise?->ship_photos ?? []);
  $media = app(\App\Services\ImageUploadService::class);
  $f = 'form="tour-main-form"';
  $portRow = fn ($i, $p) => '<div class="tf-repeat-row d-flex align-items-center gap-2" data-repeater-row><span class="tf-order text-muted small" aria-hidden="true"></span>'
    .'<input class="form-control" '.$f.' name="cruise[ports]['.$i.'][country]" value="'.e($p['country'] ?? '').'" maxlength="120" placeholder="Country" aria-label="Country">'
    .'<input class="form-control" '.$f.' name="cruise[ports]['.$i.'][port]" value="'.e($p['port'] ?? '').'" maxlength="160" placeholder="Port of call" aria-label="Port of call">'
    .'<div class="btn-group flex-shrink-0"><button type="button" class="btn btn-sm btn-light" data-repeater-up aria-label="Move up"><i class="ri-arrow-up-line"></i></button><button type="button" class="btn btn-sm btn-light" data-repeater-down aria-label="Move down"><i class="ri-arrow-down-line"></i></button><button type="button" class="btn btn-sm btn-outline-danger" data-repeater-remove aria-label="Remove this port"><i class="ri-close-line"></i></button></div></div>';
  $dayRow = fn ($i, $d) => '<div class="tf-repeat-row border rounded p-2" data-repeater-row><div class="d-flex align-items-center gap-2 mb-2"><span class="tf-order fw-semibold text-nowrap">Day</span>'
    .'<input class="form-control" '.$f.' name="cruise[itinerary]['.$i.'][title]" value="'.e($d['title'] ?? '').'" maxlength="255" placeholder="Port (e.g. Cozumel, Mexico) or “At sea”" aria-label="Port or day title">'
    .'<label class="form-check mb-0 text-nowrap"><input type="checkbox" class="form-check-input" '.$f.' name="cruise[itinerary]['.$i.'][at_sea]" value="1" '.(!empty($d['at_sea']) ? 'checked' : '').'> At sea</label>'
    .'<div class="btn-group flex-shrink-0"><button type="button" class="btn btn-sm btn-light" data-repeater-up aria-label="Move up"><i class="ri-arrow-up-line"></i></button><button type="button" class="btn btn-sm btn-light" data-repeater-down aria-label="Move down"><i class="ri-arrow-down-line"></i></button><button type="button" class="btn btn-sm btn-outline-danger" data-repeater-remove aria-label="Remove this day"><i class="ri-close-line"></i></button></div></div>'
    .'<textarea class="form-control" rows="2" '.$f.' name="cruise[itinerary]['.$i.'][description]" maxlength="5000" placeholder="What happens this day: arrival and departure times, excursions, onboard events" aria-label="Day description">'.e($d['description'] ?? '').'</textarea></div>';
  $cabinRow = fn ($i, $c) => '<div class="tf-repeat-row d-flex flex-wrap align-items-center gap-2" data-repeater-row>'
    .'<select class="form-select" style="max-width:200px" '.$f.' name="cabins['.$i.'][balcony]" aria-label="Balcony"><option value="1" '.(($c['balcony'] ?? '1') === '1' ? 'selected' : '').'>With balcony</option><option value="0" '.(($c['balcony'] ?? '1') === '0' ? 'selected' : '').'>Without balcony</option></select>'
    .'<input type="number" min="1" max="'.\App\Support\RoomOptions::MAX_GUESTS.'" class="form-control" style="max-width:110px" '.$f.' name="cabins['.$i.'][guests]" value="'.e($c['guests'] ?? '').'" placeholder="e.g. 2" aria-label="Guests sharing one cabin"><span class="text-muted">guests share one cabin</span>'
    .'<button type="button" class="btn btn-sm btn-outline-danger ms-auto" data-repeater-remove aria-label="Remove this cabin option"><i class="ri-close-line"></i></button></div>';
@endphp
<div class="card tf-section @unless(old('is_cruise',$tour->is_cruise)) d-none @endunless" id="cruise"><div class="card-body">
  <div class="tf-head"><span class="tf-icon"><i class="ri-ship-line"></i></span><div><h5>Cruise details</h5><p>Shown because the trip type is Cruise. Saved with the tour; switching Cruise off keeps them.</p></div></div>

  <div class="tf-label mb-2">Ship</div>
  <div class="row">
    <div class="col-md-6 mb-3"><label class="fw-semibold">Cruise line</label><input class="form-control" {!! $f !!} name="cruise[company]" value="{{ $v('company') }}" placeholder="e.g. Royal Caribbean"></div>
    <div class="col-md-6 mb-3"><label class="fw-semibold">Ship name</label><input class="form-control" {!! $f !!} name="cruise[ship_name]" value="{{ $v('ship_name') }}" placeholder="e.g. Symphony of the Seas"></div>
  </div>
  <div class="mb-3"><label class="fw-semibold" for="tf-ship-photos">Ship photos</label>
    @if($photos)
      <div class="d-flex flex-wrap gap-2 mb-2">
        @foreach($photos as $photo)
          <label class="tf-ship-photo position-relative border rounded overflow-hidden" title="Untick to remove this photo when you save">
            <img src="{{ $media->url($photo) }}" alt="" style="width:120px;height:80px;object-fit:cover;display:block">
            <span class="position-absolute top-0 start-0 m-1 bg-white rounded px-1"><input type="checkbox" class="form-check-input m-0" {!! $f !!} name="cruise_photos_keep[]" value="{{ $photo }}" checked aria-label="Keep this photo"></span>
          </label>
        @endforeach
      </div>
      <div class="form-text mb-1">Untick a photo to remove it when you save.</div>
    @endif
    <input id="tf-ship-photos" type="file" class="form-control @error('cruise_photos.*') is-invalid @enderror" {!! $f !!} name="cruise_photos[]" accept="image/*,.heic,.heif" multiple>
    @error('cruise_photos.*')<div class="invalid-feedback">{{ $message }}</div>@enderror
    <div class="form-text">You can choose several photos at once; they are added after the ones above.</div>
  </div>

  <div class="row">
    <div class="col-md-6"><div class="tf-label mb-2">Embarkation</div>
      <div class="mb-3"><label class="fw-semibold">Departure port</label><input class="form-control" {!! $f !!} name="cruise[departure_port]" value="{{ $v('departure_port') }}" placeholder="e.g. Miami, Florida"></div>
      <div class="mb-3"><label class="fw-semibold">Embarkation date and time</label><input type="datetime-local" class="form-control" {!! $f !!} name="cruise[embark_at]" value="{{ old('cruise.embark_at', $dt($cruise?->embark_at)) }}"></div>
    </div>
    <div class="col-md-6"><div class="tf-label mb-2">Disembarkation</div>
      <div class="mb-3"><label class="fw-semibold">Arrival port</label><input class="form-control" {!! $f !!} name="cruise[arrival_port]" value="{{ $v('arrival_port') }}" placeholder="e.g. Miami, Florida"></div>
      <div class="mb-3"><label class="fw-semibold">Disembarkation date and time</label><input type="datetime-local" class="form-control @error('cruise.disembark_at') is-invalid @enderror" {!! $f !!} name="cruise[disembark_at]" value="{{ old('cruise.disembark_at', $dt($cruise?->disembark_at)) }}">@error('cruise.disembark_at')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    </div>
  </div>
  <div class="row">
    <div class="col-sm-6 col-md-3 mb-3"><label class="fw-semibold">Cruise nights</label><input type="number" min="0" max="365" class="form-control" {!! $f !!} name="cruise[cruise_nights]" value="{{ $v('cruise_nights') }}"></div>
    <div class="col-sm-6 col-md-3 mb-3"><label class="fw-semibold">Days at sea</label><input type="number" min="0" max="365" class="form-control" {!! $f !!} name="cruise[sea_days]" value="{{ $v('sea_days') }}"></div>
  </div>

  <div class="tf-subtle mb-3">
    <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
      <div><div class="tf-label">Route</div><div class="text-muted">Countries and ports of call in sailing order. A country can have several ports.</div></div>
      <button type="button" class="btn btn-outline-primary btn-sm align-self-start" data-repeater-add="tf-ports"><i class="ri-add-line"></i> Add port</button>
    </div>
    <div id="tf-ports" class="tf-repeat tf-ordered d-grid gap-2" data-next="{{ count($ports) }}">@foreach($ports as $i => $p){!! $portRow($i, (array) $p) !!}@endforeach</div>
    <p class="tf-repeat-empty text-muted mb-0">No ports yet.</p>
    <template id="tf-ports-tpl">{!! $portRow('__i__', []) !!}</template>
  </div>

  <div class="tf-label mb-2">Onboard experience</div>
  <div class="row">
    <div class="col-md-6 mb-3"><label class="fw-semibold">Ship amenities</label><textarea class="form-control" rows="4" {!! $f !!} name="cruise[amenities]" placeholder="Pools, spa, theatre, kids club…">{{ $v('amenities') }}</textarea></div>
    <div class="col-md-6 mb-3"><label class="fw-semibold">Dining arrangements</label><textarea class="form-control" rows="4" {!! $f !!} name="cruise[dining]" placeholder="Main dining room, buffet, specialty restaurants, drinks package…">{{ $v('dining') }}</textarea></div>
  </div>

  <div class="tf-subtle mb-3">
    <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
      <div><div class="tf-label">Cruise itinerary</div><div class="text-muted">Each day of the sailing in order, port visits and days at sea.</div></div>
      <button type="button" class="btn btn-outline-primary btn-sm align-self-start" data-repeater-add="tf-cruise-days"><i class="ri-add-line"></i> Add day</button>
    </div>
    <div id="tf-cruise-days" class="tf-repeat tf-ordered d-grid gap-2" data-next="{{ count($days) }}">@foreach($days as $i => $d){!! $dayRow($i, (array) $d) !!}@endforeach</div>
    <p class="tf-repeat-empty text-muted mb-0">No days yet.</p>
    <template id="tf-cruise-days-tpl">{!! $dayRow('__i__', []) !!}</template>
  </div>

  <div class="tf-subtle mb-3">
    <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
      <div><div class="tf-label">Cabin options</div><div class="text-muted">Each option is a balcony choice plus how many guests share the cabin. Registration shows only these combinations, when they have a price on the date (set per person under <a href="#departures">Dates</a>).</div></div>
      <button type="button" class="btn btn-outline-primary btn-sm align-self-start" data-repeater-add="tf-cabins"><i class="ri-add-line"></i> Add cabin option</button>
    </div>
    <div id="tf-cabins" class="tf-repeat d-grid gap-2" data-next="{{ count($cabins) }}">@foreach($cabins as $i => $c){!! $cabinRow($i, (array) $c) !!}@endforeach</div>
    <p class="tf-repeat-empty text-muted mb-0">No cabin options yet.</p>
    <template id="tf-cabins-tpl">{!! $cabinRow('__i__', []) !!}</template>
  </div>

  <div class="row">
    <div class="col-md-6 mb-3 mb-md-0"><label class="fw-semibold">Cabin notes</label><input class="form-control" {!! $f !!} name="cruise[cabin_type]" value="{{ $v('cabin_type') }}" placeholder="Optional, e.g. category names"></div>
    <div class="col-md-6"><label class="fw-semibold">Required documents</label><textarea class="form-control" rows="3" {!! $f !!} name="cruise[documents]">{{ old('cruise.documents', implode("\n", $cruise?->documents ?? [])) }}</textarea><div class="form-text">One per line.</div></div>
  </div>
</div></div>
