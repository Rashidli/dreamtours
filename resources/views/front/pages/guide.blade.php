{{-- A published guest guide (destination guide library). --}}
<!doctype html>
<html lang="en" class="scroll-smooth">
  <head>
    @include('front.partials.head_assets')
    <title>{{ $guide->title }} | {{ $siteSettings->get('site_name', 'DreamTour') }}</title>
    @if($guide->summary)<meta name="description" content="{{ $guide->summary }}" />@endif
    @include('front.partials.data')
  </head>
  <body class="min-h-screen bg-white text-ink-800 antialiased">
    <a href="#main" class="skip-link">Skip to content</a>
    @include('front.partials.header')
    <main id="main">
      <section class="bg-ink-900 text-white">
        <div class="container-page py-12 lg:py-16">
          <nav aria-label="Breadcrumb" class="text-sm text-ink-300"><a href="/" class="hover:text-white">Home</a> <span aria-hidden="true">/</span> <span class="text-white">Travel guide</span></nav>
          <h1 class="mt-3 font-display text-4xl font-extrabold text-white sm:text-5xl">{{ $guide->title }}</h1>
          @if($guide->summary)<p class="mt-4 max-w-3xl text-lg leading-8 text-ink-200">{{ $guide->summary }}</p>@endif
        </div>
      </section>
      <section class="py-12 lg:py-16">
        <div class="container-page">
          <article class="rich-text mx-auto max-w-3xl">{!! $guide->body ?: '<p>This guide is being prepared.</p>' !!}</article>
          @if($guide->files->isNotEmpty())
            <div class="mx-auto mt-10 max-w-3xl">
              <h2 class="font-display text-2xl font-extrabold text-ink-900">Downloads</h2>
              <ul class="mt-4 grid gap-3">
                @foreach($guide->files as $file)<li><a class="font-semibold text-brand-600" href="{{ route('guides.file', $file) }}" target="_blank" rel="noopener">{{ $file->original_name }}</a> <span class="text-sm text-ink-500">{{ $file->sizeLabel() }}</span></li>@endforeach
              </ul>
            </div>
          @endif
        </div>
      </section>
    </main>
    @include('front.partials.footer')
  </body>
</html>
