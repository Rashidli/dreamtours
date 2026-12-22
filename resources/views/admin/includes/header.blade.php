@php $adminTheme = \App\Http\Controllers\Admin\AppearanceController::current(); @endphp
<!doctype html>
<html lang="en" class="{{ $adminTheme === 'dark' ? 'admin-dark' : '' }}" data-admin-theme="{{ $adminTheme }}">

<head>

    <meta charset="utf-8"/>
    <title>{{ config('app.name') }} - Admin</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta content="Admin Panel" name="description"/>
    <meta content="Santexnik" name="author"/>
    <!-- App favicon -->
    <link rel="shortcut icon" href="assets/images/favicon.ico">

    <!-- jquery.vectormap css -->
    <link href="{{asset('assets/libs/admin-resources/jquery.vectormap/jquery-jvectormap-1.2.2.css')}}" rel="stylesheet"
          type="text/css"/>

    <!-- Bootstrap Css -->
    <!-- Icons Css -->
    <link href="{{asset('assets/css/icons.min.css')}}" rel="stylesheet" type="text/css"/>
    <!-- App Css-->
    <link href="{{asset('assets/css/app.min.css')}}" id="app-style" rel="stylesheet" type="text/css"/>
    @php $darkMedia = ['dark' => 'all', 'system' => '(prefers-color-scheme: dark)'][$adminTheme] ?? 'not all'; @endphp
    {{-- Dark appearance (Appearance switch in the top bar): the template's dark CSS in DreamTour colours, see tools/admin-dark/build.py. --}}
    <link href="{{ asset('assets/css/admin-dark-app.css') }}?v={{ @filemtime(public_path('assets/css/admin-dark-app.css')) }}" id="admin-dark-app" data-dark-media rel="stylesheet" type="text/css" media="{{ $darkMedia }}"/>
    <link href="{{ asset('assets/css/admin-crm.css') }}?v={{ @filemtime(public_path('assets/css/admin-crm.css')) }}" rel="stylesheet" type="text/css"/>
    <link href="{{asset('assets/libs/dropzone/min/dropzone.min.css')}}" id="app-style" rel="stylesheet"
          type="text/css"/>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/dropzone/5.9.3/min/dropzone.min.css">
    <link href="{{asset('assets/css/bootstrap.min.css')}}" id="bootstrap-style" rel="stylesheet" type="text/css"/>
    <link href="{{ asset('assets/css/admin-dark-bootstrap.css') }}?v={{ @filemtime(public_path('assets/css/admin-dark-bootstrap.css')) }}" id="admin-dark-bootstrap" data-dark-media rel="stylesheet" type="text/css" media="{{ $darkMedia }}"/>
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet" />
    <link href="{{asset('assets/css/brand.css')}}?v={{ filemtime(public_path('assets/css/brand.css')) }}" rel="stylesheet" type="text/css"/>
    {{-- shadcn-style UI layer: loaded last so it wins over the theme, Bootstrap and select2. --}}
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="{{ asset('assets/css/admin-ui.css') }}?v={{ @filemtime(public_path('assets/css/admin-ui.css')) }}" rel="stylesheet" type="text/css"/>
    <link href="{{ asset('assets/css/admin-dark.css') }}?v={{ @filemtime(public_path('assets/css/admin-dark.css')) }}" rel="stylesheet" type="text/css"/>
    <script>
    /* Admin appearance: light, dark or system. Applied before the page paints, switchable from the top bar. */
    (function () {
      var root = document.documentElement, mq = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
      function apply(theme) {
        var dark = theme === 'dark' || (theme === 'system' && mq && mq.matches);
        root.classList.toggle('admin-dark', dark);
        root.setAttribute('data-admin-theme', theme);
        document.querySelectorAll('link[data-dark-media]').forEach(function (l) { l.media = dark ? 'all' : 'not all'; });
        document.dispatchEvent(new CustomEvent('admin-theme', { detail: { theme: theme, dark: dark } }));
      }
      apply(root.getAttribute('data-admin-theme') || 'light');
      if (mq && mq.addEventListener) mq.addEventListener('change', function () { if (root.getAttribute('data-admin-theme') === 'system') apply('system'); });
      window.adminTheme = {
        get: function () { return root.getAttribute('data-admin-theme') || 'light'; },
        isDark: function () { return root.classList.contains('admin-dark'); },
        set: function (theme) {
          apply(theme);
          var token = document.querySelector('meta[name="csrf-token"]');
          return fetch(@json(route('admin.appearance')), { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token ? token.content : '' }, body: JSON.stringify({ theme: theme }) });
        },
        toggle: function () { return this.set(this.isDark() ? 'light' : 'dark'); }
      };
    })();
    </script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <meta name="csrf-token" content="{{ csrf_token() }}">
</head>

<body data-topbar="dark">

<!-- Begin page -->
<div id="layout-wrapper">

    <header id="page-topbar">
        <div class="navbar-header">
            <div class="d-flex">
                <!-- LOGO -->
                <div class="navbar-brand-box">
                                        @php
                      $adminMark = setting_image('favicon');
                      $adminName = setting('site_name', config('app.name'));
                    @endphp
                    {{-- Light top bar: the company icon (Settings → Favicon) and its name. --}}
                    <a href="{{route('home')}}" class="logo admin-logo" aria-label="{{ $adminName }} — dashboard">
                        @if(is_file(public_path('assets/images/brand/dreamtour-logo-light.png')))
                        {{-- The DreamTour logo for dark backgrounds (dashboard design, Dec 2026). --}}
                        <img src="{{ asset('assets/images/brand/dreamtour-logo-light.png') }}" alt="{{ $adminName }}" class="admin-logo-full">
                        @else
                        @if($adminMark)<img src="{{ $adminMark }}" alt="" class="admin-logo-mark">@else<span class="admin-logo-mark admin-logo-initial" aria-hidden="true">{{ mb_strtoupper(mb_substr($adminName, 0, 1)) }}</span>@endif
                        <span class="admin-logo-text">{{ $adminName }}</span>
                        @endif
                    </a>
                </div>

                <button type="button" class="btn btn-sm px-3 font-size-24 header-item waves-effect"
                        id="vertical-menu-btn">
                    <i class="ri-menu-2-line align-middle"></i>
                </button>

                <!-- App Search-->
                <form class="app-search admin-search d-none d-lg-block" method="get" action="{{ route('admin.search') }}" role="search">
                    <div class="position-relative">
                        <input type="search" name="q" value="{{ request()->routeIs('admin.search') ? request('q') : '' }}" class="form-control" placeholder="Search tours, customers, bookings, leads…" aria-label="Search the admin">
                        <span class="ri-search-line"></span>
                    </div>
                </form>
            </div>

            <div class="d-flex">

                <div class="dropdown d-inline-block d-lg-none ms-2">
                    <button type="button" class="btn header-item noti-icon waves-effect"
                            id="page-header-search-dropdown"
                            data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="ri-search-line"></i>
                    </button>
                    <div class="dropdown-menu dropdown-menu-lg dropdown-menu-end p-0"
                         aria-labelledby="page-header-search-dropdown">

                        <form class="p-3" method="get" action="{{ route('admin.search') }}" role="search">
                            <div class="mb-3 m-0">
                                <div class="input-group">
                                    <input type="search" name="q" class="form-control" placeholder="Search…" aria-label="Search the admin">
                                    <div class="input-group-append">
                                        <button class="btn btn-primary" type="submit"><i class="ri-search-line"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                @auth
                {{-- Staff alerts (CRM §15): only the count is rendered here; the list loads when the bell is opened. --}}
                @php
                  \App\Support\Alerts::sweepIfDue();
                  $alertCount = \App\Models\StaffAlert::visibleTo(auth()->user())->open()->count();
                @endphp
                <div class="dropdown d-inline-block">
                    <button type="button" class="btn header-item noti-icon admin-theme-toggle" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false" aria-label="Appearance" title="Appearance: light or dark">
                        <i class="ri-moon-line"></i><i class="ri-sun-line"></i>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end admin-theme-menu">
                        <h6 class="dropdown-header">Appearance</h6>
                        @foreach (['light' => ['ri-sun-line', 'Light'], 'dark' => ['ri-moon-line', 'Dark'], 'system' => ['ri-computer-line', 'Same as this device']] as $key => [$icon, $label])
                        <button type="button" class="dropdown-item d-flex align-items-center gap-2" data-admin-theme-choice="{{ $key }}" onclick="window.adminTheme.set('{{ $key }}')"><i class="{{ $icon }}"></i> {{ $label }} <i class="ri-check-line ms-auto admin-theme-check"></i></button>
                        @endforeach
                    </div>
                </div>
                <div class="dropdown d-inline-block" id="alerts-bell">
                    <button type="button" class="btn header-item noti-icon waves-effect" id="page-header-alerts" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false" aria-label="Alerts ({{ $alertCount }} open)">
                        <i class="ri-notification-3-line"></i>
                        @if($alertCount)<span class="noti-dot" style="width:auto;height:auto;min-width:18px;padding:0 5px;border-radius:9px;top:14px;right:4px;font-size:11px;line-height:18px;color:#fff;background:#f32f53;text-align:center">{{ $alertCount > 99 ? '99+' : $alertCount }}</span>@endif
                    </button>
                    <div class="dropdown-menu dropdown-menu-lg dropdown-menu-end p-0" aria-labelledby="page-header-alerts" style="min-width:340px" data-src="{{ route('alerts.dropdown') }}">
                        <div class="p-3 d-flex justify-content-between align-items-center border-bottom"><h6 class="m-0">Alerts</h6><a href="{{ route('alerts.index') }}">See all</a></div>
                        <div data-alerts-list><div class="p-4 text-center text-muted">Loading…</div></div>
                    </div>
                </div>
                <script>
                document.addEventListener('DOMContentLoaded', () => {
                  const bell = document.getElementById('alerts-bell');
                  if (!bell) return;
                  bell.addEventListener('show.bs.dropdown', () => {
                    const menu = bell.querySelector('[data-src]');
                    fetch(menu.dataset.src, { headers: { 'Accept': 'text/html' } }).then(r => r.ok ? r.text() : Promise.reject())
                      .then(html => { bell.querySelector('[data-alerts-list]').innerHTML = html; })
                      .catch(() => { bell.querySelector('[data-alerts-list]').innerHTML = '<div class="p-4 text-center text-muted">Could not load alerts.</div>'; });
                  });
                });
                </script>
                @endauth


                <div class="dropdown d-inline-block user-dropdown">
                    @php
                      $adminUser = Auth::user();
                      $adminInitials = collect(preg_split('/\s+/', trim((string) $adminUser->name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
                    @endphp
                    <button type="button" class="btn header-item waves-effect admin-user-btn" id="page-header-user-dropdown"
                            data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false" aria-label="Account menu">
                        <span class="admin-avatar" aria-hidden="true">{{ $adminInitials ?: '?' }}</span>
                        <span class="d-none d-xl-inline-block admin-user-name">{{ $adminUser->name }}</span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end admin-user-menu">
                        <div class="px-3 py-2">
                            <div class="fw-semibold text-body">{{ $adminUser->name }}</div>
                            <div class="text-muted small text-truncate">{{ $adminUser->email }}</div>
                            @if($adminUser->getRoleNames()->isNotEmpty())<div class="mt-1"><span class="badge bg-secondary">{{ $adminUser->getRoleNames()->implode(', ') }}</span></div>@endif
                        </div>
                        <div class="dropdown-divider"></div>
                        <a class="dropdown-item" href="{{ url('/') }}" target="_blank" rel="noopener"><i class="ri-external-link-line align-middle me-1"></i> View website</a>
                        <a class="dropdown-item" href="{{ route('security.manage') }}"><i class="ri-shield-keyhole-line align-middle me-1"></i> Sign-in security</a>
                        <a class="dropdown-item text-danger" href="{{route('logout')}}"><i class="ri-logout-box-r-line align-middle me-1"></i> Log out</a>
                    </div>
                </div>

            </div>
        </div>
    </header>

    <!-- ========== Left Sidebar Start ========== -->
    <div class="vertical-menu">

        <div data-simplebar class="h-100">

            <!--- Sidemenu -->
            <div id="sidebar-menu">
                @include('admin.includes.menu_search')
                <!-- Left Menu Start -->
                @include('admin.includes.menu')
            </div>
            <!-- Sidebar -->
        </div>
    </div>
    <!-- Left Sidebar End -->
