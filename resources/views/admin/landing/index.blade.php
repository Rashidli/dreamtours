@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="d-flex align-items-baseline gap-2"><h4 class="mb-0">Landing pages</h4><span class="text-muted">Campaign pages for ads — their requests land in Leads</span></div>
    @can('edit-landing-pages')<button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#lp-new"><i class="ri-add-line me-1"></i>New page</button>@endcan
  </div>
  @include('admin.includes.validation_errors')

  <div class="card tl-card"><div class="card-body p-0">
    <div class="tl-tabs-bar"><div class="tl-tabs" role="navigation" aria-label="Status">
      <a class="tl-tab {{ !$status ? 'active' : '' }}" href="{{ route('landing-pages.index') }}">Current</a>
      @foreach(\App\Models\LandingPage::STATUSES as $k => [$l])<a class="tl-tab {{ $status === $k ? 'active' : '' }}" href="{{ route('landing-pages.index', ['status' => $k]) }}">{{ $l }}</a>@endforeach
    </div></div>
    @if($pages->isEmpty())
      <div class="crm-empty py-5"><i class="ri-pages-line"></i>No landing pages yet. Make one per ad campaign — the leads it brings are tagged with it.</div>
    @else
    <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table">
      <thead><tr><th>Page</th><th>Status</th><th class="text-end">Leads</th><th>Sales contact</th><th></th></tr></thead>
      <tbody>@foreach($pages as $p)
        @php
          [$sl, $st] = \App\Models\LandingPage::STATUSES[$p->status];
        @endphp
        <tr><td><a class="fw-semibold text-body" href="{{ route('landing-pages.edit', $p) }}">{{ $p->name }}</a><span class="sub">/lp/{{ $p->slug }} · {{ \App\Models\LandingPage::KINDS[$p->kind] }}{{ $p->tour ? ' · '.$p->tour->name : '' }}{{ $p->campaign_name ? ' · '.$p->campaign_name : '' }}</span></td>
          <td><span class="badge rounded-pill bg-{{ $st }} bg-opacity-10 text-{{ $st }}">{{ $sl }}</span></td>
          <td class="text-end"><a href="{{ route('leads.index', ['landing' => $p->id, 'view' => 'list']) }}">{{ $p->leads_count }}</a></td>
          <td>{{ $p->assignee?->name ?? '—' }}</td>
          <td class="text-end text-nowrap">@if($p->status === 'published')<a class="btn btn-light btn-sm" href="{{ $p->url() }}" target="_blank" rel="noopener" title="Open live page"><i class="ri-external-link-line"></i></a>@endif <a class="btn btn-light btn-sm" href="{{ route('landing-pages.preview', $p) }}" target="_blank" rel="noopener">Preview</a> @can('edit-landing-pages')<a class="btn btn-light btn-sm" href="{{ route('landing-pages.edit', $p) }}">Edit</a>@endcan</td></tr>
      @endforeach</tbody>
    </table></div>
    <div class="p-3">{{ $pages->links() }}</div>
    @endif
  </div></div>

  @can('edit-landing-pages')
  <div class="modal fade" id="lp-new" tabindex="-1" aria-labelledby="lp-new-t" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form method="post" action="{{ route('landing-pages.store') }}">@csrf
      <div class="modal-header"><h5 class="modal-title" id="lp-new-t">New landing page</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body">
        <div class="mb-3"><label class="form-label" for="lp-name">Name</label><input class="form-control" id="lp-name" name="name" maxlength="150" required placeholder="e.g. Niagara Christmas lights — Google Ads"></div>
        <label class="form-label">Type</label>
        @foreach(\App\Models\LandingPage::KINDS as $k => $l)<div class="form-check"><input class="form-check-input" type="radio" name="kind" id="lp-k-{{ $k }}" value="{{ $k }}" @checked($k === 'single') onchange="document.getElementById('lp-tour-box').hidden = this.value !== 'single'"><label class="form-check-label" for="lp-k-{{ $k }}">{{ $l }}</label></div>@endforeach
        <div class="mt-3" id="lp-tour-box"><label class="form-label" for="lp-tour">Tour</label><select class="form-select" id="lp-tour" name="tour_id"><option value="">Choose…</option>@foreach($tours as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></div>
        <p class="text-muted mt-3 mb-0">It starts with useful sections for its type; you can change everything.</p>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Create</button></div>
    </form>
  </div></div></div>
  @endcan

</div></div></div>@include('admin.includes.footer')
