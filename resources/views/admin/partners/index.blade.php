@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="d-flex align-items-baseline gap-2"><h4 class="mb-0">Partners</h4><span class="text-muted">{{ $partners->total() }} referral {{ str('partner')->plural($partners->total()) }}</span></div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-light" href="{{ route('partners.commissions') }}"><i class="ri-money-dollar-box-line me-1"></i>Commissions @if($toApprove)<span class="badge rounded-pill bg-info ms-1">{{ $toApprove }} to approve</span>@endif</a>
      @can('edit-partners')<button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#partner-new"><i class="ri-add-line me-1"></i>Add partner</button>@endcan
    </div>
  </div>
  @include('admin.includes.validation_errors')

  <div class="row g-3">
    <div class="col-xl-8">
      <div class="card tl-card"><div class="card-body p-0">
        <form class="msg-filters" method="get" action="{{ route('partners.index') }}">
          <input class="form-control" type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Search name, company, code or email" aria-label="Search">
          <select class="form-select" name="status" aria-label="Status" onchange="this.form.submit()"><option value="">Any status</option>@foreach(\App\Models\Partner::STATUSES as $k => [$l])<option value="{{ $k }}" @selected(($f['status'] ?? '') === $k)>{{ $l }}</option>@endforeach</select>
          <button class="btn btn-primary"><i class="ri-search-line"></i></button>
        </form>
        @if($partners->isEmpty())
          <div class="crm-empty py-5"><i class="ri-hand-heart-line"></i>{{ array_filter($f) ? 'No partners match.' : 'No partners yet. Add one — they get a referral link and, if you like, their own login.' }}</div>
        @else
        <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table">
          <thead><tr><th>Partner</th><th class="text-end">Bookings</th><th class="text-end">To pay</th><th class="text-end">Paid</th><th></th></tr></thead>
          <tbody>
          @foreach($partners as $p)
            <tr>
              <td><a class="fw-semibold text-body" href="{{ route('partners.show', $p) }}">{{ $p->name }}</a> <span class="badge rounded-pill bg-{{ \App\Models\Partner::STATUSES[$p->status][1] }} bg-opacity-10 text-{{ \App\Models\Partner::STATUSES[$p->status][1] }}">{{ \App\Models\Partner::STATUSES[$p->status][0] }}</span>
                <span class="sub">{{ $p->code }}{{ $p->company ? ' · '.$p->company : '' }} · {{ $p->customers_count }} {{ str('customer')->plural($p->customers_count) }}</span></td>
              <td class="text-end">{{ $p->bookings_count }}</td>
              <td class="text-end fw-semibold">{{ money($p->owed ?? 0) }}</td>
              <td class="text-end">{{ money($p->paid_total ?? 0) }}</td>
              <td class="text-end"><a class="btn btn-light btn-sm" href="{{ route('partners.show', $p) }}">Open</a></td>
            </tr>
          @endforeach
          </tbody>
        </table></div>
        <div class="p-3">{{ $partners->links() }}</div>
        @endif
      </div></div>
    </div>

    <div class="col-xl-4">
      @include('admin.partners._rules', ['rules' => $defaults, 'partner' => null, 'title' => 'Default commission', 'hint' => 'For every partner, unless a partner has its own rate. The most specific rule wins: tour, then price band, then “any trip”.'])
    </div>
  </div>

  @can('edit-partners')
  <div class="modal fade" id="partner-new" tabindex="-1" aria-labelledby="partner-new-t" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form method="post" action="{{ route('partners.store') }}">@csrf
      <div class="modal-header"><h5 class="modal-title" id="partner-new-t">Add partner</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body">@include('admin.partners._form', ['partner' => null])</div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Add partner</button></div>
    </form>
  </div></div></div>
  @endcan

</div></div></div>@include('admin.includes.footer')
