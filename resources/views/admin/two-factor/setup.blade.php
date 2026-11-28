@extends('admin.two-factor.layout')
@section('title', 'Set up two-factor sign-in')
@section('content')
  <h1>Protect your account</h1>
  <p class="lead-text">{{ $required ? 'Your role can see money and customer data, so a second step is required.' : 'Add a second step to your sign-in.' }} You need an authenticator app — Google Authenticator, Microsoft Authenticator or Authy.</p>
  <ol class="ps-3 mb-3">
    <li class="mb-2">In the app, add an account and scan this code:</li>
  </ol>
  <div class="d-flex justify-content-center mb-2"><div id="qr" aria-label="QR code for your authenticator app" role="img" style="padding:12px;background:#fff;border:1px solid #ebebeb;border-radius:12px"></div></div>
  <details class="mb-3"><summary class="text-muted" style="cursor:pointer">Can't scan? Type this key</summary><code class="d-block mt-2" style="word-break:break-all;font-size:15px">{{ trim(chunk_split($secret, 4, ' ')) }}</code></details>
  <form method="post" action="{{ route('two-factor.confirm') }}" novalidate>@csrf
    <div class="mb-4">
      <label class="form-label" for="code">2. Type the 6-digit code the app shows</label>
      <input class="form-control code-input @error('code') is-invalid @enderror" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required>
      @error('code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
    </div>
    <button class="btn btn-primary" type="submit">Turn on two-factor</button>
  </form>
@endsection
@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js" integrity="sha512-CNgIRecGo7nphbeZ04Sc13ka07paqdeTu0WR1IM4kNcpmBAUSHSQX0FslNhTDadL4O5SAGapGt4FodqL8My0mA==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script>if (window.QRCode) new QRCode(document.getElementById('qr'), { text: @json($uri), width: 200, height: 200, correctLevel: QRCode.CorrectLevel.M });</script>
@endpush
