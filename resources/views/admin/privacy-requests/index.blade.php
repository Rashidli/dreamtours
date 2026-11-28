@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="d-flex align-items-baseline gap-2"><h4 class="mb-0">Privacy requests</h4><span class="text-muted">Copy, correct or delete personal data — answer within {{ \App\Models\PrivacyRequest::DAYS }} days</span></div>
    <div class="d-flex gap-2">
      <a class="btn btn-light" href="{{ route('front.privacy-request') }}" target="_blank" rel="noopener"><i class="ri-external-link-line me-1"></i>Public form</a>
      <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#pr-new"><i class="ri-add-line me-1"></i>Log a request</button>
    </div>
  </div>
  @include('admin.includes.flash')
  @include('admin.includes.validation_errors')

  @if($overdue)
    <div class="ui-banner ui-banner-critical mb-3" role="alert"><i class="ri-error-warning-fill ui-banner-icon" aria-hidden="true"></i><div class="ui-banner-body"><b>{{ $overdue }} {{ str('request')->plural($overdue) }} past the 30-day deadline.</b> Answer them first.</div></div>
  @endif

  <div class="card tl-card"><div class="card-body p-0">
    <div class="d-flex flex-wrap gap-2 p-3 border-bottom">
      @foreach(['open' => 'Open ('.$open.')', 'closed' => 'Closed', 'all' => 'All'] as $k => $label)
        <a class="btn btn-sm {{ $show === $k ? 'btn-primary' : 'btn-light' }}" href="{{ route('privacy-requests.index', ['show' => $k]) }}">{{ $label }}</a>
      @endforeach
    </div>
    @if($requests->isEmpty())
      <div class="crm-empty py-5"><i class="ri-shield-user-line"></i>{{ $show === 'open' ? 'No open requests.' : 'No requests yet.' }}<span class="d-block text-muted mt-1">Requests from the website form appear here, and you get an alert.</span></div>
    @else
    <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table"><tbody>
      @foreach($requests as $r)
        @php([$stLabel, $stColor] = \App\Models\PrivacyRequest::STATUSES[$r->status])
        <tr>
          <td><span class="fw-semibold">{{ \App\Models\PrivacyRequest::TYPES[$r->type] }}</span> <span class="badge bg-{{ $stColor }}-subtle text-{{ $stColor }}">{{ $stLabel }}</span>
            <span class="sub">{{ $r->reference }} · {{ $r->name }}{{ $r->email ? ' · '.$r->email : '' }}</span></td>
          <td class="text-nowrap">@if($r->is_open)<span class="{{ $r->is_overdue ? 'text-danger fw-semibold' : '' }}">Due {{ $r->due_on->format('M j') }}</span>@else<span class="text-muted">Closed {{ $r->closed_at?->timezone(\App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE)->format('M j') }}</span>@endif
            <span class="sub">{{ $r->source === 'website' ? 'Website' : 'Logged by staff' }}</span></td>
          <td class="text-end"><button class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#pr-{{ $r->id }}">Details</button></td>
        </tr>
      @endforeach
    </tbody></table></div>
    <div class="p-3">{{ $requests->links() }}</div>
    @endif
  </div></div>

  @foreach($requests as $r)
  <div class="modal fade" id="pr-{{ $r->id }}" tabindex="-1" aria-labelledby="pr-{{ $r->id }}-t" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="pr-{{ $r->id }}-t">{{ $r->reference }} · {{ \App\Models\PrivacyRequest::TYPES[$r->type] }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body">
      <dl class="row mb-3">
        <dt class="col-sm-3">From</dt><dd class="col-sm-9">{{ $r->name }}<br><span class="text-muted">{{ $r->email ?: '—' }}{{ $r->phone ? ' · '.$r->phone : '' }}</span></dd>
        <dt class="col-sm-3">Received</dt><dd class="col-sm-9">{{ $r->created_at->timezone(\App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE)->format('M j, Y g:i A') }} · answer by <b>{{ $r->due_on->format('M j, Y') }}</b></dd>
        @if($r->details)<dt class="col-sm-3">Their words</dt><dd class="col-sm-9" style="white-space:pre-line">{{ $r->details }}</dd>@endif
        <dt class="col-sm-3">Customer</dt><dd class="col-sm-9">@if($r->customer)@if($r->customer->anonymized_at)<span class="text-muted">{{ $r->customer->display_name }} (erased)</span>@else<a href="{{ route('customers.show', $r->customer) }}" target="_blank">{{ $r->customer->display_name }}</a> · {{ $r->customer->email }}@endif @else<span class="text-muted">Not linked yet</span>@endif</dd>
        @if($r->verified_at)<dt class="col-sm-3">Identity</dt><dd class="col-sm-9">Checked by {{ $r->verifier?->name }}: {{ $r->verification_note }}</dd>@endif
        @if($r->outcome)<dt class="col-sm-3">Outcome</dt><dd class="col-sm-9" style="white-space:pre-line">{{ $r->outcome }}<br><span class="text-muted">{{ $r->closer?->name }}</span></dd>@endif
      </dl>

      @if($r->is_open)
        @if(!$r->customer_id)
          <h6>1. Find the customer</h6>
          @if(($matches[$r->id] ?? collect())->isEmpty())
            <p class="text-muted">No customer with this email or phone. If we hold nothing about them, close the request and tell them so.</p>
          @else
            <form method="post" action="{{ route('privacy-requests.link', $r) }}" class="d-flex flex-wrap gap-2 mb-3">@csrf
              <select class="form-select" name="customer_id" style="max-width:420px" aria-label="Customer">@foreach($matches[$r->id] as $c)<option value="{{ $c->id }}">{{ $c->display_name }} · {{ $c->email ?: $c->phone }}{{ $c->trashed() ? ' (archived)' : '' }}</option>@endforeach</select>
              <button class="btn btn-light">Link</button>
            </form>
          @endif
        @endif

        @if($r->status === 'new')
          <h6>{{ $r->customer_id ? '1' : '2' }}. Check it is really them</h6>
          <form method="post" action="{{ route('privacy-requests.verify', $r) }}" class="mb-3">@csrf
            <input class="form-control mb-2" name="verification_note" maxlength="255" required placeholder="How you checked, e.g. called the phone on file and confirmed the booking reference">
            <button class="btn btn-primary">Identity checked</button>
          </form>
          <p class="text-muted small">Never send data, change it or erase it before this step.</p>
        @else
          <h6>Answer</h6>
          @if($r->type === 'access')
            @if($r->customer)<p><a class="btn btn-primary" href="{{ route('privacy-requests.export', $r) }}"><i class="ri-file-download-line me-1"></i>Download their data (JSON)</a></p><p class="text-muted small">Send the file to the email on file, then close the request below.</p>@else<p class="text-muted">Link the customer first.</p>@endif
          @elseif($r->type === 'correction')
            @if($r->customer)<p><a class="btn btn-primary" href="{{ route('customers.edit', $r->customer) }}" target="_blank"><i class="ri-pencil-line me-1"></i>Edit the customer</a></p><p class="text-muted small">Correct the details (and on their bookings if needed), then close the request saying what changed.</p>@endif
          @elseif($r->type === 'deletion' && $r->customer && !$r->customer->anonymized_at)
            @if($blockers[$r->id] ?? [])
              <div class="ui-banner ui-banner-warning mb-2" role="status"><i class="ri-alert-fill ui-banner-icon" aria-hidden="true"></i><div class="ui-banner-body"><b>Cannot erase yet.</b><ul class="mb-0 ps-3">@foreach($blockers[$r->id] as $b)<li>{{ $b }}</li>@endforeach</ul></div></div>
            @else
              <p>Erasing removes their name, contacts, birth date, notes, passengers’ details and message texts everywhere. <b>Amounts, receipts and booking references stay</b> (tax records). This cannot be undone.</p>
              <form method="post" action="{{ route('privacy-requests.erase', $r) }}" class="d-flex flex-wrap gap-2 mb-3">@csrf
                <input class="form-control" name="confirm" style="max-width:180px" placeholder="Type DELETE" aria-label="Type DELETE to confirm" autocomplete="off">
                <button class="btn btn-danger"><i class="ri-eraser-line me-1"></i>Erase personal data</button>
              </form>
            @endif
          @endif
        @endif

        <h6 class="mt-3">Close</h6>
        <form method="post" action="{{ route('privacy-requests.close', $r) }}">@csrf
          <textarea class="form-control mb-2" name="outcome" rows="2" required placeholder="What was done, or why it was declined (e.g. could not confirm identity)"></textarea>
          <div class="d-flex flex-wrap gap-2">
            @if($r->status === 'verified')<button class="btn btn-success" name="status" value="completed">Mark completed</button>@endif
            <button class="btn btn-outline-secondary" name="status" value="rejected">Decline</button>
          </div>
        </form>
      @endif
    </div>
  </div></div></div>
  @endforeach

  <div class="modal fade" id="pr-new" tabindex="-1" aria-labelledby="pr-new-t" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form method="post" action="{{ route('privacy-requests.store') }}">@csrf
      <div class="modal-header"><h5 class="modal-title" id="pr-new-t">Log a request</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body">
        <p class="text-muted">For requests by phone, email or in person.</p>
        <label class="form-label" for="pn-type">They want</label>
        <select class="form-select mb-2" id="pn-type" name="type">@foreach(\App\Models\PrivacyRequest::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
        <label class="form-label" for="pn-name">Name</label><input class="form-control mb-2" id="pn-name" name="name" required maxlength="150">
        <label class="form-label" for="pn-email">Email</label><input class="form-control mb-2" id="pn-email" type="email" name="email" maxlength="255">
        <label class="form-label" for="pn-phone">Phone</label><input class="form-control mb-2" id="pn-phone" name="phone" maxlength="50">
        <label class="form-label" for="pn-details">Details</label><textarea class="form-control" id="pn-details" name="details" rows="3"></textarea>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Log request</button></div>
    </form>
  </div></div></div>

</div></div></div>@include('admin.includes.footer')
