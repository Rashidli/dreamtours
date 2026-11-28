@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
@php
  $tz = \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;
  $icons = ['ok' => ['ri-checkbox-circle-fill', 'success', 'OK'], 'warn' => ['ri-alert-fill', 'warning', 'Check'], 'fail' => ['ri-close-circle-fill', 'danger', 'Problem']];
  $fails = collect($checks)->where('state', 'fail')->count();
  $warns = collect($checks)->where('state', 'warn')->count();
@endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="d-flex align-items-baseline gap-2"><h4 class="mb-0">System health</h4><span class="text-muted">{{ $fails ? $fails.' '.str('problem')->plural($fails) : ($warns ? $warns.' to check' : 'Everything is running') }}</span></div>
    <a class="btn btn-light" href="{{ route('system-health.index') }}"><i class="ri-refresh-line me-1"></i>Check again</a>
  </div>
  @include('admin.includes.flash')

  <div class="card tl-card mb-3"><div class="card-body p-0">
    <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table"><tbody>
      @foreach($checks as $c)
        @php([$icon, $color, $word] = $icons[$c['state']])
        <tr><td style="width:44px"><i class="{{ $icon }} text-{{ $color }} fs-4" aria-hidden="true"></i></td>
          <td><span class="fw-semibold">{{ $c['label'] }}</span> <span class="badge bg-{{ $color }}-subtle text-{{ $color }}">{{ $word }}</span><span class="sub">{{ $c['detail'] }}</span></td></tr>
      @endforeach
    </tbody></table></div>
  </div></div>

  <div class="card tl-card"><div class="card-body p-0">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3 border-bottom">
      <h5 class="mb-0"><i class="ri-bug-line me-1"></i>Errors</h5>
      <div class="d-flex gap-2">
        <a class="btn btn-sm {{ $resolved ? 'btn-light' : 'btn-primary' }}" href="{{ route('system-health.index') }}">Open</a>
        <a class="btn btn-sm {{ $resolved ? 'btn-primary' : 'btn-light' }}" href="{{ route('system-health.index', ['show' => 'resolved']) }}">Fixed</a>
      </div>
    </div>
    @if($systemErrors->isEmpty())
      <div class="crm-empty py-5"><i class="ri-checkbox-circle-line"></i>{{ $resolved ? 'Nothing marked as fixed yet.' : 'No open errors.' }}<span class="d-block text-muted mt-1">Each different error appears once here, with how often it happened.</span></div>
    @else
    <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table"><tbody>
      @foreach($systemErrors as $e)
        <tr>
          <td><span class="fw-semibold">{{ class_basename($e->class) }}</span> <span class="text-muted">× {{ $e->count }}</span>
            <span class="sub" style="word-break:break-word">{{ \Illuminate\Support\Str::limit($e->message, 220) }}</span>
            <span class="sub">{{ $e->file }}:{{ $e->line }} · {{ $e->url }}</span></td>
          <td class="text-nowrap">Last {{ \Illuminate\Support\Carbon::parse($e->last_seen_at)->timezone($tz)->format('M j, g:i A') }}<span class="sub">First {{ \Illuminate\Support\Carbon::parse($e->first_seen_at)->timezone($tz)->format('M j, Y') }}</span></td>
          <td class="text-end">@unless($e->resolved_at)<form method="post" action="{{ route('system-health.resolve', $e->id) }}">@csrf<button class="btn btn-sm btn-light">Mark fixed</button></form>@endunless</td>
        </tr>
      @endforeach
    </tbody></table></div>
    @endif
  </div></div>
  <p class="text-muted mt-3">Full details of each error are in the server log (storage/logs/laravel.log). Recovery steps: docs/DISASTER_RECOVERY.md.</p>

</div></div></div>@include('admin.includes.footer')
