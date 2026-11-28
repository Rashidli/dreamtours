{{-- A private registration link that cannot be used (expired, used, revoked or unknown) — CRM §18. --}}
@php
  $phone = $siteSettings->get('phone');
  $whatsapp = preg_replace('/\D+/', '', (string) $siteSettings->get('whatsapp'));
@endphp
<!doctype html>
<html lang="en" class="scroll-smooth">
  <head>
    @include('front.partials.head_assets')
    <title>Registration link | {{ $siteSettings->get('site_name', 'DreamTour') }}</title>
    <meta name="robots" content="noindex">
    @include('front.partials.data')
  </head>
  <body class="min-h-screen bg-white text-ink-800 antialiased">
    <a href="#main" class="skip-link">Skip to content</a>
    @include('front.partials.header')
    <main id="main">
      <section class="bg-ink-900 text-white">
        <div class="container-page py-16 lg:py-20">
          <div class="max-w-2xl">
            <p class="text-xs font-semibold uppercase text-brand-400">Registration link</p>
            <h1 class="mt-2 font-display text-4xl font-extrabold tracking-tight text-white sm:text-5xl">{{ $title }}</h1>
            <p class="mt-4 text-lg leading-8 text-white">{{ $message }}</p>
            <p class="mt-2 leading-7 text-ink-300">Private registration links work for a short time only. Ask the person who sent it to you for a new one, or contact us and we will help you book.</p>
            <div class="mt-8 flex flex-wrap gap-3">
              @if($whatsapp)<a class="btn btn-primary btn-lg" href="https://wa.me/{{ $whatsapp }}" target="_blank" rel="noopener">Ask on WhatsApp</a>@endif
              @if($phone)<a class="btn btn-white btn-lg" href="tel:{{ $siteSettings->get('phone_link') ?: $phone }}">Call {{ $phone }}</a>@endif
              <a class="btn btn-white btn-lg" href="{{ url('/') }}">Go to the home page</a>
            </div>
          </div>
        </div>
      </section>
    </main>
    @include('front.partials.footer')
  </body>
</html>
