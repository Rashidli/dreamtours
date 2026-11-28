@extends('admin.two-factor.layout')
@section('title', 'Two-factor code')
@section('content')
  <h1>Enter your code</h1>
  <p class="lead-text">Open your authenticator app and type the 6-digit code for {{ setting('site_name', 'DreamTour') }}.</p>
  <form method="post" action="{{ route('two-factor.verify') }}" novalidate>@csrf
    <div class="mb-4">
      <label class="form-label" for="code">Code</label>
      <input class="form-control code-input @error('code') is-invalid @enderror" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="20" autofocus required>
      @error('code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
      <div class="form-text">Lost your phone? Type one of your recovery codes instead (like abcd-1234).</div>
    </div>
    <button class="btn btn-primary" type="submit">Continue</button>
  </form>
@endsection
