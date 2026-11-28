@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-team.css') }}?v={{ @filemtime(public_path('assets/css/admin-team.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center gap-2">
    <a href="{{ route('users.index') }}" class="tm-back" title="Back to users" aria-label="Back to users"><i class="ri-arrow-left-line"></i></a>
    <div class="tm-title"><h4>{{ $user->name }}</h4><span class="text-muted">Edit user</span></div>
  </div>

  @include('admin.includes.flash')

  @include('admin.users._form', ['action' => route('users.update', $user->id), 'user' => $user])

  {{-- Two-factor sign-in (CRM §24): status, and a reset for a lost phone (superadmin only). --}}
  <div class="card tl-card mt-3"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div><div class="fw-semibold"><i class="ri-shield-keyhole-line me-1"></i>Two-factor sign-in</div>
      <div class="text-muted">@if(\App\Support\TwoFactor::enabled($user))On since {{ $user->two_factor_confirmed_at->timezone(\App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE)->format('M j, Y') }} · {{ \App\Support\TwoFactor::recoveryLeft($user) }} recovery codes left @elseif(\App\Support\TwoFactor::required($user))Required for their role — they set it up at their next sign-in @else Off @endif</div></div>
    @if(auth()->user()->hasRole('superadmin') && auth()->id() !== $user->id && \App\Support\TwoFactor::enabled($user))
      <form method="post" action="{{ route('security.reset', $user) }}" data-confirm="Reset two-factor for {{ $user->name }}? Use this when they lost their phone; they set it up again at their next sign-in." data-confirm-button="Reset">@csrf<button class="btn btn-outline-danger">Reset two-factor</button></form>
    @endif
  </div></div>

</div></div></div>
@include('admin.includes.footer')
