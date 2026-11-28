{{-- Unsubscribe from promotions (CASL). The signed link is the only key; no login needed. --}}
<!doctype html>
<html lang="en" class="scroll-smooth">
  <head>
    @include('front.partials.head_assets')
    <title>Email preferences | {{ $siteSettings->get('site_name', 'DreamTour') }}</title>
    <meta name="robots" content="noindex">
    @include('front.partials.data')
  </head>
  <body class="min-h-screen bg-white text-ink-800 antialiased">
    @include('front.partials.header')
    <main id="main">
      <section class="bg-ink-900 text-white">
        <div class="container-page py-16 lg:py-20"><div class="max-w-2xl">
          <p class="text-xs font-semibold uppercase text-brand-400">Email preferences</p>
          @if($done)
            <h1 class="mt-2 font-display text-4xl font-extrabold tracking-tight text-white sm:text-5xl">You are unsubscribed.</h1>
            <p class="mt-4 text-lg leading-8 text-ink-200">We will not send you offers or newsletters any more. You will still get messages about trips you book, such as confirmations and pickup times.</p>
          @else
            <h1 class="mt-2 font-display text-4xl font-extrabold tracking-tight text-white sm:text-5xl">Stop promotional emails?</h1>
            <p class="mt-4 text-lg leading-8 text-ink-200">{{ $customer->first_name }}, you will no longer get offers, newsletters or upcoming-tour news from {{ $siteSettings->get('site_name', 'DreamTour') }}. Messages about your bookings still arrive.</p>
            <form method="post" action="{{ request()->fullUrl() }}" class="mt-8 flex flex-wrap gap-3">
              <button class="btn btn-primary btn-lg">Unsubscribe</button>
              <button class="btn btn-white btn-lg" name="all" value="1">Unsubscribe from email, SMS and WhatsApp</button>
            </form>
          @endif
        </div></div>
      </section>
    </main>
    @include('front.partials.footer')
  </body>
</html>
