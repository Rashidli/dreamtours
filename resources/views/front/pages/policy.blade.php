{{-- Policy pages (Privacy, Terms, Refund & Cancellation, Waiver). SEO title from Pages & SEO; text from Legal documents. --}}
<!doctype html>
<html lang="en" class="scroll-smooth">
  <head>
    @include('front.partials.head_assets')
    <title>{{ $cmsPage->meta_title ?: ($cmsPage->title.' | '.$siteSettings->get('site_name', 'DreamTour')) }}</title>
    @if($cmsPage->meta_description)<meta name="description" content="{{ $cmsPage->meta_description }}" />@endif
    @include('front.partials.data')
  </head>
  <body class="min-h-screen bg-white text-ink-800 antialiased">
    <a href="#main" class="skip-link">Skip to content</a>
    @include('front.partials.header')

    <main id="main">
      <section class="bg-ink-900 text-white">
        <div class="container-page py-12 lg:py-16">
          <nav aria-label="Breadcrumb" class="text-sm text-ink-300">
            <a href="/" class="hover:text-white">Home</a> <span aria-hidden="true">/</span> <span class="text-white">{{ $cmsPage->title }}</span>
          </nav>
          <h1 class="mt-3 font-display text-4xl font-extrabold text-white sm:text-5xl">{{ $legalDocument->heading ?: $legalDocument->title }}</h1>
        </div>
      </section>

      <section class="py-12 lg:py-16">
        <div class="container-page">
          {{-- Rich text from the admin editor, so it renders as markup rather than escaped HTML. --}}
          <article class="rich-text mx-auto max-w-3xl">{!! $legalDocument->body ?: '<p>This page is being prepared.</p>' !!}</article>
          @if($legalDocument->slug === 'privacy-policy')
            <div class="mx-auto mt-10 max-w-3xl rounded-2xl border border-ink-200 p-6">
              <h2 class="font-display text-2xl font-bold text-ink-900">Your personal data</h2>
              <p class="mt-2 text-ink-600">You can ask for a copy of the information we hold about you, ask us to correct it, or ask us to delete it.</p>
              <a class="btn btn-primary mt-4" href="{{ route('front.privacy-request') }}">Make a request</a>
            </div>
          @endif
          <p class="mx-auto mt-10 max-w-3xl text-sm text-ink-500">Last updated {{ ($legalDocument->currentVersion?->created_at ?? $legalDocument->updated_at)->format('F j, Y') }}</p>
        </div>
      </section>
    </main>

    @include('front.partials.footer')
  </body>
</html>
