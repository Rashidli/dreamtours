@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="d-flex align-items-baseline gap-2"><h4 class="mb-0">Do not contact</h4><span class="text-muted">Never sent marketing, whatever their opt-in</span></div>
    <a class="btn btn-light" href="{{ route('segments.index') }}"><i class="ri-group-2-line me-1"></i>Segments</a>
  </div>
  @include('admin.includes.validation_errors')

  <div class="row g-3">
    <div class="col-xl-4"><div class="card tl-card"><div class="card-body">
      <h5 class="mb-2">Add</h5>
      <form method="post" action="{{ route('suppressions.store') }}">@csrf
        <label class="form-label" for="sp-values">Emails or phone numbers</label>
        <textarea class="form-control mb-2" id="sp-values" name="values" rows="5" required placeholder="one per line, or separated by commas"></textarea>
        <label class="form-label" for="sp-reason">Reason <span class="text-muted fw-normal">(optional)</span></label>
        <input class="form-control mb-3" id="sp-reason" name="reason" maxlength="255" placeholder="e.g. asked not to be contacted">
        <button class="btn btn-primary w-100">Add to do-not-contact</button>
      </form>
      <p class="text-muted mt-3 mb-0">Booking and trip messages still go to customers; this list only stops promotions.</p>
    </div></div></div>
    <div class="col-xl-8"><div class="card tl-card"><div class="card-body p-0">
      <form class="msg-filters" method="get" action="{{ route('suppressions.index') }}"><input class="form-control" type="search" name="q" value="{{ $q }}" placeholder="Search" aria-label="Search"><button class="btn btn-primary"><i class="ri-search-line"></i></button></form>
      @if($rows->isEmpty())
        <div class="crm-empty py-5"><i class="ri-forbid-line"></i>{{ $q ? 'Not on the list.' : 'Nobody on the list.' }}</div>
      @else
      <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table"><tbody>
        @foreach($rows as $r)<tr><td><span class="fw-semibold">{{ $r->value }}</span><span class="sub">{{ $r->kind === 'email' ? 'Email' : 'Phone' }}{{ $r->reason ? ' · '.$r->reason : '' }} · {{ $r->creator?->name ?? 'unsubscribe' }}, {{ $r->created_at->timezone(\App\Support\TripTime::tz())->format('M j, Y') }}</span></td>
          <td class="text-end"><form method="post" action="{{ route('suppressions.destroy', $r) }}" data-confirm="Remove {{ $r->value }} from do-not-contact? They still get no promotions unless they opt in." data-confirm-button="Remove">@csrf @method('DELETE')<button class="btn btn-light btn-sm">Remove</button></form></td></tr>@endforeach
      </tbody></table></div>
      <div class="p-3">{{ $rows->links() }}</div>
      @endif
    </div></div></div>
  </div>

</div></div></div>@include('admin.includes.footer')
