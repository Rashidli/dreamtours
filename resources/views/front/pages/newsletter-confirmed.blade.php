{{-- The button of the newsletter confirmation email lands here (double opt-in). --}}
<!doctype html>
<html lang="en" class="scroll-smooth">
  <head>
    @include('front.partials.head_assets')
    <title>Newsletter | {{ $siteSettings->get('site_name', 'DreamTour') }}</title>
    <meta name="robots" content="noindex">
    @include('front.partials.data')
  </head>
  <body class="min-h-screen bg-white text-ink-800 antialiased">
    @include('front.partials.header')
    <main id="main">
      <section class="bg-ink-900 text-white">
        <div class="container-page py-16 lg:py-20"><div class="max-w-2xl">
          <p class="text-xs font-semibold uppercase text-brand-400">Newsletter</p>
          @if($confirmed)
            <h1 class="mt-2 font-display text-4xl font-extrabold tracking-tight text-white sm:text-5xl">You are subscribed.</h1>
            <p class="mt-4 text-lg leading-8 text-ink-200">Thank you for confirming. We will email you new trips and offers — you can unsubscribe any time from the link in every email.</p>
          @else
            <h1 class="mt-2 font-display text-4xl font-extrabold tracking-tight text-white sm:text-5xl">This link is no longer valid.</h1>
            <p class="mt-4 text-lg leading-8 text-ink-200">You unsubscribed after this email was sent. To hear from us again, sign up once more with the form on our home page.</p>
          @endif
          <p class="mt-8"><a class="btn btn-primary btn-lg" href="{{ route('front.home') }}">See our trips</a></p>
        </div></div>
      </section>
    </main>
    @include('front.partials.footer')
  </body>
</html>
