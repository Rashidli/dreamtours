{{-- Public-site error page in the website's own look (header, footer, brand buttons).
     Rendered by errors.layout for non-admin URLs inside try/catch: if anything here fails (e.g. the database
     is down), the self-contained page is shown instead. No tour catalogue is loaded (bots hit many 404s).
     $code, $title, $message, $hint, $reference come from errors.layout; the rest from FrontPageController::globals(). --}}
@php
  $frontendData = [];
  $isServer = in_array($code, ['500', '503'], true);
  $phone = $siteSettings->get('phone');
  $links = [
      ['/one-day-tours', 'One-day tours', 'Day trips from the GTA'],
      ['/multi-day-tours', 'Multi-day tours', 'Weekend and longer trips'],
      ['/international-tours', 'International tours', 'Travel further with us'],
  ];
@endphp
<!doctype html>
<html lang="en" class="scroll-smooth">
  <head>
    @include('front.partials.head_assets')
    <title>{{ $title }} | {{ $siteSettings->get('site_name', 'DreamTour') }}</title>
    <meta name="robots" content="noindex">
    @include('front.partials.data')
    <style>
      .err-code { font-family: Poppins, Inter, sans-serif; font-weight: 800; font-size: clamp(64px, 14vw, 120px); line-height: 1; letter-spacing: -.04em; color: transparent; -webkit-text-stroke: 2px rgba(255,255,255,.35); }
      .err-card { display: block; border: 1px solid #e8eaee; border-radius: 16px; padding: 20px; background: #fff; transition: border-color .15s, box-shadow .15s, transform .15s; }
      .err-card:hover { border-color: currentColor; box-shadow: 0 8px 24px rgba(16,24,40,.08); transform: translateY(-2px); }
    </style>
  </head>
  <body class="min-h-screen bg-white text-ink-800 antialiased">
    <a href="#main" class="skip-link">Skip to content</a>
    @include('front.partials.header')

    <main id="main">
      <section class="bg-ink-900 text-white">
        <div class="container-page py-16 lg:py-20">
          <div class="max-w-2xl">
            <div class="err-code" aria-hidden="true">{{ $code }}</div>
            <p class="mt-4 text-xs font-semibold uppercase text-brand-400">Error {{ $code }}</p>
            <h1 class="mt-2 font-display text-4xl font-extrabold tracking-tight text-white sm:text-5xl">{{ $title }}</h1>
            <p class="mt-4 text-lg leading-8 text-ink-200">{{ $message }}</p>
            @if($hint)<p class="mt-2 text-ink-300">{{ $hint }}</p>@endif
            @if($reference)<p class="mt-4 text-sm text-ink-400">Reference: {{ $reference }}</p>@endif
            <div class="mt-8 flex flex-wrap gap-3">
              @if($isServer || $code === '419' || $code === '429')
                <a class="btn btn-primary btn-lg" href="{{ $code === '419' ? url()->previous() : url()->current() }}">{{ $code === '419' ? 'Go back and try again' : 'Try again' }}</a>
                @unless($code === '503')<a class="btn btn-white btn-lg" href="{{ url('/') }}">Go to the home page</a>@endunless
              @else
                <a class="btn btn-primary btn-lg" href="{{ url('/') }}">Go to the home page</a>
                <a class="btn btn-white btn-lg" href="{{ $siteSettings->get('header_book_url') ?: '/contact' }}">Contact us</a>
              @endif
            </div>
          </div>
        </div>
      </section>

      @unless($code === '503')
      <section class="py-16">
        <div class="container-page">
          <h2 class="font-display text-2xl font-extrabold text-ink-900">Looking for a trip?</h2>
          <p class="mt-2 text-ink-600">
            Start from one of our tour collections
            @if($phone)
              or call us at <a class="font-semibold text-brand-600" href="tel:{{ $siteSettings->get('phone_link') ?: $phone }}">{{ $phone }}</a>
            @endif
          </p>
          <div class="mt-8 grid gap-4 sm:grid-cols-3">
            @foreach($links as [$href, $name, $note])
              <a class="err-card text-brand-600" href="{{ $href }}">
                <span class="block font-display text-lg font-semibold text-ink-900">{{ $name }}</span>
                <span class="mt-1 block text-sm text-ink-500">{{ $note }}</span>
                <span class="mt-4 inline-flex items-center gap-2 text-sm font-semibold">Browse <span aria-hidden="true">→</span></span>
              </a>
            @endforeach
          </div>
        </div>
      </section>
      @endunless
    </main>

    @include('front.partials.footer')
  </body>
</html>
