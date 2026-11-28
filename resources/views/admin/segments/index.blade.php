@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="d-flex align-items-baseline gap-2"><h4 class="mb-0">Segments</h4><span class="text-muted">Saved audiences for campaigns</span></div>
    <div class="d-flex gap-2">
      @can('manage-suppressions')<a class="btn btn-light" href="{{ route('suppressions.index') }}"><i class="ri-forbid-line me-1"></i>Do not contact</a>@endcan
      @can('edit-segments')<a class="btn btn-primary" href="{{ route('segments.create') }}"><i class="ri-add-line me-1"></i>New segment</a>@endcan
    </div>
  </div>

  <div class="card tl-card"><div class="card-body p-0">
    @if($segments->isEmpty())
      <div class="crm-empty py-5"><i class="ri-group-2-line"></i>No segments yet. Build one — e.g. “Birthday in March”, or “2+ trips and spent over $500”.</div>
    @else
    <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table">
      <thead><tr><th>Segment</th><th class="text-end">In segment</th><th class="text-end">Can get email</th><th></th></tr></thead>
      <tbody>@foreach($segments as ['segment' => $s, 'description' => $d, 'audience' => $a])
        <tr><td><a class="fw-semibold text-body" href="{{ route('segments.edit', $s) }}">{{ $s->name }}</a><span class="sub">{{ \Illuminate\Support\Str::limit($d, 140) }}</span></td>
          <td class="text-end">{{ number_format($a['total']) }}</td>
          <td class="text-end fw-semibold">{{ number_format($a['eligible']) }}</td>
          <td class="text-end">@can('edit-segments')<a class="btn btn-light btn-sm" href="{{ route('segments.edit', $s) }}">Open</a>@endcan</td></tr>
      @endforeach</tbody>
    </table></div>
    @endif
  </div></div>
  <p class="text-muted mt-2"><i class="ri-information-line me-1"></i>“Can get email” counts only people who opted in to email marketing, have a valid address and are not on the do-not-contact list. A booking alone never opts anyone in.</p>

</div></div></div>@include('admin.includes.footer')
