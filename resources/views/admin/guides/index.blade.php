@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="d-flex align-items-baseline gap-2"><h4 class="mb-0">Guides</h4><span class="text-muted">Destination notes for leaders and guides for guests</span></div>
    @can('create-guides')<a class="btn btn-primary" href="{{ route('guides.create') }}"><i class="ri-add-line me-1"></i>New guide</a>@endcan
  </div>

  <div class="card tl-card"><div class="card-body p-0">
    <form class="msg-filters" method="get" action="{{ route('guides.index') }}">
      <input class="form-control" type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Search guides" aria-label="Search">
      <select class="form-select" name="audience" aria-label="For" onchange="this.form.submit()"><option value="">Staff and guests</option>@foreach(\App\Models\Guide::AUDIENCES as $k => [$l])<option value="{{ $k }}" @selected(($f['audience'] ?? '') === $k)>{{ $l }}</option>@endforeach</select>
      <select class="form-select" name="destination" aria-label="Destination" onchange="this.form.submit()"><option value="">Any destination</option>@foreach($destinations as $d)<option value="{{ $d->id }}" @selected((int) ($f['destination'] ?? 0) === $d->id)>{{ $d->name }}</option>@endforeach</select>
      <button class="btn btn-primary"><i class="ri-search-line"></i></button>
    </form>
    @if($guides->isEmpty())
      <div class="crm-empty py-5"><i class="ri-book-open-line"></i>{{ array_filter($f) ? 'No guides match.' : 'No guides yet. Write one per destination — leaders see them on their trips.' }}</div>
    @else
    <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table">
      <thead><tr><th>Guide</th><th>For</th><th>Destination / tours</th><th>Updated</th><th></th></tr></thead>
      <tbody>@foreach($guides as $g)
        <tr>
          <td><a class="fw-semibold text-body" href="{{ route('guides.edit', $g) }}">{{ $g->title }}</a><span class="sub">{{ \Illuminate\Support\Str::limit($g->summary, 90) }}{{ $g->files_count ? ' · '.$g->files_count.' '.str('file')->plural($g->files_count) : '' }}</span></td>
          <td><i class="{{ \App\Models\Guide::AUDIENCES[$g->audience][1] }} me-1"></i>{{ \App\Models\Guide::AUDIENCES[$g->audience][0] }}@if($g->audience === 'guests')<span class="sub">{{ $g->is_published ? 'On the website' : 'Draft' }}</span>@endif</td>
          <td>{{ $g->destination?->name ?? '—' }}@if($g->tours_count)<span class="sub">+ {{ $g->tours_count }} {{ str('tour')->plural($g->tours_count) }}</span>@endif</td>
          <td class="text-nowrap">{{ $g->updated_at->timezone(\App\Support\TripTime::tz())->format('M j, Y') }}<span class="sub">{{ $g->updatedBy?->name }}</span></td>
          <td class="text-end">@if($g->publicUrl())<a class="btn btn-light btn-sm" href="{{ $g->publicUrl() }}" target="_blank" rel="noopener" title="Open on the website"><i class="ri-external-link-line"></i></a>@endif @can('edit-guides')<a class="btn btn-light btn-sm" href="{{ route('guides.edit', $g) }}">Edit</a>@endcan</td>
        </tr>
      @endforeach</tbody>
    </table></div>
    <div class="p-3">{{ $guides->links() }}</div>
    @endif
  </div></div>

</div></div></div>@include('admin.includes.footer')
