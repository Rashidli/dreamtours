@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
{{-- Sprint note 24: seats held for a named person until a deadline. --}}
<div class="main-content"><div class="page-content"><div class="container-fluid">
  <div class="row"><div class="col-12">
    <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
      <div class="d-flex flex-wrap align-items-baseline gap-2"><h4 class="mb-0">Seat holds</h4>
        <span class="text-muted">Seats kept for someone until a deadline. Without a payment screenshot by then, they go back on sale automatically.</span></div>
      @can('edit-bookings')<button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#add-hold"><i class="ri-timer-line me-1"></i>Hold seats</button>@endcan
    </div>
  </div></div>
  @include('admin.includes.flash')
  @include('admin.includes.validation_errors')

  <ul class="nav nav-tabs mb-3">
    <li class="nav-item"><a class="nav-link @if($active) active @endif" href="{{ route('seat-holds.index') }}">Active</a></li>
    <li class="nav-item"><a class="nav-link @unless($active) active @endunless" href="{{ route('seat-holds.index', ['show' => 'closed']) }}">Closed</a></li>
  </ul>

  <div class="card"><div class="card-body p-0">
    @if($holds->isEmpty())
      <div class="text-center text-muted py-5"><i class="ri-timer-line fs-1 d-block mb-2"></i>{{ $active ? 'No seats are held right now.' : 'No closed holds yet.' }}
        @if($active)@can('edit-bookings')<div class="mt-2"><button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#add-hold">Hold seats for someone</button></div>@endcan @endif
      </div>
    @else
    <div class="table-responsive"><table class="table align-middle mb-0">
      <thead class="table-light"><tr><th>Person</th><th>Trip</th><th class="text-center">Seats</th><th>Deadline</th><th>Payment</th><th class="text-end">Actions</th></tr></thead>
      <tbody>
      @foreach($holds as $hold)
        <tr>
          <td><strong>{{ $hold->name }}</strong><div class="text-muted small">{{ $hold->reference }}@if($hold->email) · {{ $hold->email }}@endif @if($hold->phone) · {{ $hold->phone }}@endif</div>@if($hold->note)<div class="small">{{ $hold->note }}</div>@endif</td>
          <td>{{ $hold->departure?->tour?->name }}<div class="text-muted small">{{ $hold->departure?->departs_at?->format('D, M j, Y g:i A') }}</div></td>
          <td class="text-center">{{ $hold->seats }}</td>
          <td>
            @if($hold->status === 'active')
              <span class="{{ $hold->expires_at->isPast() ? 'text-danger fw-semibold' : '' }}">{{ $hold->expires_at->timezone($tz)->format('M j, g:i A') }}</span>
              <div class="small text-muted">{{ $hold->expires_at->isPast() ? ($hold->proof_at ? 'Passed — kept while the payment is checked' : 'Passed') : $hold->expires_at->diffForHumans() }}</div>
            @else
              <span class="badge bg-{{ \App\Models\SeatHold::STATUSES[$hold->status][1] }}">{{ \App\Models\SeatHold::STATUSES[$hold->status][0] }}</span>@if($hold->booking) <a href="{{ route('bookings.show', $hold->booking) }}">{{ $hold->booking->reference }}</a>@endif
              <div class="small text-muted">{{ $hold->closed_at?->timezone($tz)->format('M j, g:i A') }}</div>
            @endif
          </td>
          <td>
            @if($hold->proof_at)
              <a href="{{ route('seat-holds.proof', $hold) }}" target="_blank" rel="noopener">Screenshot</a> <span class="text-muted small">{{ $hold->proof_at->timezone($tz)->format('M j, g:i A') }}</span>
              <div class="small">@if($hold->proof_verified_at)<span class="text-success"><i class="ri-check-line"></i> Verified by {{ $hold->verifier?->name }}</span>@else<span class="text-warning">Not verified yet</span>@endif</div>
            @else<span class="text-muted">—</span>@endif
          </td>
          <td class="text-end">
            @if($hold->status === 'active')
              @can('edit-bookings')
              <div class="dropdown"><button class="btn btn-sm btn-light" type="button" data-bs-toggle="dropdown" aria-label="Actions"><i class="ri-more-2-fill"></i></button>
                <div class="dropdown-menu dropdown-menu-end p-2" style="min-width:280px">
                  @if($hold->proof_at && !$hold->proof_verified_at)<form method="post" action="{{ route('seat-holds.verify', $hold) }}">@csrf<button class="dropdown-item">Mark payment verified</button></form>@endif
                  <a class="dropdown-item" href="{{ route('bookings.create', ['hold' => $hold->id]) }}">Create the booking…</a>
                  <form method="post" action="{{ route('seat-holds.book', $hold) }}" class="px-2 py-1 d-flex gap-1">@csrf<input class="form-control form-control-sm" name="booking_reference" placeholder="Booking ref DT-…" required aria-label="Booking reference"><button class="btn btn-sm btn-success">Booked</button></form>
                  <form method="post" action="{{ route('seat-holds.extend', $hold) }}" class="px-2 py-1 d-flex gap-1">@csrf<input class="form-control form-control-sm" type="datetime-local" name="expires_at" required aria-label="New deadline"><button class="btn btn-sm btn-outline-primary">Extend</button></form>
                  <div class="dropdown-divider"></div>
                  <form method="post" action="{{ route('seat-holds.release', $hold) }}" data-confirm="Release this hold? The seats go back on sale.">@csrf<button class="dropdown-item text-danger">Release seats</button></form>
                </div></div>
              @endcan
            @endif
          </td>
        </tr>
      @endforeach
      </tbody>
    </table></div>
    <div class="p-3">{{ $holds->links() }}</div>
    @endif
  </div></div>
