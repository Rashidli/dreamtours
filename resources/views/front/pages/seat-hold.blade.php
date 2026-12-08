{{-- A seat hold's private page (sprint note 25): the deadline and the payment screenshot upload. --}}
<!doctype html>
<html lang="en" class="scroll-smooth">
  <head>
    @include('front.partials.head_assets')
    <title>Your held seats | {{ $siteSettings->get('site_name', 'DreamTour') }}</title>
    <meta name="robots" content="noindex">
    @include('front.partials.data')
  </head>
  <body class="min-h-screen bg-white text-ink-800 antialiased">
    @include('front.partials.header')
    <main id="main">
      <section class="bg-ink-900 text-white">
        <div class="container-page py-14"><div class="max-w-2xl">
          <p class="text-xs font-semibold uppercase text-brand-400">Seat hold {{ $hold->reference }}</p>
          <h1 class="mt-2 font-display text-3xl font-extrabold tracking-tight text-white sm:text-4xl">{{ $hold->departure->tour?->name }}</h1>
          <p class="mt-3 text-lg text-ink-200">{{ $hold->departure->departs_at->format('l, F j, Y · g:i A') }}</p>
        </div></div>
      </section>
      <section class="container-page py-12">
        <div class="max-w-2xl grid gap-6">
          <div class="rounded-2xl border border-ink-200 bg-white p-6">
            <p class="text-ink-600">Hello {{ $hold->name }},</p>
            @if($hold->status === 'active')
              <p class="mt-2 text-ink-800">We are holding <b>{{ $hold->seats }} {{ \Illuminate\Support\Str::plural('seat', $hold->seats) }}</b> for you until <b>{{ $hold->expires_at->timezone($tz)->format('l, F j \a\t g:i A') }}</b> (Toronto time).</p>
            @elseif($hold->status === 'booked')
              <p class="mt-2 text-ink-800">These seats are now part of your booking. Thank you!</p>
            @else
              <p class="mt-2 text-ink-800">This hold has ended and the seats were released. Please contact us if you still want to travel.</p>
            @endif
          </div>
          @if($hold->status === 'active')
            @if(session('hold_proof_sent') || $hold->proof_at)
              <div class="rounded-2xl bg-brand-50 p-6 text-brand-700" role="status"><b>Payment screenshot received</b>@if($hold->proof_at) on {{ $hold->proof_at->timezone($tz)->format('M j, g:i A') }}@endif. Your seats stay held while we check it — we will confirm your booking.</div>
            @endif
            @if($siteSettings->get('payment_instructions'))
              <div class="rounded-2xl bg-amber-50 p-5 ring-1 ring-amber-200"><p class="font-semibold text-amber-900">How to pay</p><p class="mt-1 text-sm leading-6 text-amber-900">{!! nl2br(e($siteSettings->get('payment_instructions'))) !!}</p><p class="mt-2 text-sm text-amber-900">Please include the reference <b>{{ $hold->reference }}</b>.</p></div>
            @endif
            <form method="post" action="{{ request()->fullUrl() }}" enctype="multipart/form-data" class="grid gap-3 rounded-2xl border border-ink-200 bg-white p-6">@csrf
              <label for="hold-proof" class="text-sm font-semibold text-ink-800">{{ $hold->proof_at ? 'Send another screenshot' : 'Upload your payment screenshot' }}</label>
              <input id="hold-proof" type="file" name="proof" accept="image/*,.pdf,.heic" required class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm">
              @error('proof')<p class="text-sm text-brand-700">{{ $message }}</p>@enderror
              <button class="btn btn-primary">Send screenshot</button>
              <p class="text-xs text-ink-500">Or simply reply to our email to confirm.</p>
            </form>
          @endif
        </div>
      </section>
    </main>
    @include('front.partials.footer')
  </body>
</html>
