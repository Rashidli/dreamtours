{{-- Personal-data requests (CRM §24): a copy, a correction or deletion. Staff answer within 30 days. --}}
<!doctype html>
<html lang="en" class="scroll-smooth">
  <head>
    @include('front.partials.head_assets')
    <title>Your personal data | {{ $siteSettings->get('site_name', 'DreamTour') }}</title>
    <meta name="robots" content="noindex">
    @include('front.partials.data')
  </head>
  <body class="min-h-screen bg-white text-ink-800 antialiased">
    @include('front.partials.header')
    <main id="main">
      <section class="bg-ink-900 text-white">
        <div class="container-page py-16 lg:py-20"><div class="max-w-2xl">
          <p class="text-xs font-semibold uppercase text-brand-400">Privacy</p>
          <h1 class="mt-2 font-display text-4xl font-extrabold tracking-tight text-white sm:text-5xl">Your personal data</h1>
          <p class="mt-4 text-lg leading-8 text-ink-200">Ask for a copy of the information we hold about you, ask us to correct it, or ask us to delete it. We confirm it is really you first, then answer within 30 days.</p>
        </div></div>
      </section>
      <section class="container-page py-12">
        <div class="max-w-2xl">
          @if($sent)
            <div class="rounded-2xl border border-ink-200 bg-white p-6" role="status">
              <h2 class="font-display text-2xl font-bold text-ink-900">Request received</h2>
              <p class="mt-2 text-ink-600">Your reference is <b>{{ $sent }}</b>. We will contact you to confirm your identity, and answer within 30 days.</p>
            </div>
          @else
          <form method="post" action="{{ route('front.privacy-request.store') }}" class="grid gap-4" novalidate>@csrf
          @error('form')<p role="alert" class="rounded-xl bg-brand-50 px-4 py-3 text-sm font-semibold text-brand-700">{{ $message }}</p>@enderror
            <div style="position:absolute;left:-9999px" aria-hidden="true"><label for="pr-website">Website</label><input id="pr-website" name="website" tabindex="-1" autocomplete="off"></div>
            <fieldset>
              <legend class="mb-1 block text-sm font-medium text-ink-700">What would you like? <span class="text-brand-600">*</span></legend>
              @foreach(\App\Models\PrivacyRequest::TYPES as $k => $v)
                <label class="flex items-center gap-2 py-1 text-sm"><input type="radio" name="type" value="{{ $k }}" @checked(old('type', 'access') === $k)> {{ $v }}</label>
              @endforeach
              @error('type')<p class="mt-1 text-sm text-brand-700">{{ $message }}</p>@enderror
            </fieldset>
            <div><label for="pr-name" class="mb-1 block text-sm font-medium text-ink-700">Full name <span class="text-brand-600">*</span></label><input id="pr-name" name="name" value="{{ old('name') }}" required maxlength="150" autocomplete="name" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">@error('name')<p class="mt-1 text-sm text-brand-700">{{ $message }}</p>@enderror</div>
            <div><label for="pr-email" class="mb-1 block text-sm font-medium text-ink-700">Email you used with us <span class="text-brand-600">*</span></label><input id="pr-email" type="email" name="email" value="{{ old('email') }}" required maxlength="255" autocomplete="email" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">@error('email')<p class="mt-1 text-sm text-brand-700">{{ $message }}</p>@enderror</div>
            <div><label for="pr-phone" class="mb-1 block text-sm font-medium text-ink-700">Phone</label><input id="pr-phone" type="tel" name="phone" value="{{ old('phone') }}" maxlength="50" autocomplete="tel" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"></div>
            <div><label for="pr-details" class="mb-1 block text-sm font-medium text-ink-700">Details</label><textarea id="pr-details" name="details" rows="4" maxlength="3000" placeholder="For a correction: what should change. Booking reference helps us find you." class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">{{ old('details') }}</textarea>@error('details')<p class="mt-1 text-sm text-brand-700">{{ $message }}</p>@enderror</div>
            <p class="text-sm text-ink-500">Deleting your data does not remove payment records we must keep for tax purposes; your name and contacts are removed from them. Trips still to come must be cancelled or completed first.</p>
            <div><button class="btn btn-primary btn-lg">Send request</button></div>
          </form>
          @endif
        </div>
      </section>
    </main>
    @include('front.partials.footer')
  </body>
</html>
