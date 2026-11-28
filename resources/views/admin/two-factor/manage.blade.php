@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box"><h4 class="mb-0">Sign-in security</h4></div>
  @include('admin.includes.flash')

  <div class="row g-3">
    <div class="col-xl-6">
      <div class="card tl-card"><div class="card-body">
        <div class="tf-head"><div class="tf-icon"><i class="ri-shield-keyhole-line"></i></div><div><h5>Two-factor sign-in</h5><p>{{ $enabled ? 'On — you enter a code from your authenticator app after your password.' : ($required ? 'Off — your role requires it. Turn it on now; you will be asked at your next sign-in anyway.' : 'Off. Turn it on for a safer sign-in.') }}</p></div></div>
        @if($codes)
          <div class="ui-banner ui-banner-warning" role="status"><i class="ri-alert-fill ui-banner-icon" aria-hidden="true"></i><div class="ui-banner-body"><b>Save these recovery codes now.</b> Each works once if you lose your phone. They will not be shown again.
            <div class="d-grid gap-1 mt-2" style="grid-template-columns:repeat(2, minmax(0, 1fr));font-family:monospace;font-size:16px">@foreach($codes as $c)<span>{{ $c }}</span>@endforeach</div></div></div>
        @endif
        @if($enabled)
          <p class="mb-2">Recovery codes left: <b>{{ $left }}</b></p>
          <div class="d-flex flex-wrap gap-2">
            <form method="post" action="{{ route('security.codes') }}" data-confirm="Make new recovery codes? The old ones stop working." data-confirm-button="New codes">@csrf<button class="btn btn-light">New recovery codes</button></form>
            <a class="btn btn-light" href="{{ route('two-factor.setup') }}" data-confirm="Move to a new phone? You scan a new code; the old phone stops working once you confirm." data-confirm-button="Continue">Move to a new phone</a>
            @unless($required)<form method="post" action="{{ route('security.disable') }}" data-confirm="Turn off two-factor sign-in?" data-confirm-button="Turn off">@csrf<button class="btn btn-outline-danger">Turn off</button></form>@endunless
          </div>
          @if($required)<p class="text-muted mt-2 mb-0">Your role requires two-factor, so it cannot be turned off.</p>@endif
        @else
          <a class="btn btn-primary" href="{{ route('two-factor.setup') }}">Turn on</a>
        @endif
      </div></div>
    </div>
    @role('superadmin')
    <div class="col-xl-6">
      <div class="card tl-card"><div class="card-body">
        <div class="tf-head"><div class="tf-icon"><i class="ri-team-line"></i></div><div><h5>Who must use it</h5><p>People with these roles set it up at their next sign-in.</p></div></div>
        <form method="post" action="{{ route('security.roles') }}">@csrf
          @foreach($allRoles as $r)<div class="form-check"><input class="form-check-input" type="checkbox" name="roles[]" value="{{ $r }}" id="r-{{ $loop->index }}" @checked(in_array($r, $roles, true)) @disabled($r === 'superadmin')><label class="form-check-label" for="r-{{ $loop->index }}">{{ $r }}</label></div>@endforeach
          <button class="btn btn-primary mt-3">Save</button>
        </form>
        <p class="text-muted mt-3 mb-0">Someone lost their phone? Open them in Users and choose “Reset two-factor”.</p>
      </div></div>
    </div>
    @endrole
  </div>

</div></div></div>@include('admin.includes.footer')
