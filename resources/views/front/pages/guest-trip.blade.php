{{-- The guest's own trip page (CRM §13, Journey D). Signed link; live from the day plan; no staff notes. --}}
@php
  $phone = $siteSettings->get('phone');
  $whatsapp = preg_replace('/\D+/', '', (string) $siteSettings->get('whatsapp'));
  $local = fn ($at) => $at?->copy()->timezone($tz ?? 'America/Toronto');
@endphp
<!doctype html>
<html lang="en" class="scroll-smooth">
  <head>
    @include('front.partials.head_assets')
    <title>{{ $problem ? 'Your trip' : $booking->tour?->name.' — your trip' }} | {{ $siteSettings->get('site_name', 'DreamTour') }}</title>
    <meta name="robots" content="noindex, nofollow">
    @include('front.partials.data')
    <style>
      .gt-card { border: 1px solid #e8eaee; border-radius: 16px; background: #fff; padding: 18px; }
      .gt-row { display: flex; justify-content: space-between; gap: 12px; padding: 10px 0; border-bottom: 1px solid #f1f2f4; }
      .gt-row:last-child { border-bottom: 0; }
      .gt-stop { display: grid; grid-template-columns: 88px 1fr; gap: 12px; padding: 14px 0; border-bottom: 1px solid #f1f2f4; }
      .gt-stop:last-child { border-bottom: 0; }
      .gt-time { font-weight: 700; font-size: 17px; white-space: nowrap; }
      .gt-back { color: #0b62b5; font-weight: 600; font-size: 14px; white-space: nowrap; }
      .gt-updated { display: inline-block; margin-top: 6px; background: #fff4e0; color: #7a4b00; border-radius: 8px; padding: 3px 8px; font-size: 13px; font-weight: 600; }
      .gt-cancelled { opacity: .55; text-decoration: line-through; }
      .gt-note { margin-top: 6px; background: #f6f7f9; border-radius: 10px; padding: 8px 10px; font-size: 14px; }
    </style>
  </head>
  <body class="min-h-screen bg-ink-50 text-ink-800 antialiased">
    @include('front.partials.header')
    <main id="main">
      @if($problem)
        <section class="bg-ink-900 text-white"><div class="container-page py-16"><div class="max-w-2xl">
          <h1 class="font-display text-4xl font-extrabold tracking-tight text-white">Your trip page</h1>
          <p class="mt-4 text-lg leading-8 text-ink-200">{{ $problem }}</p>
          <div class="mt-8 flex flex-wrap gap-3">@if($whatsapp)<a class="btn btn-primary btn-lg" href="https://wa.me/{{ $whatsapp }}" target="_blank" rel="noopener">Ask on WhatsApp</a>@endif @if($phone)<a class="btn btn-white btn-lg" href="tel:{{ $siteSettings->get('phone_link') ?: $phone }}">Call {{ $phone }}</a>@endif</div>
        </div></div></section>
      @else
        <section class="bg-ink-900 text-white"><div class="container-page py-12">
          <p class="text-xs font-semibold uppercase text-brand-400">Your trip · {{ $booking->reference }}</p>
          <h1 class="mt-2 font-display text-4xl font-extrabold tracking-tight text-white sm:text-5xl">{{ $booking->tour?->name }}</h1>
          <p class="mt-3 text-lg text-ink-200">{{ $departure->departs_at->format('l, F j, Y') }} · leaves {{ $departure->departs_at->format('g:i A') }}</p>
          @if($booking->status === 'cancelled')<p class="mt-4 gt-updated">This booking was cancelled.</p>@endif
          @if($today)<p class="mt-3 text-sm text-ink-300">This page updates by itself during the trip.</p>@endif
        </div></section>

        <section class="py-10"><div class="container-page grid gap-6 lg:grid-cols-3">
          <div class="lg:col-span-2 grid gap-6">
            <div class="gt-card">
              <h2 class="font-display text-xl font-extrabold text-ink-900">Your group</h2>
              <div class="mt-2">
                @foreach($passengers as $p)
                  <div class="gt-row"><div><div class="font-semibold text-ink-900">{{ $p['name'] }}</div>
                    @if($p['pickup'])<div class="text-sm text-ink-600">Pickup: {{ $p['pickup']->name }}{{ $p['pickup']->address ? ', '.$p['pickup']->address : '' }}@if($p['pickup']->map_url) · <a class="text-brand-600 underline" href="{{ $p['pickup']->map_url }}" target="_blank" rel="noopener">map</a>@endif</div>@endif</div>
                    <div class="text-right"><div class="text-sm text-ink-500">Seat</div><div class="font-semibold text-ink-900">{{ $p['seat'] ?? '—' }}</div></div></div>
                @endforeach
              </div>
              @unless($seatsPublished)<p class="mt-2 text-sm text-ink-500">Seat numbers appear here once we publish the seating plan, usually a day or two before the trip.</p>@endunless
            </div>

            <div class="gt-card" id="plan">
              <h2 class="font-display text-xl font-extrabold text-ink-900">The day</h2>
              @if($stops->isEmpty())
                <p class="mt-2 text-ink-600">The detailed plan for your date will appear here before the trip.</p>
              @else
                <div class="mt-2">
                  @foreach($stops as $stop)
                    @php
                      $change = $changes[$stop->id] ?? null;
                    @endphp
                    <div class="gt-stop {{ $stop->is_cancelled ? 'gt-cancelled' : '' }}">
                      <div><div class="gt-time">{{ $stop->arrive_at ? $local($stop->arrive_at)->format('g:i A') : '' }}</div>@if($stop->return_at)<div class="gt-back">Bus leaves {{ $local($stop->return_at)->format('g:i A') }}</div>@endif</div>
                      <div>
                        <div class="font-semibold text-ink-900">{{ $stop->name }}@if($stop->is_cancelled) (cancelled)@endif</div>
                        @if($stop->meeting_place)<div class="text-sm text-ink-600">Meet: {{ $stop->meeting_place }}@if($stop->map_url) · <a class="text-brand-600 underline" href="{{ $stop->map_url }}" target="_blank" rel="noopener">map</a>@endif</div>@endif
                        @if($stop->instructions)<div class="gt-note">{{ $stop->instructions }}</div>@endif
                        @if($change && !$stop->is_cancelled)<span class="gt-updated">Updated {{ $local($change->created_at)->format('g:i A') }}: {{ $change->field === 'arrive_at' ? 'arrival' : 'bus leaves' }} was {{ $change->old_value ? $local($change->old_value)->format('g:i A') : '—' }}</span>@endif
                      </div>
                    </div>
                  @endforeach
                </div>
                <p class="mt-3 text-sm text-ink-500">Times can change on the day — your tour leader will also announce them on the bus.</p>
              @endif
            </div>
          </div>

          <div class="grid gap-6" style="align-content:start">
            <div class="gt-card">
              <h2 class="font-display text-xl font-extrabold text-ink-900">Contacts</h2>
              @if($leader)<div class="gt-row"><div><div class="text-sm text-ink-500">Tour leader</div><div class="font-semibold text-ink-900">{{ $leader->name }}</div></div>@if($leader->phone)<a class="btn btn-primary btn-sm" href="tel:{{ preg_replace('/[^\d+]/', '', $leader->phone) }}">Call</a>@endif</div>@endif
              @if($phone)<div class="gt-row"><div><div class="text-sm text-ink-500">Office</div><div class="font-semibold text-ink-900">{{ $phone }}</div></div><a class="btn btn-outline btn-sm" href="tel:{{ $siteSettings->get('phone_link') ?: $phone }}">Call</a></div>@endif
              @if($whatsapp)<div class="gt-row"><div><div class="text-sm text-ink-500">WhatsApp</div></div><a class="btn btn-outline btn-sm" href="https://wa.me/{{ $whatsapp }}" target="_blank" rel="noopener">Message</a></div>@endif
            </div>
            @if(\App\Support\Money::cmp($outstanding, 0) > 0)
              <div class="gt-card"><h2 class="font-display text-xl font-extrabold text-ink-900">Balance</h2><p class="mt-2 text-ink-700"><b>{{ money($outstanding, $booking->currency) }}</b> left to pay{{ $dueDate ? ' by '.$dueDate->format('F j, Y') : '' }}.</p></div>
            @endif
            @if($guides->isNotEmpty())
              <div class="gt-card"><h2 class="font-display text-xl font-extrabold text-ink-900">Travel guides</h2>
                <ul class="mt-2 grid gap-2">@foreach($guides as $g)<li><a class="font-semibold text-brand-600 underline" href="{{ $g->publicUrl() }}" target="_blank" rel="noopener">{{ $g->title }}</a></li>@endforeach</ul></div>
            @endif
          </div>
        </div></section>
        @if($today)<script>setTimeout(function () { location.reload(); }, 300000); // refresh every 5 minutes on the day</script>@endif
      @endif
    </main>
    @include('front.partials.footer')
  </body>
</html>
