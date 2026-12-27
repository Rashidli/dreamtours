{{-- "Subscribe to news" (sprint notes 32–33). $page: where it sits, kept in the consent history. --}}
<section id="newsletter" class="bg-ink-50 py-14">
  <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
    <div class="flex flex-col gap-6 rounded-4xl bg-white p-6 ring-1 ring-ink-900/5 sm:p-10 lg:flex-row lg:items-center lg:justify-between">
      <div class="max-w-xl">
        <p class="eyebrow">Newsletter</p>
        <h2 class="mt-2 font-display text-2xl font-extrabold text-ink-900 sm:text-3xl">Get new trips and offers first</h2>
        <p class="mt-2 text-sm text-ink-600">New dates, seasonal trips and member offers — a few emails a month. Unsubscribe any time with one click.</p>
      </div>
      @if(session('newsletter_done'))
        <p class="rounded-2xl bg-brand-50 px-5 py-4 text-sm font-semibold text-brand-700" role="status">Almost done — check your inbox and press the button in our email to confirm. If it is not there, look in Spam.</p>
      @else
        <form method="post" action="{{ route('front.newsletter.store') }}" class="w-full max-w-lg">
          @csrf
          @error('form')<p role="alert" class="rounded-xl bg-brand-50 px-4 py-3 text-sm font-semibold text-brand-700">{{ $message }}</p>@enderror
          <input type="hidden" name="newsletter_page" value="{{ $page ?? 'website' }}">
          <div class="hidden" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
          <div class="flex flex-col gap-3 sm:flex-row">
            <label class="sr-only" for="nl-email-{{ $page ?? 'site' }}">Email address</label>
            <input id="nl-email-{{ $page ?? 'site' }}" type="email" name="newsletter_email" value="{{ old('newsletter_email') }}" required autocomplete="email" placeholder="Your email address"
                   class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
            <button type="submit" class="btn btn-primary whitespace-nowrap">Subscribe</button>
          </div>
          @error('newsletter_email')<p class="mt-2 text-sm text-brand-700">{{ $message }}</p>@enderror
          <p class="mt-2 text-xs text-ink-500">By subscribing you agree to receive marketing emails from {{ $siteSettings->get('site_name', 'DreamTour') }}. See our <a href="/privacy-policy" class="underline">privacy policy</a>.</p>
        </form>
      @endif
    </div>
  </div>
</section>
