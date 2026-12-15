{{-- Tour page: hotels, flights and cruise information from Admin › Tours › Trip details (tour settings brief §2–3).
     Uses only classes already in the compiled stylesheet. --}}
@php
  $hotels = $tour->hotelList();
  $flights = $tour->flightList();
  $cruise = $tour->is_cruise ? $tour->cruiseDetail : null;
  $cruiseFacts = $cruise ? collect([
    'Cruise line' => $cruise->company,
    'Ship' => $cruise->ship_name,
    'Embarkation' => collect([$cruise->departure_port, $cruise->embark_at?->format('D, M j, Y · g:i A')])->filter()->implode(' · '),
    'Disembarkation' => collect([$cruise->arrival_port, $cruise->disembark_at?->format('D, M j, Y · g:i A')])->filter()->implode(' · '),
    'Duration' => collect([$cruise->cruise_nights !== null ? $cruise->cruise_nights.' '.str('night')->plural($cruise->cruise_nights) : null, $cruise->sea_days !== null ? $cruise->sea_days.' '.str('day')->plural($cruise->sea_days).' at sea' : null])->filter()->implode(' · '),
    'Countries' => implode(', ', $cruise->countries()),
  ])->filter(fn ($v) => filled($v)) : collect();
  $when = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('D, M j · g:i A') : null;
@endphp

@if($cruise && ($cruiseFacts->isNotEmpty() || $cruise->ship_photos || $cruise->ports || $cruise->itinerary || $cruise->amenities || $cruise->dining))
  <div>
    <h2 class="font-display text-2xl font-bold text-ink-900">Your cruise</h2>
    @if($photos = $cruise->shipPhotoUrls())
      <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3">
        @foreach($photos as $url)<img src="{{ $url }}" alt="{{ $cruise->ship_name ?: 'Ship' }}" loading="lazy" class="h-36 w-full rounded-2xl object-cover">@endforeach
      </div>
    @endif
    @if($cruiseFacts->isNotEmpty())
      <dl class="mt-5 divide-y divide-ink-100 overflow-hidden rounded-3xl text-sm ring-1 ring-ink-100">
        @foreach($cruiseFacts as $label => $value)
          <div class="grid gap-1 bg-white p-4 sm:grid-cols-[180px_1fr]"><dt class="text-ink-500">{{ $label }}</dt><dd class="font-semibold text-ink-900">{{ $value }}</dd></div>
        @endforeach
      </dl>
    @endif
    @if($cruise->ports)
      <div class="mt-5 rounded-3xl bg-white p-5 ring-1 ring-ink-100">
        <h3 class="font-display font-bold text-ink-900">Ports of call</h3>
        <ol class="mt-3 space-y-2 text-sm text-ink-600">
          @foreach($cruise->ports as $i => $port)<li><b class="text-ink-900">{{ $i + 1 }}. {{ $port['port'] ?? '' }}</b>@if(filled($port['country'] ?? null)), {{ $port['country'] }}@endif</li>@endforeach
        </ol>
      </div>
    @endif
    @if($cruise->amenities || $cruise->dining)
      <div class="mt-5 grid gap-4 md:grid-cols-2">
        @if($cruise->amenities)<div class="rounded-3xl bg-white p-5 ring-1 ring-ink-100"><h3 class="font-display font-bold text-ink-900">On board</h3><p class="mt-2 text-sm leading-6 text-ink-600">{!! nl2br(e($cruise->amenities)) !!}</p></div>@endif
        @if($cruise->dining)<div class="rounded-3xl bg-white p-5 ring-1 ring-ink-100"><h3 class="font-display font-bold text-ink-900">Dining</h3><p class="mt-2 text-sm leading-6 text-ink-600">{!! nl2br(e($cruise->dining)) !!}</p></div>@endif
      </div>
    @endif
    @if($cruise->itinerary)
      <div class="mt-5 divide-y divide-ink-100 overflow-hidden rounded-3xl ring-1 ring-ink-100">
        @foreach($cruise->itinerary as $i => $day)
          <div class="bg-white p-4">
            <p class="font-semibold text-ink-900">Day {{ $i + 1 }} · {{ ($day['title'] ?? '') ?: (!empty($day['at_sea']) ? 'At sea' : '') }}@if(!empty($day['at_sea']) && filled($day['title'] ?? null)) <span class="text-sm font-medium text-ink-500">(at sea)</span>@endif</p>
            @if(filled($day['description'] ?? null))<p class="mt-1 text-sm leading-6 text-ink-600">{!! nl2br(e($day['description'])) !!}</p>@endif
          </div>
        @endforeach
      </div>
    @endif
  </div>
@endif

@if($hotels || $flights)
  <div>
    <h2 class="font-display text-2xl font-bold text-ink-900">{{ $hotels && $flights ? 'Hotels & flights' : ($hotels ? 'Hotels' : 'Flights') }}</h2>
    @if($hotels)
      <div class="mt-5 grid gap-4 md:grid-cols-2">
        @foreach($hotels as $hotel)
          <div class="rounded-3xl bg-white p-5 ring-1 ring-ink-100">
            <p class="text-xs font-semibold uppercase tracking-wide text-ink-500">{{ $hotel['city'] ?? '' }}</p>
            <h3 class="mt-1 font-display font-bold text-ink-900">{{ $hotel['name'] ?? '' }}</h3>
            @if(!empty($hotel['stars']))<p class="mt-1 text-sm text-amber-400" aria-label="{{ $hotel['stars'] }} stars">{{ str_repeat('★', (int) $hotel['stars']) }}</p>@endif
            @if(filled($hotel['address'] ?? null))<p class="mt-2 text-sm text-ink-600">{{ $hotel['address'] }}</p>@endif
          </div>
        @endforeach
      </div>
    @endif
    @if($flights)
      <div class="mt-5 divide-y divide-ink-100 overflow-hidden rounded-3xl ring-1 ring-ink-100">
        @foreach($flights as $flight)
          <div class="bg-white p-4 text-sm">
            <p class="font-semibold text-ink-900">{{ collect([$flight['airline'] ?? null, $flight['number'] ?? null])->filter()->implode(' ') ?: 'Flight' }}@if(filled($flight['from'] ?? null) || filled($flight['to'] ?? null)) · {{ $flight['from'] ?? '' }} → {{ $flight['to'] ?? '' }}@endif</p>
            @php $times = collect([($d = $when($flight['departs_at'] ?? null)) ? 'Departs '.$d : null, ($a = $when($flight['arrives_at'] ?? null)) ? 'arrives '.$a : null])->filter(); @endphp
            @if($times->isNotEmpty())<p class="mt-1 text-ink-600">{{ $times->implode(' · ') }}</p>@endif
            @if(filled($flight['notes'] ?? null))<p class="mt-1 text-ink-500">{{ $flight['notes'] }}</p>@endif
          </div>
        @endforeach
      </div>
    @endif
  </div>
@endif
