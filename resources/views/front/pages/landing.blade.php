{{-- Campaign landing page (CRM §20). Sections in the order staff set; tour data is live. --}}
@php
  $tz = \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;
  $sent = session('lp_sent');
  $phone = $siteSettings->get('phone');
  $whatsapp = preg_replace('/\D+/', '', (string) $siteSettings->get('whatsapp'));
  $email = $siteSettings->get('email');
  $priceShown = $page->promo_price !== null ? $page->promo_price : $realFrom;
  $currency = $featured?->currency ?? 'CAD';
  $formStarted = \Illuminate\Support\Facades\Crypt::encryptString((string) time());
  $privacyUrl = optional(\App\Models\LegalDocument::publishedByKey()->firstWhere('key', 'privacy'))->url ?? '/privacy-policy';
@endphp
<!doctype html>
<html lang="en" class="scroll-smooth">
  <head>
    @include('front.partials.head_assets')
    <title>{{ $page->seo_title ?: ($page->headline ?: $page->name) }} | {{ $siteSettings->get('site_name', 'DreamTour') }}</title>
    @if($page->seo_description)<meta name="description" content="{{ $page->seo_description }}">@endif
    @if($page->noindex || $preview)<meta name="robots" content="noindex">@endif
    @include('front.partials.data')
    <style>
      .lp-hero { position: relative; color: #fff; background: #0b1020; overflow: hidden; }
      .lp-hero picture, .lp-hero img.lp-bg { position: absolute; inset: 0; width: 100%; height: 100%; }
      .lp-hero img.lp-bg, .lp-hero picture img { object-fit: cover; width: 100%; height: 100%; opacity: .55; }
      .lp-hero-inner { position: relative; padding-top: 72px; padding-bottom: 64px; }
      .lp-price { display: inline-flex; flex-direction: column; background: rgba(255,255,255,.12); border: 1px solid rgba(255,255,255,.25); border-radius: 16px; padding: 12px 18px; margin-top: 20px; }
      .lp-price b { font-size: 32px; line-height: 1.1; }
      .lp-fine { font-size: 12px; opacity: .8; margin-top: 4px; max-width: 360px; }
      .lp-grid { display: grid; gap: 16px; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); }
      .lp-card { border: 1px solid #e8eaee; border-radius: 16px; padding: 18px; background: #fff; }
      .lp-date { display: flex; justify-content: space-between; align-items: center; gap: 12px; border: 1px solid #e8eaee; border-radius: 14px; padding: 14px 16px; }
      .lp-gallery { display: grid; gap: 8px; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); }
      .lp-gallery img { width: 100%; aspect-ratio: 4 / 3; object-fit: cover; border-radius: 12px; }
      .lp-form input, .lp-form select, .lp-form textarea { width: 100%; border: 1px solid #d5d9e0; border-radius: 12px; padding: 10px 12px; font-size: 15px; }
      .lp-form label { display: block; font-weight: 600; font-size: 14px; margin-bottom: 4px; }
      .lp-hp { position: absolute; left: -9999px; width: 1px; height: 1px; overflow: hidden; }
      .lp-preview { background: #fff4e0; color: #7a4b00; text-align: center; padding: 8px; font-size: 14px; }
      .lp-sticky { position: sticky; bottom: 0; z-index: 30; background: #fff; border-top: 1px solid #e8eaee; padding: 10px 16px; display: none; }
      @media (max-width: 767px) { .lp-sticky { display: flex; gap: 8px; padding-right: 84px; } .lp-sticky a { flex: 1; text-align: center; } .lp-hero-inner { padding-top: 48px; padding-bottom: 40px; } }
    </style>
  </head>
  <body class="min-h-screen bg-white text-ink-800 antialiased">
    @if($preview)<div class="lp-preview">Preview — {{ \App\Models\LandingPage::STATUSES[$page->status][0] }}. Visitors {{ $page->status === 'published' ? 'see this at '.$page->url() : 'cannot see this yet' }}.</div>@endif
    @include('front.partials.header')
    <main id="main">
      <section class="lp-hero">
        @if($hero)
          <picture>@if($heroMobile)<source media="(max-width: 767px)" srcset="{{ $heroMobile }}">@endif<img class="lp-bg" src="{{ $hero }}" alt="" fetchpriority="high"></picture>
        @endif
        <div class="container-page lp-hero-inner">
          <div class="max-w-2xl">
            @if($page->campaign_name && $page->kind === 'promo')<p class="text-xs font-semibold uppercase text-brand-400">{{ $page->campaign_name }}</p>@endif
            <h1 class="font-display text-4xl font-extrabold tracking-tight text-white sm:text-5xl">{{ $page->headline ?: ($main?->name ?? $page->name) }}</h1>
            @if($page->subtitle)<p class="mt-4 text-lg leading-8 text-ink-200">{{ $page->subtitle }}</p>@endif
            @if($priceShown !== null)
              <div class="lp-price">
                <span>{{ $page->promo_label ?: 'From' }}</span>
                <b>{{ money($priceShown, $currency) }}</b>
                @if($page->promo_price !== null)<span class="lp-fine">Promotional price for this campaign. The booking form shows the price of the date you choose.</span>@else<span class="lp-fine">per person, before taxes and fees shown at booking</span>@endif
              </div>
            @endif
            <div class="mt-8 flex flex-wrap gap-3">
              @if($main && $featured)<a class="btn btn-primary btn-lg" href="{{ $bookUrl($main, $featured) }}">Book {{ $featured->departs_at->format('M j') }}</a>@endif
              <a class="btn btn-white btn-lg" href="#request">Ask a question</a>
            </div>
          </div>
        </div>
      </section>

      @foreach($sections as $s)
        @php
          $d = $s['data'];
        @endphp
        <section class="py-12 {{ $loop->odd ? 'bg-white' : 'bg-ink-50' }}" @if($s['type'] === 'form') id="request" @endif>
          <div class="container-page">
            @if(!empty($d['heading']))<h2 class="font-display text-2xl font-extrabold text-ink-900 sm:text-3xl">{{ $d['heading'] }}</h2>@endif
            <div class="mt-6">
            @switch($s['type'])
              @case('advantages')
                <div class="lp-grid">@foreach($d['items'] ?? [] as $i)<div class="lp-card"><div class="font-semibold text-ink-900">{{ $i['title'] }}</div>@if($i['text'])<p class="mt-1 text-ink-600">{{ $i['text'] }}</p>@endif</div>@endforeach</div>
                @break
              @case('dates')
                @if($dates->isEmpty())<p class="text-ink-600">New dates are coming soon — leave your details below and we will tell you first.</p>@else
                <div class="grid gap-3">@foreach($dates as $date)
                  <div class="lp-date"><div><div class="font-semibold text-ink-900">{{ $date->departs_at->format('l, F j, Y') }}</div><div class="text-sm text-ink-500">{{ $date->departs_at->format('g:i A') }} · {{ $date->available_seats }} {{ str('seat')->plural($date->available_seats) }} left · {{ money($date->price, $date->currency) }}</div></div>
                    <a class="btn btn-primary" href="{{ $bookUrl($main, $date) }}">Book</a></div>
                @endforeach</div>@endif
                @break
              @case('tours')
                <div class="lp-grid">@foreach($tours as $t)
                  @php
                    $next = $open($t)->first();
                  @endphp
                  <div class="lp-card">@if($img = \App\Support\LandingPages::image($t->main_image))<img src="{{ $img }}" alt="" class="mb-3" style="width:100%;aspect-ratio:4/3;object-fit:cover;border-radius:12px">@endif
                    <div class="font-display text-lg font-semibold text-ink-900">{{ $t->name }}</div>
                    <div class="text-sm text-ink-500">{{ $t->duration_days }} {{ str('day')->plural($t->duration_days) }}@if($next) · next {{ $next->departs_at->format('M j') }} · from {{ money($open($t)->min('price'), $next->currency) }}@else · new dates soon @endif</div>
                    <div class="mt-4 flex flex-wrap gap-2">@if($next)<a class="btn btn-primary btn-sm" href="{{ $bookUrl($t, $next) }}">Book</a>@endif<a class="btn btn-outline btn-sm" href="{{ route('front.tours.show', $t->slug) }}">Details</a></div></div>
                @endforeach</div>
                @break
              @case('itinerary')
                @if($main)<ol class="grid gap-3">@foreach($main->itineraryDays as $day)@foreach($day->items as $item)
                  <li class="lp-card"><span class="font-semibold text-ink-900">@if($item->arrival_time){{ \Illuminate\Support\Carbon::parse($item->arrival_time)->format('g:i A') }} · @endif{{ $item->location_name }}</span>@if($item->description)<p class="mt-1 text-ink-600">{{ \Illuminate\Support\Str::limit(strip_tags($item->description), 240) }}</p>@endif</li>
                @endforeach @endforeach</ol>@endif
                @break
              @case('inclusions')
                @if($main && $main->inclusions->isNotEmpty())<ul class="lp-grid">@foreach($main->inclusions as $inc)<li class="lp-card">✓ {{ $inc->title ?? $inc->name }}</li>@endforeach</ul>@endif
                @break
              @case('gallery')
                <div class="lp-gallery">@foreach($d['images'] ?? [] as $src)@if($u = \App\Support\LandingPages::image($src))<img src="{{ $u }}" alt="" loading="lazy">@endif @endforeach</div>
                @break
              @case('reviews')
                <div class="lp-grid">@foreach($reviews->take($d['limit'] ?? 3) as $r)<figure class="lp-card"><div class="text-brand-500">{{ str_repeat('★', (int) $r->rating) }}</div><blockquote class="mt-2 text-ink-700">“{{ \Illuminate\Support\Str::limit($r->content, 300) }}”</blockquote><figcaption class="mt-3 text-sm font-semibold text-ink-900">{{ $r->name }}</figcaption></figure>@endforeach</div>
                @break
              @case('faq')
                <div class="grid gap-3">@foreach($d['items'] ?? [] as $i)<details class="lp-card"><summary class="font-semibold text-ink-900" style="cursor:pointer">{{ $i['q'] }}</summary><p class="mt-2 text-ink-600" style="white-space:pre-line">{{ $i['a'] }}</p></details>@endforeach</div>
                @break
              @case('text')
                <div class="max-w-3xl text-lg leading-8 text-ink-700" style="white-space:pre-line">{{ $d['body'] ?? '' }}</div>
                @break
              @case('contact')
                <div class="flex flex-wrap gap-3">
                  @if($phone)<a class="btn btn-primary btn-lg" href="tel:{{ $siteSettings->get('phone_link') ?: $phone }}">Call {{ $phone }}</a>@endif
                  @if($whatsapp)<a class="btn btn-outline btn-lg" href="https://wa.me/{{ $whatsapp }}" target="_blank" rel="noopener">WhatsApp</a>@endif
                  @if($email)<a class="btn btn-outline btn-lg" href="mailto:{{ $email }}">{{ $email }}</a>@endif
                </div>
                @break
              @case('form')
                @if($sent)
                  <div class="lp-card max-w-xl" role="status" data-lp-sent><div class="font-display text-xl font-semibold text-ink-900">Thank you — we got your request.</div><p class="mt-2 text-ink-600">We will contact you shortly.@if($phone) If it is urgent, call {{ $phone }}.@endif</p></div>
                @else
                  @if($d['text'] ?? null)<p class="max-w-2xl text-ink-600">{{ $d['text'] }}</p>@endif
                  @if($errors->any())<div class="lp-card mt-4 max-w-xl" role="alert" style="border-color:#f5b4b4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
                  <form method="post" action="{{ route('front.landing.request', $page->slug) }}" class="lp-form mt-6 grid max-w-xl gap-4">@csrf
          @error('form')<p role="alert" class="rounded-xl bg-brand-50 px-4 py-3 text-sm font-semibold text-brand-700 sm:col-span-2">{{ $message }}</p>@enderror
                    <input type="hidden" name="t" value="{{ $formStarted }}">
                    <div class="lp-hp" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>
                    <div class="grid gap-4 sm:grid-cols-2"><div><label for="lp-first">First name</label><input id="lp-first" name="first_name" required maxlength="100" value="{{ old('first_name') }}" autocomplete="given-name"></div><div><label for="lp-last">Last name</label><input id="lp-last" name="last_name" maxlength="100" value="{{ old('last_name') }}" autocomplete="family-name"></div></div>
                    <div class="grid gap-4 sm:grid-cols-2"><div><label for="lp-email">Email</label><input id="lp-email" type="email" name="email" maxlength="255" value="{{ old('email') }}" autocomplete="email"></div><div><label for="lp-phone">Phone / WhatsApp</label><input id="lp-phone" type="tel" name="phone" maxlength="30" value="{{ old('phone') }}" autocomplete="tel"></div></div>
                    @if($page->kind === 'multi' && $tours->count() > 1)<div><label for="lp-tour">Tour</label><select id="lp-tour" name="tour_id"><option value="">Not sure yet</option>@foreach($tours as $t)<option value="{{ $t->id }}" @selected((int) old('tour_id') === $t->id)>{{ $t->name }}</option>@endforeach</select></div>@endif
                    <div class="grid gap-4 sm:grid-cols-2">
                      @if($dates->isNotEmpty())<div><label for="lp-date">Date</label><select id="lp-date" name="tour_departure_id"><option value="">Not sure yet</option>@foreach($dates as $date)<option value="{{ $date->id }}" @selected((int) old('tour_departure_id', $page->tour_departure_id) === $date->id)>{{ $date->departs_at->format('D, M j') }}</option>@endforeach</select></div>@endif
                      <div><label for="lp-guests">Travellers</label><input id="lp-guests" type="number" name="guests" min="1" max="60" value="{{ old('guests', 2) }}"></div>
                    </div>
                    <div><label for="lp-msg">Message <span class="text-ink-500 font-normal">(optional)</span></label><textarea id="lp-msg" name="message" rows="3" maxlength="2000">{{ old('message') }}</textarea></div>
                    <label class="flex gap-2 items-start font-normal"><input type="checkbox" name="accept_privacy" value="1" required style="width:auto;margin-top:4px"> <span>I have read the <a class="text-brand-600 underline" href="{{ $privacyUrl }}" target="_blank" rel="noopener">Privacy Policy</a>.</span></label>
                    <label class="flex gap-2 items-start font-normal"><input type="checkbox" name="marketing_consent" value="1" style="width:auto;margin-top:4px" @checked(old('marketing_consent'))> <span>Send me news about trips and offers (optional — unsubscribe any time).</span></label>
                    <button class="btn btn-primary btn-lg">{{ $d['button'] ?? 'Send request' }}</button>
                  </form>
                @endif
                @break
            @endswitch
            </div>
          </div>
        </section>
      @endforeach
    </main>
    <div class="lp-sticky">@if($main && $featured)<a class="btn btn-primary" href="{{ $bookUrl($main, $featured) }}">Book</a>@endif<a class="btn btn-outline" href="#request">Ask</a>@if($phone)<a class="btn btn-outline" href="tel:{{ $siteSettings->get('phone_link') ?: $phone }}">Call</a>@endif</div>
    @include('front.partials.footer')
    @if($sent && !$preview)
    <script>
      // Conversion: only through tags the visitor allowed in the cookie banner (Google Ads needs "marketing").
      window.addEventListener('load', function () {
        var allowed = window.Alpine && Alpine.store('consent') && Alpine.store('consent').marketing;
        if (!allowed) return;
        @if($page->conversion_send_to) if (window.gtag) gtag('event', 'conversion', { send_to: @json($page->conversion_send_to) }); @endif
        if (window.fbq) fbq('track', 'Lead');
      });
    </script>
    @endif
  </body>
</html>
