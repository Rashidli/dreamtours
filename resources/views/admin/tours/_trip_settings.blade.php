{{-- Trip details, tour settings brief §2: hotels, room occupancy and flights. Rows are added and removed in place;
     saving keeps every row on screen, in this order. --}}
@php
  $roomOptions = \App\Support\RoomOptions::class;
  $codes = $tour->roomOptionCodes();
  $hotelRows = array_values((array) old('hotels', $tour->hotelList()));
  $flightRows = array_values((array) old('flights', $tour->flightList()));
  $pickedRooms = array_map('strval', (array) old('room_codes', array_values(array_intersect(array_keys($roomOptions::FIXED), $codes))));
  $customRooms = array_values((array) old('custom_rooms', collect($codes)->filter(fn ($c) => str_starts_with($c, 'room_'))->map(fn ($c) => $roomOptions::occupancy($c))->values()->all()));
  $stars = [5 => '★★★★★ 5 stars', 4 => '★★★★ 4 stars', 3 => '★★★ 3 stars', 2 => '★★ 2 stars', 1 => '★ 1 star'];
  $hotelRow = function ($i, $h) use ($stars) {
    return view('admin.tours._repeat_hotel', ['i' => $i, 'h' => (array) $h, 'stars' => $stars])->render();
  };
  $flightRow = fn ($i, $f) => view('admin.tours._repeat_flight', ['i' => $i, 'f' => (array) $f])->render();
  $customRow = fn ($i, $n) => '<div class="tf-repeat-row d-flex align-items-center gap-2" data-repeater-row><input type="number" min="1" max="'.$roomOptions::MAX_GUESTS.'" class="form-control" style="max-width:110px" name="custom_rooms['.$i.']" value="'.e($n).'" aria-label="Guests per room" placeholder="e.g. 5"><span class="text-muted">guests per room</span><button type="button" class="btn btn-sm btn-outline-danger ms-auto" data-repeater-remove aria-label="Remove this room option"><i class="ri-close-line"></i></button></div>';
@endphp
<input type="hidden" name="tour_settings_present" value="1">

<div class="tf-subtle mt-2">
  <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
    <div><div class="tf-label">Hotels</div><div class="text-muted">Every hotel on this trip, also two hotels in the same city. Shown on the tour page.</div></div>
    <button type="button" class="btn btn-outline-primary btn-sm align-self-start" data-repeater-add="tf-hotels"><i class="ri-add-line"></i> Add hotel</button>
  </div>
  <div id="tf-hotels" class="tf-repeat" data-next="{{ count($hotelRows) }}">
    @foreach($hotelRows as $i => $h){!! $hotelRow($i, $h) !!}@endforeach
  </div>
  <p class="tf-repeat-empty text-muted mb-0">No hotels yet — day trips usually have none.</p>
  <template id="tf-hotels-tpl">{!! $hotelRow('__i__', []) !!}</template>
</div>

<div class="tf-subtle mt-3">
  <div class="tf-label">Room occupancy</div>
  <div class="text-muted mb-2">How many guests share one room. Registration offers only the options ticked here that have a price on the date (set per person under <a href="#departures">Dates</a>). Nothing ticked = every room price on a date is offered.</div>
  <div class="row g-2">
    @foreach($roomOptions::FIXED as $code => $guests)
      <div class="col-6 col-md-3"><label class="tf-room-option form-check border rounded p-2 ps-5 mb-0 h-100">
        <input type="checkbox" class="form-check-input" name="room_codes[]" value="{{ $code }}" @checked(in_array($code, $pickedRooms, true))>
        <span class="fw-semibold d-block">{{ $roomOptions::FIXED_LABELS[$code] }}</span><small class="text-muted">{{ $guests }} {{ $guests === 1 ? 'guest' : 'guests' }} per room</small>
      </label></div>
    @endforeach
  </div>
  <div class="mt-3"><div class="fw-semibold mb-1">Custom occupancy</div>
    <div id="tf-custom-rooms" class="tf-repeat d-grid gap-2" data-next="{{ count($customRooms) }}">
      @foreach($customRooms as $i => $n){!! $customRow($i, $n) !!}@endforeach
    </div>
    <button type="button" class="btn btn-outline-primary btn-sm mt-2" data-repeater-add="tf-custom-rooms"><i class="ri-add-line"></i> Add custom occupancy</button>
    <template id="tf-custom-rooms-tpl">{!! $customRow('__i__', '') !!}</template>
  </div>
</div>

<div class="tf-subtle mt-3">
  <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
    <div><div class="tf-label">Flights</div><div class="text-muted">Flights included in the trip, separate from the hotels.</div></div>
    <button type="button" class="btn btn-outline-primary btn-sm align-self-start" data-repeater-add="tf-flights"><i class="ri-add-line"></i> Add flight</button>
  </div>
  <div id="tf-flights" class="tf-repeat" data-next="{{ count($flightRows) }}">
    @foreach($flightRows as $i => $f){!! $flightRow($i, $f) !!}@endforeach
  </div>
  <p class="tf-repeat-empty text-muted mb-0">No flights.</p>
  <template id="tf-flights-tpl">{!! $flightRow('__i__', []) !!}</template>
</div>
