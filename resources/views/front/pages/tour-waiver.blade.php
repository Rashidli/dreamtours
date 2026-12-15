{{-- Full waiver for one tour, linked from the booking form's waiver checkbox (opens in a new tab).
     Central text: Admin › Legal documents › Waiver. Tour text: the tour's own "Waiver text" field. --}}
@php($pageTitle = 'Travel Waiver, Assumption of Risk, Release of Liability and Indemnity Agreement')
<!doctype html>
<html lang="en" class="scroll-smooth">
  <head>
    @include('front.partials.head_assets')
    <title>{{ $pageTitle }} — {{ $tour->name }} | {{ $siteSettings->get('site_name', 'DreamTour') }}</title>
    <meta name="robots" content="noindex, follow" />
    @include('front.partials.data')
  </head>
  <body class="min-h-screen bg-white text-ink-800 antialiased">
    <a href="#main" class="skip-link">Skip to content</a>
    @include('front.partials.header')

    <main id="main">
      <section class="bg-ink-900 text-white">
        <div class="container-page py-12 lg:py-16">
          <nav aria-label="Breadcrumb" class="text-sm text-ink-300">
            <a href="/" class="hover:text-white">Home</a> <span aria-hidden="true">/</span>
            <a href="{{ route('front.tours.show', $tour->slug) }}" class="hover:text-white">{{ $tour->name }}</a> <span aria-hidden="true">/</span>
            <span class="text-white">Waiver</span>
          </nav>
          <h1 class="mt-3 max-w-4xl font-display text-3xl font-extrabold text-white sm:text-4xl">{{ $pageTitle }}</h1>
          <p class="mt-3 text-ink-300">{{ $tour->name }}</p>
        </div>
      </section>

      <section class="py-12 lg:py-16">
        <div class="container-page">
          <div class="mx-auto max-w-3xl space-y-10">
            @if($central)
              <article>
                {{-- Name and heading come from Admin › Legal documents › Waiver. --}}
                <h2 class="font-display text-2xl font-bold text-ink-900">{{ $central->heading ?: $central->title }}</h2>
                <div class="rich-text mt-4">{!! $central->body !!}</div>
              </article>
            @endif
            @if($tour->hasWaiver())
              <article>
                <h2 class="font-display text-2xl font-bold text-ink-900">{{ $tour->waiver_title ?: 'Waiver for this trip' }}</h2>
                <div class="rich-text mt-4">{!! str_contains((string) $tour->waiver, '<') ? $tour->waiver : nl2br(e($tour->waiver)) !!}</div>
              </article>
            @endif
            <p class="border-t border-ink-200 pt-6 text-sm text-ink-500">By ticking the waiver box on the booking form you accept this agreement for yourself and the passengers in your booking.</p>
          </div>
        </div>
      </section>
    </main>

    @include('front.partials.footer')
  </body>
</html>