</div></div>

@can('edit-bookings')
<div class="modal fade" id="add-hold" tabindex="-1" aria-labelledby="add-hold-title" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
  <form method="post" action="{{ route('seat-holds.store') }}">@csrf
    <div class="modal-header"><h5 class="modal-title" id="add-hold-title">Hold seats</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body">
      <div class="mb-3"><label class="form-label fw-semibold" for="hold-date">Trip date</label><select class="form-select" id="hold-date" name="tour_departure_id" required><option value="">Choose…</option>@foreach($departures as $d)<option value="{{ $d->id }}" @selected((int) old('tour_departure_id') === $d->id)>{{ $d->departs_at->format('M j, Y') }} — {{ $d->tour?->name }} ({{ $d->available_seats }} free)</option>@endforeach</select></div>
      <div class="row g-2 mb-3"><div class="col-8"><label class="form-label fw-semibold" for="hold-name">Name</label><input class="form-control" id="hold-name" name="name" value="{{ old('name') }}" required></div><div class="col-4"><label class="form-label fw-semibold" for="hold-seats">Seats</label><input class="form-control" id="hold-seats" type="number" min="1" max="60" name="seats" value="{{ old('seats', 1) }}" required></div></div>
      <div class="row g-2 mb-3"><div class="col-sm-6"><label class="form-label fw-semibold" for="hold-email">Email</label><input class="form-control" id="hold-email" type="email" name="email" value="{{ old('email') }}"></div><div class="col-sm-6"><label class="form-label fw-semibold" for="hold-phone">Phone</label><input class="form-control" id="hold-phone" name="phone" value="{{ old('phone') }}"></div></div>
      <div class="mb-3"><label class="form-label fw-semibold" for="hold-until">Held until (Toronto time)</label><input class="form-control" id="hold-until" type="datetime-local" name="expires_at" value="{{ old('expires_at', now($tz)->addDays(2)->setTime(18, 0)->format('Y-m-d\TH:i')) }}" required></div>
      <div class="mb-3"><label class="form-label fw-semibold" for="hold-note">Note <span class="text-muted fw-normal">(staff only)</span></label><input class="form-control" id="hold-note" name="note" value="{{ old('note') }}" maxlength="500"></div>
      <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="hold-notify" name="notify" value="1" @checked(old('notify', '1'))><label class="form-check-label" for="hold-notify">Email the deadline and the payment-screenshot link</label></div>
      @include('admin.includes.capacity_override', ['id' => 'cap-hold'])
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Hold seats</button></div>
  </form>
</div></div></div>
@endcan
@include('admin.includes.footer')
